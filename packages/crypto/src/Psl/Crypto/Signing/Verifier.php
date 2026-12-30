<?php

declare(strict_types=1);

namespace Psl\Crypto\Signing;

use Psl\Crypto\Internal;
use SensitiveParameter;

use function sodium_crypto_sign_verify_detached;

/**
 * Verifies Ed25519 detached signatures using a public key.
 *
 * @api
 */
final readonly class Verifier implements VerifierInterface
{
    /**
     * @psalm-mutation-free
     */
    public function __construct(
        #[SensitiveParameter]
        private PublicKey $publicKey,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @psalm-mutation-free
     */
    public function verify(Signature $signature, #[SensitiveParameter] string $message): bool
    {
        return Internal\call_sodium(fn() => sodium_crypto_sign_verify_detached(
            $signature->bytes,
            $message,
            $this->publicKey->bytes,
        ));
    }
}
