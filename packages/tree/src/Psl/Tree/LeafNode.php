<?php

declare(strict_types=1);

namespace Psl\Tree;

use Override;

/**
 * Immutable leaf node implementation (node with no children).
 *
 * @template-covariant T
 *
 * @implements NodeInterface<T>
 *
 * @api
 */
final readonly class LeafNode implements NodeInterface
{
    /**
     * @param T $value
     *
     * @psalm-mutation-free
     */
    public function __construct(
        private mixed $value,
    ) {}

    /**
     * @return T
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function getValue(): mixed
    {
        return $this->value;
    }

    /**
     * @return array{value: T, ...}
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function jsonSerialize(): array
    {
        return namespace\to_array($this);
    }
}
