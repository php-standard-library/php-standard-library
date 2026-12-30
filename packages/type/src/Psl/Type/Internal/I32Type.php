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
 * @extends Type\Type<int<-2147483648, 2147483647>>
 *
 * @internal
 */
final readonly class I32Type extends Type\Type
{
    /**
     * @psalm-assert-if-true int<-2147483648, 2147483647> $value
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function matches(mixed $value): bool
    {
        return is_int($value) && $value >= -2_147_483_648 && $value <= 2_147_483_647;
    }

    /**
     * @throws CoercionException
     *
     * @return int<-2147483648, 2147483647>
     */
    #[Override]
    public function coerce(mixed $value): int
    {
        $integer = Type\int()->coerce($value);

        if ($integer >= -2_147_483_648 && $integer <= 2_147_483_647) {
            return $integer;
        }

        throw CoercionException::withValue($value, $this->toString());
    }

    /**
     * @psalm-assert int<-2147483648, 2147483647> $value
     *
     * @throws AssertException
     *
     * @return int<-2147483648, 2147483647>
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function assert(mixed $value): int
    {
        if (is_int($value) && $value >= -2_147_483_648 && $value <= 2_147_483_647) {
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
        return 'i32';
    }
}
