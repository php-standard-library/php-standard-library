<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Internal\RRSIG;

use Psl\DateTime\Timestamp;
use Psl\DNS\Exception\InvalidArgumentException;
use Psl\DNS\Internal\Base32Hex;
use Psl\DNS\Internal\DNSName;
use Psl\DNS\Internal\Encoder;
use Psl\DNS\Internal\TypeBitmap;
use Psl\DNS\Record\AAAARecord;
use Psl\DNS\Record\ARecord;
use Psl\DNS\Record\CAARecord;
use Psl\DNS\Record\CNAMERecord;
use Psl\DNS\Record\DNAMERecord;
use Psl\DNS\Record\DNSKEYRecord;
use Psl\DNS\Record\DSRecord;
use Psl\DNS\Record\HTTPSRecord;
use Psl\DNS\Record\LOCRecord;
use Psl\DNS\Record\MXRecord;
use Psl\DNS\Record\NAPTRRecord;
use Psl\DNS\Record\NSEC3PARAMRecord;
use Psl\DNS\Record\NSEC3Record;
use Psl\DNS\Record\NSECRecord;
use Psl\DNS\Record\NSRecord;
use Psl\DNS\Record\PTRRecord;
use Psl\DNS\Record\RecordInterface;
use Psl\DNS\Record\RRSIGRecord;
use Psl\DNS\Record\SOARecord;
use Psl\DNS\Record\SRVRecord;
use Psl\DNS\Record\SSHFPRecord;
use Psl\DNS\Record\SVCBRecord;
use Psl\DNS\Record\TLSARecord;
use Psl\DNS\Record\TXTRecord;
use Psl\DNSSEC\Internal\SignatureVerifier;
use Psl\Exception\LogicException;

use function array_filter;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function explode;
use function hex2bin;
use function implode;
use function pack;
use function sort;
use function str_ends_with;
use function strlen;
use function strtolower;
use function substr_count;

use const ARRAY_FILTER_USE_BOTH;
use const SORT_STRING;

/**
 * Verifies an RRSIG signature over an RRset per RFC 4034 Section 3.1.8.
 *
 * Handles building the canonical signed data from the RRSIG prefix and the
 * sorted canonical RRset, then delegates to the appropriate algorithm-specific
 * signature verification.
 *
 * @see https://datatracker.ietf.org/doc/html/rfc4034#section-3.1.8
 *
 * @internal
 */
final class RRSIGVerifier
{
    /**
     * Default clock skew tolerance in seconds (5 minutes).
     */
    private const int DEFAULT_CLOCK_SKEW_SECONDS = 300;

    /**
     * Verify an RRSIG record over the given RRset using a DNSKEY.
     *
     * @param list<RecordInterface> $rrset The records covered by the RRSIG, all of the same type and name.
     * @param non-negative-int $clockSkew Tolerance in seconds for clock differences (default: 300).
     *
     * @throws InvalidArgumentException If the RRSIG or DNSKEY format is invalid.
     * @throws \Psl\Crypto\Exception\InvalidArgumentException If the public key or signature length is invalid.
     * @throws LogicException If a record type is not supported for RDATA encoding.
     */
    public static function verify(
        RRSIGRecord $rrsig,
        DNSKEYRecord $dnskey,
        array $rrset,
        int $clockSkew = self::DEFAULT_CLOCK_SKEW_SECONDS,
    ): bool {
        if (
            DNSName::canonicalize($dnskey->name) !== DNSName::canonicalize($rrsig->signer)
            || !self::isSignerForName($rrsig->signer, $rrsig->name)
        ) {
            return false;
        }

        foreach ($rrset as $record) {
            if (
                !self::isSignerForName($rrsig->signer, $record->name)
                || $record instanceof DNAMERecord
                && $rrsig->labels !== (substr_count(DNSName::canonicalize($record->name), '.') + 1)
            ) {
                return false;
            }
        }

        if (!self::isWithinTimeWindow($rrsig, $clockSkew)) {
            return false;
        }

        $signedData = self::buildSignedData($rrsig, $rrset);

        return SignatureVerifier::verify($rrsig->algorithm, $rrsig->signature, $signedData, $dnskey->publicKey);
    }

    /**
     * Check that the owner is at or below the signer's zone apex.
     *
     * @pure
     */
    public static function isSignerForName(string $signer, string $name): bool
    {
        $signer = DNSName::canonicalize($signer);
        $name = DNSName::canonicalize($name);

        return $signer === '' || $name === $signer || str_ends_with($name, '.' . $signer);
    }

