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
function greater(mixed $a, mixed $b): bool
{
    return namespace\compare($a, $b) === Order::Greater;
}
