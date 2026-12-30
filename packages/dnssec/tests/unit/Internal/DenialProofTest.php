<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Tests\Unit\Internal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psl\DateTime\Duration;
use Psl\DNS\Internal\Base32Hex;
use Psl\DNS\Internal\Encoder;
use Psl\DNS\Record\NSEC3Record;
use Psl\DNS\Record\NSECRecord;
use Psl\DNS\Record\RecordInterface;
use Psl\DNS\Record\RecordType;
use Psl\DNSSEC\Exception\InvalidProofException;
use Psl\DNSSEC\Internal\NSEC\NSECProofValidator;

use function array_filter;
use function array_keys;
use function array_map;
use function array_reverse;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function ksort;
use function sha1;
use function strpos;
use function strval;
use function substr;

use const SORT_STRING;

/**
 * Builds the denial records of small zones, and compares what each set of them proves with what the zone holds.
 *
 * @mago-expect lint:kan-defect
 */
final class DenialProofTest extends TestCase
{
    private const string APEX = 'example';

    private const string NODATA = 'the name lacks the type';
    private const string NXDOMAIN = 'the name does not exist';
    private const string NEITHER = 'the name has an answer, or is in another zone';

    /**
     * @return iterable<string, array{array<string, list<RecordType>>, list<string>}>
     */
    public static function zones(): iterable
    {
        $a = [RecordType::A];

        yield 'only an apex' => [[], ['', 'nope', 'a.b']];
        yield 'alias, DNAME and empty nonterminal' => [
            ['alias' => [RecordType::CNAME], 'd' => [RecordType::DNAME], 'x.ent' => $a, 'z' => $a],
            ['alias', 'd', 'q.d', 'ent', 'q.ent', 'nope', 'z', 'zz', ''],
        ];
        yield 'wildcard at the apex' => [
            ['*' => $a, 'a.b.w' => $a, 'host' => $a],
            ['*', 'nope', 'q.w', 'w', 'b.w', 'q.b.w', 'host', 'q.host', 'zz'],
        ];
        yield 'wildcard below the apex' => [
            ['*.w' => $a, 'a.b.w' => $a, 'z' => $a],
            ['q.w', 'q.q.w', 'w', 'q.b.w', 'nope', 'zz'],
        ];
        yield 'wildcard without records' => [
            ['a.*' => $a, 'host' => $a],
            ['*', 'a.*', 'q', 'q.q', 'host', 'q.host', 'zz'],
        ];
        yield 'wildcard alias' => [['*' => [RecordType::CNAME], 'host' => $a], ['nope', 'host', 'q.host']];
        yield 'delegations' => [
            ['a' => $a, 's' => [RecordType::NS, RecordType::DS], 'u' => [RecordType::NS], 'z' => $a],
            ['s', 'q.s', 'u', 'q.u', 'nope', 'zz'],
        ];
        yield 'numbers' => [['1' => $a, '10' => $a, '100' => $a, '9' => $a], ['1', '10', '100', '9', '5', '50', '99']];
    }

    /**
     * @param array<string, list<RecordType>> $names
     * @param list<string> $queries
     */
    #[DataProvider('zones')]
    public function testNsecProvesWhatTheZoneHolds(array $names, array $queries): void
    {
        $names = self::absolute($names);
        $owners = [];
        foreach (array_keys($names) as $name) {
            // A zero byte sorts before all others, as the end of a label does.
            $owners[implode("\0", array_reverse(explode('.', (string) $name)))] = (string) $name;
        }

        ksort($owners, SORT_STRING);
        $owners = array_values($owners);
        $records = [];
        foreach ($owners as $i => $owner) {
            $types = [...$names[$owner], RecordType::RRSIG, RecordType::NSEC];
            $records[] = new NSECRecord($owner, Duration::seconds(300), $owners[$i + 1] ?? $owners[0], $types);
        }

        $this->assertProofs($names, $queries, $records);
    }

    /**
     * @param array<string, list<RecordType>> $names
     * @param list<string> $queries
     */
    #[DataProvider('zones')]
    public function testNsec3ProvesWhatTheZoneHolds(array $names, array $queries): void
    {
        $names = self::absolute($names);

        $this->assertProofs($names, $queries, self::nsec3($names, 0));
    }

    /**
     * @param array<string, list<RecordType>> $names
     * @param list<string> $queries
     */
    #[DataProvider('zones')]
    public function testNsec3OptOutProvesWhatTheZoneHolds(array $names, array $queries): void
    {
        $names = self::absolute($names);

        $this->assertProofs($names, $queries, self::nsec3($names, 1));
    }

    /**
     * @param array<string, list<RecordType>> $names
     * @param list<string> $queries
     * @param non-empty-list<RecordInterface> $records All denial records of the zone.
     */
    private function assertProofs(array $names, array $queries, array $records): void
    {
        $rejected = [];
        $forged = [];
        foreach (self::claims($names, $queries) as [$query, $kind, $claim, $isTrue]) {
            if ($isTrue) {
                if (self::prove($claim, $query, $kind, $records) === null) {
                    $rejected[] = "{$query} {$kind->name}: {$claim}";
                }

                continue;
            }

            foreach (self::subsets($records) as $subset) {
                if (self::prove($claim, $query, $kind, $subset) !== true) {
                    continue;
                }

                $owners = implode(', ', array_map(static fn(RecordInterface $r): string => $r->name, $subset));
                $forged[] = "{$query} {$kind->name}: {$claim}, by {$owners}";
            }
        }

        static::assertSame([], $rejected, 'All records of the zone must prove what is true.');
        static::assertSame([], $forged, 'No records of the zone can prove what is false.');
    }

