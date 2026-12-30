<?php

declare(strict_types=1);

namespace Psl\Type\Internal;

use Override;
use Psl\Type;
use Psl\Type\Exception\AssertException;
use Psl\Type\Exception\CoercionException;

use function Psl\Type;

/**
 * @extends Type\Type<float>
 *
 * @internal
 */
final readonly class F64Type extends Type\Type
{
    /**
     * @psalm-assert-if-true float $value
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function matches(mixed $value): bool
    {
        return Type\float()->matches($value);
    }

    /**
     * @throws CoercionException
     *
     * @return float
     */
    #[Override]
    public function coerce(mixed $value): float
    {
        return Type\float()->coerce($value);
    }

    /**
     * @psalm-assert float $value
     *
     * @throws AssertException
     *
     * @return float
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function assert(mixed $value): float
    {
        return Type\float()->assert($value);
    }

    /**
     * @psalm-mutation-free
     */
    #[Override]
    public function toString(): string
    {
        return 'f64';
    }
}
