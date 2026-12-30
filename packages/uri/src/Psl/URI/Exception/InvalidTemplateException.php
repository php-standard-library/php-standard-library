<?php

declare(strict_types=1);

namespace Psl\URI\Exception;

/**
 * @api
 */
final class InvalidTemplateException extends InvalidArgumentException
{
    /**
     * @psalm-mutation-free
     */
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    /**
     * @pure
     */
    public static function forUnclosedExpression(int $position): self
    {
        return new self('Unclosed template expression at position ' . $position . '.');
    }

    /**
     * @pure
     */
    public static function forInvalidOperator(string $operator): self
    {
        return new self('Invalid template operator "' . $operator . '".');
    }

    /**
     * @pure
     */
    public static function forInvalidModifier(string $modifier): self
    {
        return new self('Invalid template modifier "' . $modifier . '".');
    }

    /**
     * @pure
     */
    public static function forEmptyVariableName(): self
    {
        return new self('Template variable name must not be empty.');
    }
}
