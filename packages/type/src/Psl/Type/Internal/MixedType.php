<?php

declare(strict_types=1);

namespace Psl\Type\Internal;

use Override;
use Psl\Type\Type;

/**
 * @extends Type<mixed>
 *
 * @internal
 */
final readonly class MixedType extends Type
{
    /**
     * @psalm-assert-if-true mixed $value
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function matches(mixed $value): bool
    {
        return true;
    }

    /**
     * @psalm-assert mixed $value
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function coerce(mixed $value): mixed
    {
        return $value;
    }

    /**
     * @psalm-assert mixed $value
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function assert(mixed $value): mixed
    {
        return $value;
    }

    /**
     * @psalm-mutation-free
     */
    #[Override]
    public function toString(): string
    {
        return 'mixed';
    }
}
