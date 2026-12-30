<?php

declare(strict_types=1);

namespace Psl\Type\Internal;

use Override;
use Psl\Type;
use Psl\Type\Exception\AssertException;
use Psl\Type\Exception\CoercionException;

use function is_int;

/**
 * @extends Type\Type<int<-32768, 32767>>
 *
 * @internal
 */
final readonly class I16Type extends Type\Type
{
    /**
     * @psalm-assert-if-true int<-32768, 32767> $value
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function matches(mixed $value): bool
    {
        return is_int($value) && $value >= -32_768 && $value <= 32_767;
    }

    /**
     * @throws CoercionException
     *
     * @return int<-32768, 32767>
     */
    #[Override]
    public function coerce(mixed $value): int
    {
        $integer = Type\int()->coerce($value);

        if ($integer >= -32_768 && $integer <= 32_767) {
            return $integer;
        }

        throw CoercionException::withValue($value, $this->toString());
    }

    /**
     * @psalm-assert int<-32768, 32767> $value
     *
     * @throws AssertException
     *
     * @return int<-32768, 32767>
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function assert(mixed $value): int
    {
        if (is_int($value) && $value >= -32_768 && $value <= 32_767) {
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
        return 'i16';
    }
}
