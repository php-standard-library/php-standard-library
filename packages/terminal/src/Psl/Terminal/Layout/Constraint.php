<?php

declare(strict_types=1);

namespace Psl\Terminal\Layout;

/**
 * Describes how a layout segment should be sized.
 *
 * @immutable
 *
 * @api
 */
final readonly class Constraint
{
    /**
     * @param ConstraintKind $kind The constraint kind.
     * @param int $size The fixed or min/max size.
     * @param Constraint|null $inner The inner constraint for min/max wrappers.
     *
     * @psalm-mutation-free
     */
    private function __construct(
        public ConstraintKind $kind,
        public int $size,
        public null|Constraint $inner,
    ) {}

    /**
     * Create a fill constraint, takes all remaining space.
     *
     * @pure
     */
    public static function fill(): self
    {
        return new self(ConstraintKind::Fill, 0, null);
    }

    /**
     * Create a fixed-size constraint.
     *
     * @pure
     */
    public static function fixed(int $size): self
    {
        return new self(ConstraintKind::Fixed, $size, null);
    }

    /**
     * Create a minimum-size constraint wrapping another constraint.
     *
     * @pure
     */
    public static function min(int $min, Constraint $constraint): self
    {
        return new self(ConstraintKind::Min, $min, $constraint);
    }

    /**
     * Create a maximum-size constraint wrapping another constraint.
     *
     * @pure
     */
    public static function max(int $max, Constraint $constraint): self
    {
        return new self(ConstraintKind::Max, $max, $constraint);
    }

    /**
     * @psalm-mutation-free
     */
    public function isFill(): bool
    {
        return $this->kind === ConstraintKind::Fill;
    }

    /**
     * @psalm-mutation-free
     */
    public function isFixed(): bool
    {
        return $this->kind === ConstraintKind::Fixed;
    }

    /**
     * @psalm-mutation-free
     */
    public function isMin(): bool
    {
        return $this->kind === ConstraintKind::Min;
    }

    /**
     * @psalm-mutation-free
     */
    public function isMax(): bool
    {
        return $this->kind === ConstraintKind::Max;
    }
}
