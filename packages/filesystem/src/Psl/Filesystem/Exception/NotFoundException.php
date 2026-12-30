<?php

declare(strict_types=1);

namespace Psl\Filesystem\Exception;

use function sprintf;

/**
 * @api
 */
final class NotFoundException extends InvalidArgumentException
{
    /**
     * @pure
     */
    public static function forNode(string $node): NotFoundException
    {
        return new self(sprintf('Node "%s" is not found.', $node));
    }

    /**
     * @pure
     */
    public static function forFile(string $file): NotFoundException
    {
        return new self(sprintf('File "%s" is not found.', $file));
    }

    /**
     * @pure
     */
    public static function forDirectory(string $directory): NotFoundException
    {
        return new self(sprintf('Directory "%s" is not found.', $directory));
    }

    /**
     * @pure
     */
    public static function forSymbolicLink(string $symbolicLink): NotFoundException
    {
        return new self(sprintf('Symbolic link "%s" is not found.', $symbolicLink));
    }
}
