<?php

declare(strict_types=1);

namespace Psl\Filesystem\Exception;

use function sprintf;

/**
 * @api
 */
final class NotDirectoryException extends InvalidArgumentException
{
    /**
     * @pure
     */
    public static function for(string $path): NotDirectoryException
    {
        return new self(sprintf('Path "%s" does not point to a directory.', $path));
    }
}
