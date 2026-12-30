<?php

declare(strict_types=1);

namespace Psl\Comparison;

/**
 * @template T
 *
 * @param T $a
 * @param T $b
 *
 * This method can be used as a sorter callback function for Comparable items.
 *
 * Vec\sort($list, Comparable\sort(...))
 *
 * @pure
 *
 * @api
 */
function sort(mixed $a, mixed $b): int
{
    return namespace\compare($a, $b)->value;
}
