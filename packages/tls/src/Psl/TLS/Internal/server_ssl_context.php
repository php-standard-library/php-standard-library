<?php

declare(strict_types=1);

namespace Psl\TLS\Internal;

use Psl\TLS;
use Psl\TLS\Exception\HandshakeFailedException;

use function implode;

/**
 * Build an SSL context options array from {@see TLS\ServerConfiguration}.
 *
 * The returned array also resets `peer_certificate` and `peer_certificate_chain`. PHP only
 * writes these when the client presents a certificate; on a stream context shared between
 * accepted connections, a stale capture from a previous handshake would otherwise be read
 * back for a client that presented none.
 *
 * Disabled session tickets set `no_ticket`, the option PHP reads (`ext/openssl/xp_ssl.c`,
 * `SSL_OP_NO_TICKET`), which stops TLS 1.2 tickets, and `num_tickets` to 0, which stops TLS
 * 1.3 tickets on PHP 8.6 and later.
 *
 * PHP servers ask for a client certificate, and OpenSSL 4.1 and later issue no ticket from
 * such a server unless it has a session ID context, since resuming the session would fail.
 * `session_id_context` sets one on PHP 8.6 and later; PHP 8.4 and 8.5 have no such option,
 * so their servers issue no tickets on OpenSSL 4.1 and later. A fixed value is enough: PHP
 * gives every accepted connection an SSL_CTX of its own, so no session cache or ticket key
 * is ever shared between connections, let alone between configurations.
 *
 * SNI certificates are passed as `array{local_cert, local_pk}` per host name, the only
 * shape PHP reads besides a single combined PEM path (`ext/openssl/xp_ssl.c`,
 * `php_openssl_enable_server_sni`). PHP loads their keys without a passphrase callback
 * (`php_openssl_create_sni_server_ctx`), so OpenSSL would prompt for the passphrase on the
 * process's terminal, wait there when one is attached, and fail every handshake of the
 * stream otherwise. A passphrase-protected SNI key is therefore refused before the
 * handshake starts.
 *
 * @throws HandshakeFailedException If an SNI certificate's private key is protected by a passphrase.
 *
 * @return array<string, mixed>
 *
 * @pure
 *
 * @internal
 *
 * @codeCoverageIgnore
 */
function server_ssl_context(TLS\ServerConfiguration $serverConfiguration): array
{
    $ssl = [
        'local_cert' => $serverConfiguration->certificate->certificateFile,
        'local_pk' => $serverConfiguration->certificate->keyFile,
        'security_level' => $serverConfiguration->securityLevel,
        'capture_peer_cert' => true,
        'capture_peer_cert_chain' => true,
        'peer_certificate' => null,
        'peer_certificate_chain' => null,
        'no_ticket' => !$serverConfiguration->sessionTickets,
        'session_id_context' => 'psl',
    ];

    if (!$serverConfiguration->sessionTickets) {
        // Send no TLS 1.3 tickets either: `no_ticket` alone only makes them stateful. PHP 8.4 and 8.5 ignore this
        // option, and still send OpenSSL's default number of TLS 1.3 tickets.
        $ssl['num_tickets'] = 0;
    }

    if (null !== $serverConfiguration->certificate->passphrase) {
        $ssl['passphrase'] = $serverConfiguration->certificate->passphrase;
    }

    if (null !== $serverConfiguration->certificateAuthority) {
        $ssl['cafile'] = $serverConfiguration->certificateAuthority;
    }

    if (null !== $serverConfiguration->certificateAuthorityPath) {
        $ssl['capath'] = $serverConfiguration->certificateAuthorityPath;
    }

    if (null !== $serverConfiguration->ciphers) {
        $ssl['ciphers'] = $serverConfiguration->ciphers;
    }

    if (null !== $serverConfiguration->alpnProtocols) {
        $ssl['alpn_protocols'] = implode(',', $serverConfiguration->alpnProtocols);
    }

    if ([] !== $serverConfiguration->sniCertificates) {
        $sniCertificates = [];
        foreach ($serverConfiguration->sniCertificates as $hostname => $certificate) {
            if (null !== $certificate->passphrase) {
                throw new HandshakeFailedException(
                    "TLS handshake failed: the private key of the SNI certificate for \"{$hostname}\" is protected by a "
                    . 'passphrase, which PHP cannot apply to SNI certificates. Use LazyAcceptor, and complete the '
                    . 'handshake with a ServerConfiguration whose main certificate is that one.',
                );
            }

            $sniCertificates[$hostname] = [
                'local_cert' => $certificate->certificateFile,
                'local_pk' => $certificate->keyFile,
            ];
        }

        $ssl['SNI_server_certs'] = $sniCertificates;
    }

    return $ssl;
}
