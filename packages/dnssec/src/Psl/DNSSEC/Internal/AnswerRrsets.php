<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Internal;

use Psl\DNS\Exception\InvalidArgumentException;
use Psl\DNS\Internal\DNSName;
use Psl\DNS\Internal\Encoder;
use Psl\DNS\Record\CNAMERecord;
use Psl\DNS\Record\DNAMERecord;
use Psl\DNS\Record\RecordInterface;
use Psl\DNS\Record\RecordType;
use Psl\DNS\Record\RRSIGRecord;
use Psl\DNSSEC\Exception\InvalidProofException;

use function array_slice;
use function count;
use function strlen;
use function substr;

/**
 * Selects the answer RRsets that need DNSSEC validation.
 *
 * @internal
 */
final class AnswerRrsets
{
    /**
     * Select the query's RRsets and alias chain. Other answer RRsets are discarded.
     * All records use class IN; the wire decoder rejects other classes.
     *
     * @param list<RecordInterface> $answers
     *
     * @return array{array<string, non-empty-list<RecordInterface>>, array<string, true>, string, bool}
     *
     * @throws InvalidArgumentException If a DNAME substitution exceeds the DNS name limit.
     * @throws InvalidProofException If the alias chain is missing, loops, or disagrees with a DNAME.
     *
     * @pure
     */
    public static function select(array $answers, string $queryName, RecordType $queryType): array
    {
        $rrsets = [];
        foreach ($answers as $record) {
            if ($record instanceof RRSIGRecord) {
                continue;
            }

            $rrsets[self::id($record->name, $record->kind)][] = $record;
        }

        $selected = [];
        $synthesized = [];
        $visited = [];
        $answered = false;
        $name = DNSName::canonicalize($queryName);
        while (true) {
            if (isset($visited[$name]) || count($visited) > count($rrsets)) {
                throw InvalidProofException::forRRSIG($queryName);
            }

            $visited[$name] = true;

            $cnameId = self::id($name, RecordType::CNAME);
            $cname = $rrsets[$cnameId][0] ?? null;
            $dname = null;
            $dnameId = '';
            // The closest DNAME above the name applies. The root has none.
            foreach (array_slice(DNSName::getAncestors($name), 1, -1) as $ancestor) {
                $dnameId = $ancestor . '/' . RecordType::DNAME->value;
                $dname = $rrsets[$dnameId][0] ?? null;
                if ($dname !== null) {
                    break;
                }
            }

            if ($dname instanceof DNAMERecord) {
                if (count($rrsets[$dnameId]) !== 1) {
                    throw InvalidProofException::forRRSIG($name);
                }

                $selected[$dnameId] = $rrsets[$dnameId];
                $target = DNSName::canonicalize(
                    substr($name, 0, -strlen(DNSName::canonicalize($dname->name)))
                        . DNSName::canonicalize($dname->target),
                );
                Encoder::encodeName($target, raw: true);
                if ($cname instanceof CNAMERecord) {
                    if (count($rrsets[$cnameId]) !== 1 || DNSName::canonicalize($cname->target) !== $target) {
                        throw InvalidProofException::forRRSIG($name);
                    }

                    $selected[$cnameId] = $rrsets[$cnameId];
                    $synthesized[$cnameId] = true;
                }

                if ($queryType === RecordType::CNAME && $cname instanceof CNAMERecord) {
                    $answered = true;
                    break;
                }

                $name = $target;
                continue;
            }

            $id = self::id($name, $queryType);
            if (isset($rrsets[$id])) {
                $selected[$id] = $rrsets[$id];
                $answered = true;
                break;
            }

            if (!$cname instanceof CNAMERecord) {
                break;
            }

            if (count($rrsets[$cnameId]) !== 1) {
                throw InvalidProofException::forRRSIG($name);
            }

            $selected[$cnameId] = $rrsets[$cnameId];
            $name = DNSName::canonicalize($cname->target);
        }

        if ($selected === []) {
            throw InvalidProofException::forRRSIG($queryName);
        }

        return [$selected, $synthesized, $name, $answered];
    }

    /**
     * @pure
     */
    public static function id(string $name, RecordType $type): string
    {
        return DNSName::canonicalize($name) . '/' . $type->value;
    }
}
