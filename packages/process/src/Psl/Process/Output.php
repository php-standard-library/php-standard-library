<?php

declare(strict_types=1);

namespace Psl\Process;

/**
 * @api
 */
final readonly class Output
{
    /**
     * @psalm-mutation-free
     */
    public function __construct(
        public ExitStatus $status,
        public string $stdout,
        public string $stderr,
    ) {}
}
