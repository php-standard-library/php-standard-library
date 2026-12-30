<?php

declare(strict_types=1);

namespace Psl\Crypto\KeyExchange;

use Psl\Crypto\Exception;
use SensitiveParameter;

use function strlen;

/**
 * @api
 */
final readonly class SecretKey
{
    /**
     * @param non-empty-string $bytes
     *
     * @throws Exception\InvalidArgumentException If the key is not exactly {@see SECRET_KEY_BYTES} bytes.
     *
     * @psalm-mutation-free
     */
    public function __construct(
        #[SensitiveParameter]
        public string $bytes,
    ) {
        if (strlen($bytes) !== namespace\SECRET_KEY_BYTES) {
            throw new Exception\InvalidArgumentException(
                'Key exchange secret key must be exactly ' . namespace\SECRET_KEY_BYTES . ' bytes.',
            );
        }
    }
}
