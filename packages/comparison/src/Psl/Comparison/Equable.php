<?php

declare(strict_types=1);

namespace Psl\Comparison;

/**
 * @template T
 *
 * @api
 */
interface Equable
{
    /**
     * @param T $other
     *
     * @psalm-mutation-free
     */
    public function equals(mixed $other): bool;
}
