<?php

declare(strict_types=1);

namespace Psl\Type\Internal;

use Override;
use Psl\Type;
use Psl\Type\Exception\AssertException;
use Psl\Type\Exception\CoercionException;

use function is_bool;
use function is_string;
use function mb_strtolower;

/**
 * @extends Type\Type<bool>
 *
 * @internal
 */
final readonly class BoolType extends Type\Type
{
    /**
     * @psalm-assert-if-true bool $value
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function matches(mixed $value): bool
    {
        return is_bool($value);
    }

    /**
     * @throws CoercionException
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function coerce(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (0 === $value || '0' === $value) {
            return false;
        }

        if (1 === $value || '1' === $value) {
            return true;
        }

        if (is_string($value)) {
            $lower = mb_strtolower($value);
            if ('true' === $lower) {
                return true;
            }

            if ('false' === $lower) {
                return false;
            }
        }

        throw CoercionException::withValue($value, $this->toString());
    }

    /**
     * @psalm-assert bool $value
     *
     * @throws AssertException
     *
     * @psalm-mutation-free
     */
    #[Override]
    public function assert(mixed $value): bool
    {
        if (is_bool($value)) {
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
        return 'bool';
    }
}
