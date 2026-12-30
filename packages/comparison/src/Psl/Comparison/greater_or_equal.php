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
function greater_or_equal(mixed $a, mixed $b): bool
{
    $order = namespace\compare($a, $b);

    return $order === Order::Equal || $order === Order::Greater;
}
