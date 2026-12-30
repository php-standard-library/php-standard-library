<?php

declare(strict_types=1);

namespace Psl\Range\Exception;

use Psl\Exception;

use function sprintf;

/**
 * @api
 */
final class InvalidRangeException extends Exception\InvalidArgumentException implements ExceptionInterface
{
    /**
     * @psalm-mutation-free
     */
    public function __construct(
        string $message,
        private readonly int $lowerBound,
        private readonly int $upperBound,
    ) {
        parent::__construct($message);
    }

    /**
     * @pure
     */
    public static function lowerBoundIsGreaterThanUpperBound(int $lowerBound, int $upperBound): self
    {
        return new self(
            sprintf('`$lowerBound` (%d) must be less than or equal to `$upperBound` (%d).', $lowerBound, $upperBound),
            $lowerBound,
            $upperBound,
        );
    }

    /**
     * Returns the lower bound.
     *
     * @psalm-mutation-free
     */
    public function getLowerBound(): int
    {
        return $this->lowerBound;
    }

    /**
     * Returns the upper bound.
     *
     * @psalm-mutation-free
     */
    public function getUpperBound(): int
    {
        return $this->upperBound;
    }
}
