<?php

declare(strict_types=1);

namespace Psl\Terminal\Event;

/**
 * Mouse modifier keys extracted from SGR mouse protocol.
 *
 * @immutable
 *
 * @api
 */
final readonly class MouseModifiers
{
    public const int SHIFT = 4;
    public const int ALT = 8;
    public const int CTRL = 16;

    /**
     * @psalm-mutation-free
     */
    public function __construct(
        public int $value = 0,
    ) {}

    /**
     * @psalm-mutation-free
     */
    public function shift(): bool
    {
        return ($this->value & self::SHIFT) !== 0;
    }

    /**
     * @psalm-mutation-free
     */
    public function alt(): bool
    {
        return ($this->value & self::ALT) !== 0;
    }

    /**
     * @psalm-mutation-free
     */
    public function ctrl(): bool
    {
        return ($this->value & self::CTRL) !== 0;
    }
}
