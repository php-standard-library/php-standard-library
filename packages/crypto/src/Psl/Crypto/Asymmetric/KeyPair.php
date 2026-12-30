<?php

declare(strict_types=1);

namespace Psl\Crypto\Asymmetric;

use SensitiveParameter;

/**
 * @api
 */
final readonly class KeyPair
{
    /**
     * @psalm-mutation-free
     */
    public function __construct(
        #[SensitiveParameter]
        public PublicKey $publicKey,
        #[SensitiveParameter]
        public SecretKey $secretKey,
    ) {}
}
