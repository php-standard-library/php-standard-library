<?php

declare(strict_types=1);

namespace Psl\Interoperability;

/**
 * @template T
 *
 * @api
 */
interface ToIntl
{
    /**
     * @return T
     *
     * @psalm-mutation-free
     */
    public function toIntl(): mixed;
}