    /**
     * @param array<string, list<RecordType>> $names
     * @param list<string> $queries
     *
     * @return iterable<array{string, RecordType, string, bool}> A name, a type, a claim about them, and whether it is true.
     */
    private static function claims(array $names, array $queries): iterable
    {
        foreach ($queries as $query) {
            $query = $query === '' ? self::APEX : $query . '.' . self::APEX;
            foreach ([RecordType::A, RecordType::AAAA, RecordType::DS] as $kind) {
                // The parent zone answers for the DS records of an apex.
                if ($query === self::APEX && $kind === RecordType::DS) {
                    continue;
                }

                $truth = self::truth($names, $query, $kind);
                yield [$query, $kind, self::NODATA, $truth === self::NODATA];
                yield [$query, $kind, self::NXDOMAIN, $truth === self::NXDOMAIN];
            }
        }
    }

    /**
     * @param non-empty-list<RecordInterface> $records
     *
     * @return null|bool Whether the proof is secure, or null if there is none.
     */
    private static function prove(string $claim, string $query, RecordType $kind, array $records): null|bool
    {
        try {
            return $claim === self::NXDOMAIN
                ? NSECProofValidator::validateNxdomain($query, $records)
                : NSECProofValidator::validateNodata($query, $kind, $records);
        } catch (InvalidProofException) {
            return null;
        }
    }

    /**
     * Every set of up to three records, which is the most that a proof needs.
     *
     * @param non-empty-list<RecordInterface> $records
     *
     * @return iterable<non-empty-list<RecordInterface>>
     */
    private static function subsets(array $records): iterable
    {
        $count = count($records);
        for ($i = 0; $i < $count; $i++) {
            yield [$records[$i]];

            for ($j = $i + 1; $j < $count; $j++) {
                yield [$records[$i], $records[$j]];

                for ($k = $j + 1; $k < $count; $k++) {
                    yield [$records[$i], $records[$j], $records[$k]];
                }
            }
        }
    }

    /**
     * @param array<string, list<RecordType>> $names
     */
    private static function truth(array $names, string $query, RecordType $kind): string
    {
        $exists = [];
        foreach (array_keys($names) as $name) {
            foreach (self::ancestors((string) $name) as $ancestor) {
                $exists[$ancestor] = true;
            }
        }

        foreach (self::ancestors($query) as $ancestor) {
            $types = $names[$ancestor] ?? [];
            $isDelegation = $ancestor !== self::APEX && in_array(RecordType::NS, $types, true);
            if (
                $ancestor === $query
                    ? $isDelegation && $kind !== RecordType::DS
                    : $isDelegation || in_array(RecordType::DNAME, $types, true)
            ) {
                return self::NEITHER;
            }
        }

        $name = $query;
        if (!isset($exists[$query])) {
            $encloser = array_values(array_filter(
                self::ancestors($query),
                static fn(string $a): bool => isset($exists[$a]),
            ))[0];
            $name = '*.' . $encloser;
            if (!isset($exists[$name])) {
                return self::NXDOMAIN;
            }
        }

        $types = $names[$name] ?? [];

        return in_array($kind, $types, true) || in_array(RecordType::CNAME, $types, true)
            ? self::NEITHER
            : self::NODATA;
    }

    /**
     * @param array<string, list<RecordType>> $names
     *
     * @return non-empty-list<NSEC3Record>
     */
    private static function nsec3(array $names, int $flags): array
    {
        $hashes = [];
        foreach ($names as $name => $types) {
            $isUnsigned = $types === [RecordType::NS];
            if ($flags === 1 && $isUnsigned) {
                continue;
            }

            foreach (self::ancestors((string) $name) as $ancestor) {
                $hashes[Base32Hex::encode(sha1(Encoder::encodeName($ancestor), true))] = $names[$ancestor] ?? [];
            }
        }

        ksort($hashes, SORT_STRING);
        $owners = array_map(strval(...), array_keys($hashes));
        $records = [];
        foreach ($owners as $i => $owner) {
            $records[] = new NSEC3Record(
                $owner . '.' . self::APEX,
                Duration::seconds(300),
                1,
                $flags,
                0,
                '',
                $owners[$i + 1] ?? $owners[0],
                $hashes[$owner],
            );
        }

        return $records;
    }

    /**
     * @return non-empty-list<string> The name and its ancestors, up to the apex.
     */
    private static function ancestors(string $name): array
    {
        $ancestors = [$name];
        while ($name !== self::APEX) {
            $name = substr($name, (int) strpos($name, '.') + 1);
            $ancestors[] = $name;
        }

        return $ancestors;
    }

    /**
     * @param array<string, list<RecordType>> $names
     *
     * @return array<string, list<RecordType>>
     */
    private static function absolute(array $names): array
    {
        $zone = [self::APEX => [RecordType::NS, RecordType::SOA, RecordType::DNSKEY]];
        foreach ($names as $name => $types) {
            $zone[$name . '.' . self::APEX] = $types;
        }

        return $zone;
    }
}
