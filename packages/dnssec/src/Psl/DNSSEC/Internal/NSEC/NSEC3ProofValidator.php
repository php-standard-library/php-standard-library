<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Internal\NSEC;

use Psl\DNS\Exception\InvalidArgumentException;
use Psl\DNS\Internal\Base32Hex;
use Psl\DNS\Internal\DNSName;
use Psl\DNS\Record\NSEC3Record;
use Psl\DNS\Record\RecordType;
use Psl\DNSSEC\Exception\InvalidProofException;

use function array_filter;
use function array_values;
use function in_array;
use function strcmp;
use function strpos;
use function strtoupper;
use function substr;

/**
 * Validates NSEC3 denial-of-existence proofs per RFC 5155.
 *
 * @see https://datatracker.ietf.org/doc/html/rfc5155
 *
 * @internal
 */
final class NSEC3ProofValidator
{
    private const int SHA1 = 1;

    private const int OPT_OUT = 1;

    /**
     * NSEC3 NXDOMAIN per RFC 5155 Section 8.4.
     *
     * @param non-empty-list<NSEC3Record> $nsec3Records
     *
     * @return bool Whether the proof is secure rather than NSEC3 Opt-Out.
     *
     * @throws InvalidProofException If the NSEC3 parameters are invalid.
     * @throws InvalidProofException If the NSEC3 proof is invalid.
     * @throws InvalidProofException If the NSEC3 iteration count exceeds safety limits.
     * @throws InvalidArgumentException If the zone name cannot be encoded.
     * @throws InvalidProofException If the NSEC3 hash computation fails.
     *
     * @pure
     */
    public static function validateNxdomain(string $queryName, array $nsec3Records): bool
    {
        $usable = self::filterUsable($nsec3Records);
        [$wildcard, $covering] = self::findClosestEncloser($queryName, $usable);
        if (self::findCovering($usable, self::hash($wildcard, $nsec3Records[0])) === null) {
            throw InvalidProofException::forNSEC3WildcardNotCovered($queryName);
        }

        return !self::isOptOut($covering);
    }

    /**
     * NSEC3 NODATA per RFC 5155 Sections 8.5 to 8.7.
     *
     * @param non-empty-list<NSEC3Record> $nsec3Records
     *
     * @return bool Whether the proof is secure rather than NSEC3 Opt-Out.
     *
     * @throws InvalidProofException If the NSEC3 parameters are invalid.
     * @throws InvalidProofException If the NSEC3 proof is invalid.
     * @throws InvalidProofException If the NSEC3 iteration count exceeds safety limits.
     * @throws InvalidArgumentException If the zone name cannot be encoded.
     * @throws InvalidProofException If the NSEC3 hash computation fails.
     *
     * @pure
     */
    public static function validateNodata(string $queryName, RecordType $queryKind, array $nsec3Records): bool
    {
        $usable = self::filterUsable($nsec3Records);
        $matching = self::findMatching($usable, self::hash($queryName, $nsec3Records[0]));
        $secure = true;
        if ($matching === null) {
            // The name does not exist, so either a wildcard answers for it or it is an unsigned delegation.
            try {
                [$wildcard, $covering] = self::findClosestEncloser($queryName, $usable);
            } catch (InvalidProofException) {
                throw InvalidProofException::forNSEC3NameNotMatched($queryName);
            }

            $secure = !self::isOptOut($covering);
            if ($queryKind === RecordType::DS && !$secure) {
                return false;
            }

            $matching = self::findMatching($usable, self::hash($wildcard, $nsec3Records[0]));
            if ($matching === null) {
                throw InvalidProofException::forNSEC3NameNotMatched($queryName);
            }
        }

        $type = NSECProofValidator::findContradiction($matching->types, $queryName, $queryKind);
        if ($type !== null) {
            throw InvalidProofException::forNSEC3TypeExists($queryName, $type->name);
        }

        return $secure;
    }

