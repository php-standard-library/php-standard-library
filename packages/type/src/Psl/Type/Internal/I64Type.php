<?php

declare(strict_types=1);

namespace Psl\Type\Internal;

use Override;
use Psl\Type;
use Psl\Type\Exception\AssertException;
use Psl\Type\Exception\CoercionException;

use function is_int;

/**
 * @extends Type\Type<int>
 *
 * @internal
 */
final readonly class I64Type extends Type\Type
{
    /**
     * @psalm-assert-if-true int $value
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function matches(mixed $value): bool
    {
        return is_int($value);
    }

    /**
     * @throws CoercionException
     *
     * @return int
     */
    #[Override]
    public function coerce(mixed $value): int
    {
        return Type\int()->coerce($value);
    }

    /**
     * @psalm-assert int $value
     *
     * @throws AssertException
     *
     * @return int
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function assert(mixed $value): int
    {
        if (is_int($value)) {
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
        return 'i64';
    }
}
