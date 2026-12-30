<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Internal\NSEC;

use Psl\DNS\Exception\InvalidArgumentException;
use Psl\DNS\Internal\DNSName;
use Psl\DNS\Record\NSEC3Record;
use Psl\DNS\Record\NSECRecord;
use Psl\DNS\Record\RecordInterface;
use Psl\DNS\Record\RecordType;
use Psl\DNSSEC\Exception\InvalidProofException;

use function array_slice;
use function count;
use function explode;
use function implode;
use function in_array;
use function str_ends_with;

/**
 * Validates NSEC/NSEC3 denial-of-existence proofs per RFC 4034 and RFC 5155.
 *
 * Dispatches to NSEC or NSEC3 specific validation depending on which record
 * types are present in the authority section.
 *
 * @see https://datatracker.ietf.org/doc/html/rfc4034
 * @see https://datatracker.ietf.org/doc/html/rfc5155
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity - Each denial proof has distinct checks.
 * @mago-expect lint:kan-defect - NSEC proof types need separate validation paths.
 */
final class NSECProofValidator
{
    /**
     * Validate denial-of-existence proof for an NXDOMAIN response.
     *
     * @param list<RecordInterface> $authorityRecords
     *
     * @return bool Whether the proof is secure rather than NSEC3 Opt-Out.
     *
     * @throws InvalidProofException If the proof is invalid or incomplete.
     * @throws InvalidProofException If the NSEC3 iteration count exceeds safety limits.
     * @throws InvalidArgumentException If the zone name cannot be encoded.
     * @throws InvalidProofException If the NSEC3 hash computation fails.
     * @throws InvalidProofException If the NSEC proof is invalid.
     * @throws InvalidProofException If the NSEC3 proof is invalid.
     * @throws InvalidProofException If the NSEC3 parameters are invalid.
     *
     * @pure
     */
    public static function validateNxdomain(string $queryName, array $authorityRecords): bool
    {
        $nsecRecords = self::filterNsec($authorityRecords);
        $nsec3Records = self::filterNsec3($authorityRecords);

        if ($nsec3Records !== []) {
            return NSEC3ProofValidator::validateNxdomain($queryName, $nsec3Records);
        }

        if ($nsecRecords !== []) {
            self::validateNsecNxdomain($queryName, $nsecRecords);

            return true;
        }

        throw InvalidProofException::forNSECProof($queryName);
    }

    /**
     * Validate denial-of-existence proof for a NODATA response.
     *
     * @param list<RecordInterface> $authorityRecords
     *
     * @return bool Whether the proof is secure rather than NSEC3 Opt-Out.
     *
     * @throws InvalidProofException If the proof is invalid or incomplete.
     * @throws InvalidProofException If the NSEC3 iteration count exceeds safety limits.
     * @throws InvalidArgumentException If the zone name cannot be encoded.
     * @throws InvalidProofException If the NSEC3 hash computation fails.
     * @throws InvalidProofException If the NSEC proof is invalid.
     * @throws InvalidProofException If the NSEC3 proof is invalid.
     * @throws InvalidProofException If the NSEC3 parameters are invalid.
     *
     * @pure
     */
    public static function validateNodata(string $queryName, RecordType $queryKind, array $authorityRecords): bool
    {
        $nsecRecords = self::filterNsec($authorityRecords);
        $nsec3Records = self::filterNsec3($authorityRecords);

        if ($nsec3Records !== []) {
            return NSEC3ProofValidator::validateNodata($queryName, $queryKind, $nsec3Records);
        }

        if ($nsecRecords !== []) {
            self::validateNsecNodata($queryName, $queryKind, $nsecRecords);

            return true;
        }

        throw InvalidProofException::forNODATAProof($queryName);
    }

    /**
     * Prove that no closer name prevents a signed wildcard expansion.
     *
     * @param int $labels The verified RRSIG's label count.
     * @param list<RecordInterface> $authorityRecords Verified proof records from the answer's zone.
     *
     * @return bool Whether the proof is secure rather than NSEC3 Opt-Out.
     *
     * @throws InvalidProofException If the next closer name is not covered.
     * @throws InvalidArgumentException If the name cannot be encoded.
     *
     * @pure
     */
    public static function validateWildcard(string $queryName, int $labels, array $authorityRecords, string $zone): bool
    {
        $name = DNSName::canonicalize($queryName);
        $parts = explode('.', $name);
        if ($labels < 0 || $labels >= count($parts)) {
            throw InvalidProofException::forNSECProof($queryName);
        }

        $closest = implode('.', array_slice($parts, count($parts) - $labels));
        $zone = DNSName::canonicalize($zone);
        if ($closest !== $zone && !self::isBelow($closest, $zone)) {
            throw InvalidProofException::forNSECProof($queryName);
        }

        $nextCloser = implode('.', array_slice($parts, count($parts) - $labels - 1));
        $nsec3Records = self::filterNsec3($authorityRecords);
        if ($nsec3Records !== []) {
            return NSEC3ProofValidator::validateWildcard($nextCloser, $nsec3Records);
        }

        foreach (self::filterNsec($authorityRecords) as $nsec) {
            if (self::nsecDeniesName($nsec, $nextCloser)) {
                return true;
            }
        }

        throw InvalidProofException::forNextCloserNotCovered($queryName);
    }

