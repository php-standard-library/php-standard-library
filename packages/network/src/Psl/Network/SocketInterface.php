<?php

declare(strict_types=1);

namespace Psl\Network;

use Psl\IO;

/**
 * Base interface for all network sockets.
 *
 * Provides access to the local address and close functionality.
 *
 * @api
 */
interface SocketInterface extends IO\CloseHandleInterface
{
    /**
     * Returns the address of the local side of the socket.
     *
     * @psalm-mutation-free
     */
    public function getLocalAddress(): Address;
}
