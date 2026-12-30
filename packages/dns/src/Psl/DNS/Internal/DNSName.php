<?php

declare(strict_types=1);

namespace Psl\DNS\Internal;

use Psl\DNS\Exception\InvalidArgumentException;

use function array_reverse;
use function count;
use function explode;
use function implode;
use function min;
use function ord;
use function rtrim;
use function strcmp;
use function strpos;
use function strtolower;
use function substr;

/**
 * DNS name utilities for canonical ordering and ancestor computation.
 *
 * @internal
 */
final class DNSName
{
    /**
     * Get the one spelling of a name that all others with the same encoded form share.
     *
     * It is in lowercase, has no trailing dot or empty labels, and has its Unicode labels in Punycode, like the name
     * that a signature covers. The root is an empty string. A name that cannot be encoded only loses its case and
     * trailing dot.
     *
     * @pure
     */
    public static function canonicalize(string $name): string
    {
        $name = strtolower($name);
        try {
            $wire = Encoder::encodeName($name, allowNull: true);
        } catch (InvalidArgumentException) {
            return rtrim($name, '.');
        }

        $labels = [];
        for ($offset = 0; ($length = ord($wire[$offset])) > 0; $offset += $length + 1) {
            $labels[] = substr($wire, $offset + 1, $length);
        }

        return implode('.', $labels);
    }

    /**
     * Compare two names in their canonical form.
     *
     * @pure
     */
    public static function caselessEquals(string $a, string $b): bool
    {
        return self::canonicalize($a) === self::canonicalize($b);
    }

    /**
     * Canonical DNS name ordering per RFC 4034 Section 6.1.
     *
     * Names are compared label-by-label from the rightmost label, and labels octet by octet.
     *
     * @pure
     */
    public static function canonicalOrder(string $a, string $b): int
    {
        $a = self::canonicalize($a);
        $b = self::canonicalize($b);
        $labelsA = $a !== '' ? explode('.', $a) : [];
        $labelsB = $b !== '' ? explode('.', $b) : [];

        $labelsA = array_reverse($labelsA);
        $labelsB = array_reverse($labelsB);

        $countA = count($labelsA);
        $countB = count($labelsB);
        $minCount = min($countA, $countB);

        for ($i = 0; $i < $minCount; $i++) {
            // Not `<=>`, which compares labels such as `10` and `9` as numbers.
            $cmp = strcmp($labelsA[$i], $labelsB[$i]);
            if ($cmp !== 0) {
                return $cmp;
            }
        }

        return $countA <=> $countB;
    }

    /**
     * Get all ancestor names from most specific to root.
     *
     * @return list<string>
     *
     * @pure
     */
    public static function getAncestors(string $name): array
    {
        if ($name === '' || $name === '.') {
            return ['.'];
        }

        $ancestors = [$name];
        $current = $name;

        while (true) {
            $dotPos = strpos($current, '.');
            if ($dotPos === false) {
                $ancestors[] = '.';
                break;
            }

            $current = substr($current, $dotPos + 1);
            $ancestors[] = $current;
        }

        return $ancestors;
    }

    /**
     * Get the parent name of a domain.
     *
     * @pure
     */
    public static function getParentName(string $name): string
    {
        if ($name === '' || $name === '.') {
            return '.';
        }

        $dotPos = strpos($name, '.');
        if ($dotPos === false) {
            return '.';
        }

        return substr($name, $dotPos + 1);
    }
}