    /**
     * Validate a wildcard answer's next closer proof per RFC 5155 Section 8.8.
     *
     * @param non-empty-list<NSEC3Record> $nsec3Records Verified records from the answer's zone.
     *
     * @return bool Whether the covering record has Opt-Out clear.
     *
     * @throws InvalidProofException If the next closer name is not covered.
     * @throws InvalidArgumentException If the name cannot be encoded.
     *
     * @pure
     */
    public static function validateWildcard(string $nextCloser, array $nsec3Records): bool
    {
        $usable = self::filterUsable($nsec3Records);
        $hash = self::hash($nextCloser, $nsec3Records[0]);
        $covering = self::findCovering($usable, $hash);
        if ($covering === null || self::findMatching($usable, $hash) !== null) {
            throw InvalidProofException::forNextCloserNotCovered($nextCloser);
        }

        return !self::isOptOut($covering);
    }

    /**
     * Validate DS non-existence per RFC 5155 Sections 8.3 and 8.6.
     *
     * The proof is a record that matches the name and has no DS type, or one that shows that the name does not exist.
     * With the Opt-Out flag, the name could be an unsigned delegation that has no record.
     *
     * @param non-empty-list<NSEC3Record> $nsec3Records
     *
     * @return bool Whether the proof establishes an unsigned delegation.
     *
     * @throws InvalidProofException If the NSEC3 parameters are invalid.
     * @throws InvalidProofException If the NSEC3 proof is invalid.
     * @throws InvalidProofException If the NSEC3 iteration count exceeds safety limits.
     * @throws InvalidArgumentException If the zone name cannot be encoded.
     * @throws InvalidProofException If the NSEC3 hash computation fails.
     *
     * @pure
     */
    public static function validateDsNonExistence(string $queryName, array $nsec3Records): bool
    {
        $usable = self::filterUsable($nsec3Records);
        $matching = self::findMatching($usable, self::hash($queryName, $nsec3Records[0]));
        if ($matching === null) {
            try {
                return self::isOptOut(self::findClosestEncloser($queryName, $usable)[1]);
            } catch (InvalidProofException) {
                throw InvalidProofException::forDSNotProven($queryName);
            }
        }

        foreach ([RecordType::DS, RecordType::CNAME, RecordType::SOA] as $type) {
            if (in_array($type, $matching->types, true)) {
                throw InvalidProofException::forNSEC3TypeExists($queryName, $type->name);
            }
        }

        return in_array(RecordType::NS, $matching->types, true);
    }

    /**
     * Prove that a name does not exist, with its closest encloser, per RFC 5155 Section 8.3.
     *
     * @param list<NSEC3Record> $nsec3Records
     *
     * @return array{string, NSEC3Record} The wildcard below the closest encloser, and the record that covers the next closer name.
     *
     * @throws InvalidProofException If the proof is incomplete, or if a delegation or DNAME moves the name out of the zone.
     * @throws InvalidArgumentException If the name cannot be encoded.
     *
     * @pure
     */
    private static function findClosestEncloser(string $queryName, array $nsec3Records): array
    {
        $nextCloserHash = null;
        foreach (DNSName::getAncestors(DNSName::canonicalize($queryName)) as $ancestor) {
            $hash = $nsec3Records === [] ? '' : self::hash($ancestor, $nsec3Records[0]);
            $matching = self::findMatching($nsec3Records, $hash);
            if ($matching === null) {
                $nextCloserHash = $hash;
                continue;
            }

            if ($nextCloserHash === null || NSECProofValidator::cutsZone($matching->types)) {
                break;
            }

            $covering = self::findCovering($nsec3Records, $nextCloserHash);
            if ($covering === null) {
                throw InvalidProofException::forNextCloserNotCovered($queryName);
            }

            return [$ancestor === '.' ? '*' : '*.' . $ancestor, $covering];
        }

        throw InvalidProofException::forNoClosestEncloser($queryName);
    }

