<?php

declare(strict_types=1);

namespace Psl\Interoperability;

/**
 * @template T
 *
 * @api
 */
interface FromStdlib
{
    /**
     * @param T $value
     *
     * @pure
     */
    public static function fromStdlib(mixed $value): static;
}
