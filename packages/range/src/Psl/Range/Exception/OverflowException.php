<?php

declare(strict_types=1);

namespace Psl\Range\Exception;

use Psl\Exception;

use function sprintf;

/**
 * @api
 */
final class OverflowException extends Exception\OverflowException implements ExceptionInterface
{
    /**
     * @pure
     */
    public static function whileIterating(int $lowerBound): static
    {
        return new static(sprintf(
            'An overflow occurred while iterating over an infinite range from the `$lowerBound` of %d.',
            $lowerBound,
        ));
    }
}
