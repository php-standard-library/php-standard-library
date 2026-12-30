<?php

declare(strict_types=1);

namespace Psl\Crypto\Symmetric;

use Psl\Crypto\Exception;
use SensitiveParameter;

use function strlen;

/**
 * @api
 */
final readonly class Key
{
    /**
     * @throws Exception\InvalidArgumentException If the key is not exactly {@see KEY_BYTES} bytes.
     *
     * @psalm-mutation-free
     */
    public function __construct(
        #[SensitiveParameter]
        public string $bytes,
    ) {
        if (strlen($bytes) !== namespace\KEY_BYTES) {
            throw new Exception\InvalidArgumentException(
                'Encryption key must be exactly ' . namespace\KEY_BYTES . ' bytes.',
            );
        }
    }
}
