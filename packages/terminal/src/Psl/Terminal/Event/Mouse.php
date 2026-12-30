<?php

declare(strict_types=1);

namespace Psl\Terminal\Event;

/**
 * Represents a mouse event.
 *
 * @immutable
 *
 * @api
 */
final readonly class Mouse
{
    /**
     * @psalm-mutation-free
     */
    public function __construct(
        public MouseKind $kind,
        public int $column,
        public int $row,
        public MouseButton $button = MouseButton::None,
        public MouseModifiers $modifiers = new MouseModifiers(),
    ) {}
}