    /**
     * NSEC NXDOMAIN: prove the name does not exist and no wildcard covers it.
     *
     * @param list<NSECRecord> $nsecRecords
     *
     * @throws InvalidProofException If the NSEC proof is invalid.
     *
     * @pure
     */
    private static function validateNsecNxdomain(string $queryName, array $nsecRecords): void
    {
        $wildcard = self::findWildcard($queryName, $nsecRecords);
        if ($wildcard === null) {
            throw InvalidProofException::forNameNotCovered($queryName);
        }

        $denied = false;
        foreach ($nsecRecords as $nsec) {
            if (DNSName::caselessEquals($nsec->name, $wildcard)) {
                throw InvalidProofException::forWildcardExists($wildcard, $queryName);
            }

            $denied = $denied || self::nsecDeniesName($nsec, $wildcard);
        }

        if (!$denied) {
            throw InvalidProofException::forWildcardNotCovered($queryName);
        }
    }

    /**
     * NSEC NODATA: the name, or the wildcard that answers for it, exists but the queried type does not.
     *
     * @param list<NSECRecord> $nsecRecords
     *
     * @throws InvalidProofException If the NSEC proof is invalid.
     *
     * @pure
     */
    private static function validateNsecNodata(string $queryName, RecordType $queryKind, array $nsecRecords): void
    {
        $wildcard = self::findWildcard($queryName, $nsecRecords);
        foreach ($nsecRecords as $nsec) {
            foreach ($wildcard === null ? [$queryName] : [$queryName, $wildcard] as $name) {
                if (DNSName::caselessEquals($nsec->name, $name)) {
                    $type = self::findContradiction($nsec->types, $queryName, $queryKind);
                    if ($type !== null) {
                        throw InvalidProofException::forTypeExists($queryName, $type->name);
                    }

                    return;
                }

                // A name without records of its own exists when the next name is below it.
                if (
                    self::nsecCoversName($nsec, $name)
                    && self::isBelow($nsec->nextDomainName, $name)
                    && !self::isCut($nsec, $name)
                ) {
                    return;
                }
            }
        }

        throw InvalidProofException::forNameNotMatched($queryName);
    }

    /**
     * Find a type at a name that stops its record from proving that the name lacks the queried type.
     *
     * An alias has no other types, but does have an answer (RFC 6840 section 4.3). A parent's record at a delegation
     * proves the absence of DS records only, and a child's record the absence of all others (RFC 6840 section 4.1).
     *
     * @param list<RecordType> $types The types in the NSEC or NSEC3 record that matches the name.
     *
     * @pure
     */
    public static function findContradiction(array $types, string $queryName, RecordType $queryKind): null|RecordType
    {
        $isApex = in_array(RecordType::SOA, $types, true);

        return match (true) {
            in_array($queryKind, $types, true) => $queryKind,
            in_array(RecordType::CNAME, $types, true) => RecordType::CNAME,
            $queryKind === RecordType::DS => $isApex && DNSName::canonicalize($queryName) !== ''
                ? RecordType::SOA
                : null,
            default => !$isApex && in_array(RecordType::NS, $types, true) ? RecordType::NS : null,
        };
    }

    /**
     * Check if an NSEC or NSEC3 record can come from a zone, by its owner and types.
     *
     * A delegation has two NSEC records with one owner: that of the parent, and that of the child, which has the SOA type.
     *
     * @pure
     */
    public static function isFromZone(RecordInterface $record, string $zone): bool
    {
        $owner = DNSName::canonicalize($record->name);
        $zone = DNSName::canonicalize($zone);

        return match (true) {
            $record instanceof NSECRecord => in_array(RecordType::SOA, $record->types, true) === ($owner === $zone),
            // An NSEC3 owner is one hash label before the zone.
            $record instanceof NSEC3Record => DNSName::canonicalize(DNSName::getParentName($owner)) === $zone,
            default => true,
        };
    }

    /**
     * Check if the types at a name move the names below it out of the zone, with a delegation or a DNAME record.
     *
     * @param list<RecordType> $types
     *
     * @pure
     */
    public static function cutsZone(array $types): bool
    {
        return (
            in_array(RecordType::DNAME, $types, true)
            || in_array(RecordType::NS, $types, true) && !in_array(RecordType::SOA, $types, true)
        );
    }

    /**
     * Check if an NSEC record says nothing about a name, since the name is below its owner's delegation or DNAME.
     *
     * @pure
     */
    private static function isCut(NSECRecord $nsec, string $name): bool
    {
        return self::isBelow($name, $nsec->name) && self::cutsZone($nsec->types);
    }

