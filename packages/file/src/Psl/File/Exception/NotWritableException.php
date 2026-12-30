<?php

declare(strict_types=1);

namespace Psl\File\Exception;

use function sprintf;

/**
 * @api
 */
final class NotWritableException extends InvalidArgumentException
{
    /**
     * @pure
     */
    public static function for(string $file): NotWritableException
    {
        return new self(sprintf('File "%s" is not writable.', $file));
    }
}
