<?php

declare(strict_types=1);

namespace Psl\Comparison;

/**
 * @template T
 *
 * @param T $a
 * @param T $b
 *
 * @pure
 *
 * @api
 */
function not_equal(mixed $a, mixed $b): bool
{
    return namespace\compare($a, $b) !== Order::Equal;
}
