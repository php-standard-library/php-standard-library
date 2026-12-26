<?php

declare(strict_types=1);

namespace Psl\Dict;

use Stringable;

use function array_diff;
use function array_map;
use function array_values;

/**
 * Computes the difference of iterables.
 *
 * @template Tk of array-key
 * @template Tv of scalar|null|resource|Stringable
 *
 * @param iterable<Tk, Tv> $first
 * @param iterable<Tk, Tv> $second
 * @param iterable<Tk, Tv> ...$rest
 *
 * @return array<Tk, Tv>
 *
 * @api
 */
function diff(iterable $first, iterable $second, iterable ...$rest): array
{
    return array_diff(
        namespace\from_iterable($first),
        namespace\from_iterable($second),
        ...array_map(namespace\from_iterable(...), array_values($rest)),
    );
}