    /**
     * @pure
     */
    private static function isBelow(string $name, string $ancestor): bool
    {
        $name = DNSName::canonicalize($name);
        $ancestor = DNSName::canonicalize($ancestor);

        return $ancestor === '' ? $name !== '' : str_ends_with($name, '.' . $ancestor);
    }

    /**
     * Check if an NSEC record covers a name in canonical order.
     *
     * @pure
     */
    private static function nsecCoversName(NSECRecord $nsec, string $name): bool
    {
        if (DNSName::canonicalOrder($nsec->name, $name) >= 0) {
            return false;
        }

        // The next name of the last record is the zone's apex, which is also the last record when it is the only one.
        return (
            DNSName::canonicalOrder($name, $nsec->nextDomainName) < 0
            || DNSName::canonicalOrder($nsec->nextDomainName, $nsec->name) <= 0
        );
    }

    /**
     * Check if an NSEC record proves that a name does not exist, not even as the parent of another name.
     *
     * @pure
     */
    private static function nsecDeniesName(NSECRecord $nsec, string $name): bool
    {
        return (
            self::nsecCoversName($nsec, $name)
            && !self::isBelow($nsec->nextDomainName, $name)
            && !self::isCut($nsec, $name)
        );
    }

    /**
     * Find the wildcard that would answer for a name that does not exist.
     *
     * It is below the closest encloser: the longest ancestor of the name that exists. That is the longest one
     * that the name shares with either end of the gap it is in.
     *
     * @param list<NSECRecord> $nsecRecords
     *
     * @return null|string The wildcard, or null if no record proves that the name does not exist.
     *
     * @pure
     */
    private static function findWildcard(string $queryName, array $nsecRecords): null|string
    {
        foreach ($nsecRecords as $nsec) {
            if (!self::nsecDeniesName($nsec, $queryName)) {
                continue;
            }

            foreach (array_slice(DNSName::getAncestors(DNSName::canonicalize($queryName)), 1) as $ancestor) {
                foreach ([$nsec->name, $nsec->nextDomainName] as $end) {
                    if (DNSName::caselessEquals($end, $ancestor) || self::isBelow($end, $ancestor)) {
                        return $ancestor === '.' ? '*' : '*.' . $ancestor;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Validate DS non-existence proof, handling NSEC3 opt-out per RFC 5155 Section 8.6.
     *
     * @param list<RecordInterface> $authorityRecords
     *
     * @return bool Whether the proof establishes an unsigned delegation.
     *
     * @throws InvalidProofException If the required NSEC/NSEC3 proof records are missing.
     * @throws InvalidProofException If the NSEC3 iteration count exceeds safety limits.
     * @throws InvalidArgumentException If the zone name cannot be encoded.
     * @throws InvalidProofException If the NSEC3 hash computation fails.
     * @throws InvalidProofException If the NSEC proof is invalid.
     * @throws InvalidProofException If the NSEC3 proof is invalid.
     * @throws InvalidProofException If the NSEC3 parameters are invalid.
     *
     * @pure
     */
    public static function validateDsNonExistence(string $queryName, array $authorityRecords): bool
    {
        $nsecRecords = self::filterNsec($authorityRecords);
        $nsec3Records = self::filterNsec3($authorityRecords);

        if ($nsec3Records !== []) {
            return NSEC3ProofValidator::validateDsNonExistence($queryName, $nsec3Records);
        }

        foreach ($nsecRecords as $nsec) {
            if (!DNSName::caselessEquals($nsec->name, $queryName)) {
                continue;
            }

            foreach ([RecordType::DS, RecordType::CNAME, RecordType::SOA] as $type) {
                if (in_array($type, $nsec->types, true)) {
                    throw InvalidProofException::forTypeExists($queryName, $type->name);
                }
            }

            return in_array(RecordType::NS, $nsec->types, true);
        }

        foreach ($nsecRecords as $nsec) {
            if (!self::nsecCoversName($nsec, $queryName)) {
                continue;
            }

            if (self::isCut($nsec, $queryName)) {
                throw InvalidProofException::forDSNotProven($queryName);
            }

            return false;
        }

        throw $nsecRecords === []
            ? InvalidProofException::forDSProof($queryName)
            : InvalidProofException::forNameNotMatched($queryName);
    }

    /**
     * @param list<RecordInterface> $records
     *
     * @return list<NSECRecord>
     *
     * @pure
     */
    private static function filterNsec(array $records): array
    {
        $result = [];
        foreach ($records as $record) {
            if (!$record instanceof NSECRecord) {
                continue;
            }

            $result[] = $record;
        }

        return $result;
    }

    /**
     * @param list<RecordInterface> $records
     *
     * @return list<NSEC3Record>
     *
     * @pure
     */
    private static function filterNsec3(array $records): array
    {
        $result = [];
        foreach ($records as $record) {
            if (!$record instanceof NSEC3Record) {
                continue;
            }

            $result[] = $record;
        }

        return $result;
    }
}
