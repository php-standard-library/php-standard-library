<?php

declare(strict_types=1);

namespace Psl\IO;

use Psl\IO;

/**
 * @api
 */
interface StreamHandleInterface extends IO\HandleInterface
{
    /**
     * Return the underlying stream resource or object.
     *
     * If the stream has been closed, this method will return null.
     *
     * @return resource|object|null
     *
     * @psalm-mutation-free
     */
    public function getStream(): mixed;
}