    /**
     * Leave out the records with unknown flags, which a validator must ignore (RFC 5155 section 8.2).
     *
     * @param non-empty-list<NSEC3Record> $nsec3Records
     *
     * @return list<NSEC3Record>
     *
     * @throws InvalidProofException If the parameters differ between records, or the hash algorithm is unknown.
     *
     * @pure
     */
    private static function filterUsable(array $nsec3Records): array
    {
        $first = $nsec3Records[0];
        foreach ($nsec3Records as $nsec3) {
            if (
                $nsec3->hashAlgorithm !== $first->hashAlgorithm
                || $nsec3->iterations !== $first->iterations
                || $nsec3->salt !== $first->salt
            ) {
                throw InvalidProofException::forInconsistentParameters();
            }
        }

        if ($first->hashAlgorithm !== self::SHA1) {
            throw InvalidProofException::forUnsupportedHashAlgorithm($first->hashAlgorithm);
        }

        return array_values(array_filter(
            $nsec3Records,
            static fn(NSEC3Record $nsec3): bool => $nsec3->flags === 0 || $nsec3->flags === self::OPT_OUT,
        ));
    }

    /**
     * Hash a name with the parameters of a record.
     *
     * @throws InvalidProofException If the iteration count exceeds safety limits or the hash computation fails.
     * @throws InvalidArgumentException If the name cannot be encoded.
     *
     * @pure
     */
    private static function hash(string $name, NSEC3Record $parameters): string
    {
        return strtoupper(Base32Hex::encode(NSEC3Hash::compute(
            $name,
            $parameters->hashAlgorithm,
            $parameters->iterations,
            $parameters->salt,
        )));
    }

    /**
     * @pure
     */
    private static function isOptOut(NSEC3Record $nsec3): bool
    {
        return $nsec3->flags === self::OPT_OUT;
    }

    /**
     * Find the NSEC3 record whose owner has a hash value.
     *
     * @param list<NSEC3Record> $nsec3Records
     *
     * @pure
     */
    private static function findMatching(array $nsec3Records, string $hash): null|NSEC3Record
    {
        foreach ($nsec3Records as $nsec3) {
            if (self::extractOwnerHash($nsec3) === $hash) {
                return $nsec3;
            }
        }

        return null;
    }

    /**
     * Find the NSEC3 record that covers a hash value.
     *
     * @param list<NSEC3Record> $nsec3Records
     *
     * @pure
     */
    private static function findCovering(array $nsec3Records, string $hash): null|NSEC3Record
    {
        foreach ($nsec3Records as $nsec3) {
            if (self::coversHash($nsec3, $hash)) {
                return $nsec3;
            }
        }

        return null;
    }

    /**
     * Check if an NSEC3 record covers a hash value.
     *
     * The hash falls in the open interval (ownerHash, nextHashedOwnerName).
     * Handles wrap-around for the last NSEC3 in the zone, which is also the first when it is the only one.
     *
     * @pure
     */
    private static function coversHash(NSEC3Record $nsec3, string $hash): bool
    {
        // Not `<` and `>`, which compare hashes such as `1E5` and `100000` as numbers.
        $owner = self::extractOwnerHash($nsec3);
        $next = strtoupper($nsec3->nextHashedOwnerName);
        $isAfterOwner = strcmp($hash, $owner) > 0;
        $isBeforeNext = strcmp($hash, $next) < 0;

        return strcmp($owner, $next) < 0 ? $isAfterOwner && $isBeforeNext : $isAfterOwner || $isBeforeNext;
    }

    /**
     * Extract the hashed owner name from the first label of an NSEC3 record's name.
     *
     * @pure
     */
    private static function extractOwnerHash(NSEC3Record $nsec3): string
    {
        $name = strtoupper(DNSName::canonicalize($nsec3->name));
        $dotPos = strpos($name, '.');

        return $dotPos === false ? $name : substr($name, 0, $dotPos);
    }
}
