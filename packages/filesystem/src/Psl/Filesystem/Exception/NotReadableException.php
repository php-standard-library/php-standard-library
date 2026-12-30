<?php

declare(strict_types=1);

namespace Psl\Filesystem\Exception;

use function sprintf;

/**
 * @api
 */
final class NotReadableException extends InvalidArgumentException
{
    /**
     * @pure
     */
    public static function forFile(string $file): NotReadableException
    {
        return new self(sprintf('File "%s" is not readable.', $file));
    }

    /**
     * @pure
     */
    public static function forDirectory(string $directory): NotReadableException
    {
        return new self(sprintf('Directory "%s" is not readable.', $directory));
    }
}
