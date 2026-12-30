<?php

declare(strict_types=1);

namespace Psl\Interoperability;

/**
 * @template T
 *
 * @api
 */
interface ToStdlib
{
    /**
     * @return T
     *
     * @psalm-mutation-free
     */
    public function toStdlib(): mixed;
}