    /**
     * Check whether the signature covers a wildcard that the owner was expanded from, and not the owner itself.
     *
     * Such a signature is valid for every name below the wildcard's parent, so it says nothing about this owner
     * without a proof that the name does not exist (RFC 4035 section 5.3.4).
     *
     * @pure
     */
    public static function isWildcardExpansion(RRSIGRecord $rrsig): bool
    {
        $labels = explode('.', DNSName::canonicalize($rrsig->name));

        // The label count of a signature leaves out the root and a leading `*` (RFC 4034 section 3.1.3).
        return (
            $rrsig->labels < count(array_filter(
                $labels,
                static fn(string $label, int $index): bool => $label !== '' && ($index !== 0 || $label !== '*'),
                ARRAY_FILTER_USE_BOTH,
            ))
        );
    }

    /**
     * Check whether the current time falls within the RRSIG validity window,
     * accounting for the given clock skew tolerance.
     *
     * @param non-negative-int $clockSkew Tolerance in seconds for clock differences.
     */
    public static function isWithinTimeWindow(
        RRSIGRecord $rrsig,
        int $clockSkew = self::DEFAULT_CLOCK_SKEW_SECONDS,
    ): bool {
        $now = Timestamp::now()->getSeconds();

        return $now >= ($rrsig->inception - $clockSkew) && $now <= ($rrsig->expiration + $clockSkew);
    }

    /**
     * Build the data that was signed: RRSIG RDATA prefix + canonical RRset.
     *
     * @param list<RecordInterface> $rrset
     *
     * @throws InvalidArgumentException If a domain name or encoding is invalid.
     *
     * @throws LogicException If the record type is not supported.
     *
     * @pure
     */
    private static function buildSignedData(RRSIGRecord $rrsig, array $rrset): string
    {
        $signerWire = Encoder::encodeName(strtolower($rrsig->signer), raw: true);

        $rrsigPrefix =
            pack(
                'nCCNNNn',
                $rrsig->typeCovered->value,
                $rrsig->algorithm->value,
                $rrsig->labels,
                $rrsig->originalTtl,
                $rrsig->expiration,
                $rrsig->inception,
                $rrsig->keyTag,
            ) . $signerWire;

        $prefix =
            self::encodeOwner($rrset[0]->name ?? '', $rrsig->labels)
            . pack('nnN', $rrsig->typeCovered->value, 1, $rrsig->originalTtl);

        // The order depends on the RDATA alone, and not on its length, which comes before it (RFC 4034 section 6.3).
        $rdata = array_map(self::encodeRecordRdata(...), $rrset);
        sort($rdata, SORT_STRING);

        $result = $rrsigPrefix;
        foreach ($rdata as $data) {
            $result .= $prefix . pack('n', strlen($data)) . $data;
        }

        return $result;
    }

    /**
     * Encode the lowercase owner name, or the wildcard it was expanded from when the signature has fewer labels.
     *
     * @throws InvalidArgumentException If a domain name or encoding is invalid.
     *
     * @pure
     */
    private static function encodeOwner(string $name, int $signedLabels): string
    {
        $name = strtolower($name);
        $labels = array_values(array_filter(explode('.', $name), static fn(string $l): bool => $l !== ''));
        $expanded = count($labels) - $signedLabels;

        return Encoder::encodeName(
            $expanded > 0 ? '*.' . implode('.', array_slice($labels, $expanded)) : $name,
            raw: true,
        );
    }

