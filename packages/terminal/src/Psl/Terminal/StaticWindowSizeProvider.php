<?php

declare(strict_types=1);

namespace Psl\Terminal;

/**
 * Window size provider that returns a fixed size.
 *
 * Useful for remote scenarios where the initial size is known,
 * and for testing.
 *
 * @api
 */
final readonly class StaticWindowSizeProvider implements WindowSizeProviderInterface
{
    /**
     * @param positive-int $width Number of columns.
     * @param positive-int $height Number of rows.
     *
     * @psalm-mutation-free
     */
    public function __construct(
        private int $width,
        private int $height,
    ) {}

    /**
     * @psalm-mutation-free
     */
    public function get(): array
    {
        return [$this->width, $this->height];
    }
}
