<?php

declare(strict_types=1);

namespace Psl\Type\Internal;

use Override;
use Psl\Type;
use Psl\Type\Exception\AssertException;
use Psl\Type\Exception\CoercionException;

use function is_int;
use function Psl\Type;

/**
 * @extends Type\Type<int<0, 4294967295>>
 *
 * @internal
 */
final readonly class U32Type extends Type\Type
{
    /**
     * @psalm-assert-if-true int<0, 4294967295> $value
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function matches(mixed $value): bool
    {
        return is_int($value) && $value >= 0 && $value <= 4_294_967_295;
    }

    /**
     * @throws CoercionException
     *
     * @return int<0, 4294967295>
     */
    #[Override]
    public function coerce(mixed $value): int
    {
        $integer = Type\int()->coerce($value);

        if ($integer >= 0 && $integer <= 4_294_967_295) {
            return $integer;
        }

        throw CoercionException::withValue($value, $this->toString());
    }

    /**
     * @psalm-assert int<0, 4294967295> $value
     *
     * @throws AssertException
     *
     * @return int<0, 4294967295>
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function assert(mixed $value): int
    {
        if (is_int($value) && $value >= 0 && $value <= 4_294_967_295) {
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
        return 'u32';
    }
}
