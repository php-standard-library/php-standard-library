<?php

declare(strict_types=1);

namespace Psl\Async\Exception;

use Psl\Async\CancellationTokenInterface;
use Throwable;

/**
 * @mago-expect lint:sensitive-parameter
 *
 * @api
 */
final class CancelledException extends RuntimeException
{
    /**
     * @psalm-mutation-free
     */
    public function __construct(
        private readonly CancellationTokenInterface $token,
        null|Throwable $previous = null,
    ) {
        parent::__construct('Operation was cancelled.', 0, $previous);
    }

    /**
     * Returns the cancellation token that triggered this exception.
     *
     * @psalm-mutation-free
     */
    public function getToken(): CancellationTokenInterface
    {
        return $this->token;
    }
}
