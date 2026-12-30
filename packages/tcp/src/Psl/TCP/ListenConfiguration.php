<?php

declare(strict_types=1);

namespace Psl\TCP;

use Override;
use Psl\Default\DefaultInterface;

/**
 * Configuration for TCP listen operations.
 *
 * @api
 */
final readonly class ListenConfiguration implements DefaultInterface
{
    /**
     * @param bool $noDelay Disable Nagle's algorithm for lower latency.
     * @param bool $reuseAddress Allow reuse of local addresses.
     * @param bool $reusePort Allow multiple sockets to bind to the same port.
     * @param int<1, max> $backlog Maximum length of the queue of pending connections.
     * @param int<1, max> $idleConnections Maximum number of idle connections to buffer.
     * @param null|non-empty-string $bindTo
     *
     * @psalm-mutation-free
     */
    public function __construct(
        public bool $noDelay = false,
        public bool $reuseAddress = false,
        public bool $reusePort = false,
        public int $backlog = 512,
        public int $idleConnections = 256,
        public null|string $bindTo = null,
    ) {}

    /**
     * @pure
     */
    #[Override]
    public static function default(): static
    {
        return new self();
    }

    /**
     * @psalm-mutation-free
     */
    public function withNoDelay(bool $noDelay): self
    {
        return new self(
            $noDelay,
            $this->reuseAddress,
            $this->reusePort,
            $this->backlog,
            $this->idleConnections,
            $this->bindTo,
        );
    }

    /**
     * @psalm-mutation-free
     */
    public function withReuseAddress(bool $reuseAddress): self
    {
        return new self(
            $this->noDelay,
            $reuseAddress,
            $this->reusePort,
            $this->backlog,
            $this->idleConnections,
            $this->bindTo,
        );
    }

    /**
     * @psalm-mutation-free
     */
    public function withReusePort(bool $reusePort): self
    {
        return new self(
            $this->noDelay,
            $this->reuseAddress,
            $reusePort,
            $this->backlog,
            $this->idleConnections,
            $this->bindTo,
        );
    }

    /**
     * @param int<1, max> $backlog
     *
     * @psalm-mutation-free
     */
    public function withBacklog(int $backlog): self
    {
        return new self(
            $this->noDelay,
            $this->reuseAddress,
            $this->reusePort,
            $backlog,
            $this->idleConnections,
            $this->bindTo,
        );
    }

    /**
     * @param int<1, max> $idleConnections
     *
     * @psalm-mutation-free
     */
    public function withIdleConnections(int $idleConnections): self
    {
        return new self(
            $this->noDelay,
            $this->reuseAddress,
            $this->reusePort,
            $this->backlog,
            $idleConnections,
            $this->bindTo,
        );
    }

    /**
     * @param null|non-empty-string $bindTo Local address to bind to before listening.
     *
     * @psalm-mutation-free
     */
    public function withBindTo(null|string $bindTo): self
    {
        return new self(
            $this->noDelay,
            $this->reuseAddress,
            $this->reusePort,
            $this->backlog,
            $this->idleConnections,
            $bindTo,
        );
    }
}
