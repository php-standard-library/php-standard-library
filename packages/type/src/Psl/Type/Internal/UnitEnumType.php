<?php

declare(strict_types=1);

namespace Psl\Type\Internal;

use Override;
use Psl\Type;
use Psl\Type\Exception\AssertException;
use Psl\Type\Exception\CoercionException;
use UnitEnum;

use function sprintf;

/**
 * @template T of UnitEnum
 *
 * @extends Type\Type<T>
 *
 * @internal
 */
final readonly class UnitEnumType extends Type\Type
{
    /**
     * @psalm-mutation-free
     *
     * @param class-string<T> $enum
     */
    public function __construct(
        private string $enum,
    ) {}

    /**
     * @psalm-mutation-free
     */
    #[Override]
    public function matches(mixed $value): bool
    {
        return $value instanceof $this->enum;
    }

    /**
     * @throws CoercionException
     *
     * @return T
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function coerce(mixed $value): UnitEnum
    {
        if ($value instanceof $this->enum) {
            return $value;
        }

        throw CoercionException::withValue($value, $this->toString());
    }

    /**
     * @throws AssertException
     *
     * @return T
     *
     * @psalm-assert T $value
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function assert(mixed $value): UnitEnum
    {
        if ($value instanceof $this->enum) {
            return $value;
        }

        throw AssertException::withValue($value, $this->toString());
    }

    /**
     * @psalm-mutation-free
     */
    #[Override]
    public function toString(): string
    {
        return sprintf('unit-enum(%s)', $this->enum);
    }
}
