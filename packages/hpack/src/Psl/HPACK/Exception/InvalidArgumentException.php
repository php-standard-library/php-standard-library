<?php

declare(strict_types=1);

namespace Psl\HPACK\Exception;

use Psl\Exception;
use Throwable;

/**
 * @inheritors InvalidTableIndexException|InvalidSizeException
 *
 * @api
 */
class InvalidArgumentException extends Exception\InvalidArgumentException implements ExceptionInterface
{
    /**
     * @psalm-mutation-free
     */
    protected function __construct(string $message, null|Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