    /**
     * Encode a record's RDATA back to wire format.
     *
     * This handles the common record types that appear in DNSSEC-signed zones.
     *
     * @throws InvalidArgumentException If a domain name or encoding is invalid.
     *
     * @throws LogicException If the record type is not supported.
     *
     * @pure
     */
    private static function encodeRecordRdata(RecordInterface $record): string
    {
        if ($record instanceof ARecord || $record instanceof AAAARecord) {
            return $record->address->toBytes();
        }

        if ($record instanceof NSRecord) {
            return Encoder::encodeName(strtolower($record->host), raw: true);
        }

        if ($record instanceof CNAMERecord || $record instanceof DNAMERecord) {
            return Encoder::encodeName(strtolower($record->target), raw: true);
        }

        if ($record instanceof MXRecord) {
            return pack('n', $record->preference) . Encoder::encodeName(strtolower($record->exchange), raw: true);
        }

        if ($record instanceof TXTRecord) {
            $result = '';
            foreach ($record->strings as $string) {
                $result .= pack('C', strlen($string)) . $string;
            }

            return $result;
        }

        if ($record instanceof SOARecord) {
            return (
                Encoder::encodeName(strtolower($record->masterName), raw: true)
                . Encoder::encodeName(strtolower($record->responsibleName), raw: true)
                . pack(
                    'NNNNN',
                    $record->serial,
                    (int) $record->refresh->getTotalSeconds(),
                    (int) $record->retry->getTotalSeconds(),
                    (int) $record->expire->getTotalSeconds(),
                    (int) $record->minimumTtl->getTotalSeconds(),
                )
            );
        }

        if ($record instanceof DSRecord) {
            $digestBytes = hex2bin($record->digest);
            if ($digestBytes === false) {
                $digestBytes = '';
            }

            return pack('nCC', $record->keyTag, $record->algorithm->value, $record->digestType->value) . $digestBytes;
        }

        if ($record instanceof DNSKEYRecord) {
            return pack('nCC', $record->flags, $record->protocol, $record->algorithm->value) . $record->publicKey;
        }

        if ($record instanceof NSECRecord) {
            // Unlike other names, the next name keeps its case (RFC 6840 section 5.1).
            return (
                Encoder::encodeName($record->nextDomainName, raw: true)
                . TypeBitmap::encode($record->types, $record->unknownTypes)
            );
        }

        if ($record instanceof NSEC3Record) {
            if ($record->salt !== '') {
                $saltBytes = hex2bin($record->salt);
                if ($saltBytes === false) {
                    $saltBytes = '';
                }
            } else {
                $saltBytes = '';
            }

            $nextHashBytes = Base32Hex::decode($record->nextHashedOwnerName);

            return (
                pack('CCnC', $record->hashAlgorithm, $record->flags, $record->iterations, strlen($saltBytes))
                . $saltBytes
                . pack('C', strlen($nextHashBytes))
                . $nextHashBytes
                . TypeBitmap::encode($record->types, $record->unknownTypes)
            );
        }

        if ($record instanceof NSEC3PARAMRecord) {
            if ($record->salt !== '') {
                $saltBytes = hex2bin($record->salt);
                if ($saltBytes === false) {
                    $saltBytes = '';
                }
            } else {
                $saltBytes = '';
            }

            return (
                pack('CCnC', $record->hashAlgorithm, $record->flags, $record->iterations, strlen($saltBytes))
                . $saltBytes
            );
        }

        if ($record instanceof PTRRecord) {
            return Encoder::encodeName(strtolower($record->target), raw: true);
        }

        if ($record instanceof CAARecord) {
            return pack('CC', $record->flags, strlen($record->tag)) . $record->tag . $record->value;
        }

        if ($record instanceof SRVRecord) {
            return (
                pack('nnn', $record->priority, $record->weight, $record->port)
                . Encoder::encodeName(strtolower($record->target), raw: true)
            );
        }

        if ($record instanceof SSHFPRecord) {
            $fingerprintBytes = hex2bin($record->fingerprint);
            if ($fingerprintBytes === false) {
                $fingerprintBytes = '';
            }

            return pack('CC', $record->algorithm->value, $record->fingerprintType->value) . $fingerprintBytes;
        }

        if ($record instanceof TLSARecord) {
            $certDataBytes = hex2bin($record->certificateAssociationData);
            if (false === $certDataBytes) {
                $certDataBytes = '';
            }

            return (
                pack('CCC', $record->certificateUsage->value, $record->selector->value, $record->matchingType->value)
                . $certDataBytes
            );
        }

        if ($record instanceof LOCRecord) {
            return pack(
                'CCCCNNN',
                $record->version,
                $record->sizeRaw,
                $record->horizontalPrecisionRaw,
                $record->verticalPrecisionRaw,
                $record->latitudeRaw,
                $record->longitudeRaw,
                $record->altitudeRaw,
            );
        }

        if ($record instanceof NAPTRRecord) {
            return (
                pack('nnC', $record->order, $record->preference, strlen($record->flags))
                . $record->flags
                . pack('C', strlen($record->services))
                . $record->services
                . pack('C', strlen($record->regexp))
                . $record->regexp
                . Encoder::encodeName(strtolower($record->replacement), raw: true)
            );
        }

        if ($record instanceof RRSIGRecord) {
            return (
                pack(
                    'nCCNNNn',
                    $record->typeCovered->value,
                    $record->algorithm->value,
                    $record->labels,
                    $record->originalTtl,
                    $record->expiration,
                    $record->inception,
                    $record->keyTag,
                )
                . Encoder::encodeName(strtolower($record->signer), raw: true)
                . $record->signature
            );
        }

        if ($record instanceof SVCBRecord || $record instanceof HTTPSRecord) {
            // Only the types in RFC 4034 section 6.2 have their names in lowercase.
            $result = pack('n', $record->priority) . Encoder::encodeName($record->target, raw: true);
            foreach ($record->params as $key => $value) {
                $result .= pack('nn', $key, strlen($value)) . $value;
            }

            return $result;
        }

        throw new LogicException('Unhandled record type: ' . $record::class);
    }
}
