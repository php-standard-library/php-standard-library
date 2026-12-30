<?php

declare(strict_types=1);

namespace Psl\Comparison;

use Psl\Comparison\Exception\IncomparableException;

/**
 * @template T
 *
 * @api
 */
interface Comparable
{
    /**
     * @param T $other
     *
     * @optionallyThrows IncomparableException - In case you want to bail out on specific comparisons.
     *
     * @psalm-mutation-free
     */
    public function compare(mixed $other): Order;
}
