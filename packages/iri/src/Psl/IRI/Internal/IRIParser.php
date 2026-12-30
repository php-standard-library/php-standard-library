<?php

declare(strict_types=1);

namespace Psl\IRI\Internal;

use Normalizer as IntlNormalizer;
use Psl\IP;
use Psl\IP\Address;
use Psl\IRI\Exception\InvalidIRIException;
use Psl\IRI\IRI;
use Psl\URI\Authority\Authority;
use Psl\URI\Authority\HostInterface;
use Psl\URI\Authority\IPHost;
use Psl\URI\Authority\RegisteredNameHost;
use Psl\URI\Internal\Normalizer;
use Psl\URI\PathKind;

use function mb_ord;
use function mb_strlen;
use function mb_strtolower;
use function mb_substr;
use function preg_match;
use function str_starts_with;
use function strpos;
use function strrpos;
use function substr;

/**
 * RFC 3987 IRI parser.
 *
 * Accepts Unicode input. Validates IRI-specific character ranges (ucschar, iprivate).
 *
 * @link https://datatracker.ietf.org/doc/html/rfc3987
 *
 * @internal
 *
 * @mago-expect lint:cyclomatic-complexity
 */
final class IRIParser
{
    /**
     * Parse an IRI string per RFC 3987.
     *
     * @link https://datatracker.ietf.org/doc/html/rfc3987#section-2.2
     *
     * @throws InvalidIRIException If the input is not a valid IRI.
     *
     * @pure
     */
    public static function parse(string $input): IRI
    {
        $matches = [];
        if (preg_match('/[\x00-\x20\x7F-\x{9F}]/u', $input, $matches)) {
            throw InvalidIRIException::forInvalidUnicodeCharacter(mb_ord($matches[0], 'UTF-8'));
        }

        $normalized = IntlNormalizer::normalize($input, IntlNormalizer::FORM_C);
        if ($normalized !== false) {
            $input = $normalized;
        }

        $result = preg_match('/^(([^:\/?#]+):)?(\/\/([^\/?#]*))?([^?#]*)(\?([^#]*))?(#(.*))?$/suD', $input, $matches);
        if (!$result) {
            return new IRI(null, null, '', PathKind::None, null, null);
        }

        $scheme = ($matches[2] ?? '') !== '' ? $matches[2] : null;
        $hasAuthority = ($matches[3] ?? '') !== '';
        $authorityString = $matches[4] ?? '';
        $path = $matches[5] ?? '';
        $hasQuery = isset($matches[6]) && $matches[6] !== '';
        $query = $hasQuery ? $matches[7] ?? '' : null;
        $hasFragment = isset($matches[8]) && $matches[8] !== '';
        $fragment = $hasFragment ? $matches[9] ?? '' : null;

        if ($scheme !== null) {
            if (!preg_match('/^[a-zA-Z][a-zA-Z0-9+\-.]*$/D', $scheme)) {
                throw InvalidIRIException::forInvalidIDNALabel($scheme);
            }

            /** @var non-empty-lowercase-string $scheme */
            $scheme = Normalizer::normalizeScheme($scheme);
        }

        self::validateIRICharacters($path, false);
        if ($query !== null) {
            self::validateIRICharacters($query, true);
        }

        if ($fragment !== null) {
            self::validateIRICharacters($fragment, false);
        }

        $authority = $hasAuthority ? self::parseAuthority($authorityString) : null;

        if ($authority !== null || $scheme !== null) {
            $path = Normalizer::removeDotSegments($path);
        }

        $pathKind = PathKind::None;
        if ($path !== '') {
            $pathKind = $path[0] === '/' ? PathKind::Absolute : PathKind::Rootless;
        }

        return new IRI($scheme, $authority, $path, $pathKind, $query, $fragment);
    }

    /**
     * Validate that all non-ASCII characters in a component are valid per RFC 3987.
     *
     * @link https://datatracker.ietf.org/doc/html/rfc3987#section-2.2
     *
     * @throws InvalidIRIException If characters are invalid.
     *
     * @pure
     */
    private static function validateIRICharacters(string $component, bool $allowPrivateUse): void
    {
        $length = mb_strlen($component, 'UTF-8');

        for ($i = 0; $i < $length; $i++) {
            $char = mb_substr($component, $i, 1, 'UTF-8');
            $cp = mb_ord($char, 'UTF-8');

            if ($cp < 0x80) {
                continue;
            }

            if (
                $cp >= 0xE000 && $cp <= 0xF8FF
                || $cp >= 0xF_0000 && $cp <= 0xF_FFFD
                || $cp >= 0x10_0000 && $cp <= 0x10_FFFD
            ) {
                if (!$allowPrivateUse) {
                    throw InvalidIRIException::forPrivateUseOutsideQuery();
                }

                continue;
            }

            if (self::isUcsChar($cp)) {
                continue;
            }

            throw InvalidIRIException::forInvalidUnicodeCharacter($cp);
        }
    }

    /**
     * Check if a code point is a valid ucschar per RFC 3987.
     *
     * @link https://datatracker.ietf.org/doc/html/rfc3987#section-2.2
     *
     * @pure
     */
    private static function isUcsChar(int $cp): bool
    {
        return (
            $cp >= 0x00A0
            && $cp <= 0xD7FF
            || $cp >= 0xF900
            && $cp <= 0xFDCF
            || $cp >= 0xFDF0
            && $cp <= 0xFFEF
            || $cp >= 0x1_0000
            && $cp <= 0x1_FFFD
            || $cp >= 0x2_0000
            && $cp <= 0x2_FFFD
            || $cp >= 0x3_0000
            && $cp <= 0x3_FFFD
            || $cp >= 0x4_0000
            && $cp <= 0x4_FFFD
            || $cp >= 0x5_0000
            && $cp <= 0x5_FFFD
            || $cp >= 0x6_0000
            && $cp <= 0x6_FFFD
            || $cp >= 0x7_0000
            && $cp <= 0x7_FFFD
            || $cp >= 0x8_0000
            && $cp <= 0x8_FFFD
            || $cp >= 0x9_0000
            && $cp <= 0x9_FFFD
            || $cp >= 0xA_0000
            && $cp <= 0xA_FFFD
            || $cp >= 0xB_0000
            && $cp <= 0xB_FFFD
            || $cp >= 0xC_0000
            && $cp <= 0xC_FFFD
            || $cp >= 0xD_0000
            && $cp <= 0xD_FFFD
            || $cp >= 0xE_1000
            && $cp <= 0xE_FFFD
        );
    }

    /**
     * Parse an authority string into its components.
     *
     * @link https://datatracker.ietf.org/doc/html/rfc3987#section-2.2
     *
     * @throws InvalidIRIException If the authority is malformed.
     *
     * @pure
     */
    private static function parseAuthority(string $authority): Authority
    {
        $userInfo = null;
        $remaining = $authority;

        $atPos = strrpos($remaining, '@');
        if ($atPos !== false) {
            $userInfo = substr($remaining, 0, $atPos);
            $remaining = substr($remaining, $atPos + 1);
        }

        [$host, $port] = self::parseHost($remaining);

        /** @var int<0, 65535>|null $port */
        return new Authority($userInfo, $host, $port);
    }

    /**
     * Parse a host:port string into a host and optional port number.
     *
     * @link https://datatracker.ietf.org/doc/html/rfc3987#section-2.2
     *
     * @return array{HostInterface, null|int}
     *
     * @throws InvalidIRIException If the port is invalid.
     *
     * @pure
     */
    private static function parseHost(string $hostPort): array
    {
        if (str_starts_with($hostPort, '[')) {
            $closeBracket = strpos($hostPort, ']');
            if ($closeBracket === false) {
                return [new RegisteredNameHost($hostPort), null];
            }

            /** @var non-negative-int $bracketLen */
            $bracketLen = $closeBracket - 1;
            $insideBrackets = substr($hostPort, 1, $bracketLen);
            $afterBrackets = substr($hostPort, $closeBracket + 1);

            $port = null;
            if (str_starts_with($afterBrackets, ':')) {
                $port = self::parsePort(substr($afterBrackets, 1));
            }

            $zone = null;
            $addressString = $insideBrackets;
            $zonePos = strpos($insideBrackets, '%25');
            if ($zonePos !== false) {
                $addressString = substr($insideBrackets, 0, $zonePos);
                $zone = substr($insideBrackets, $zonePos + 3);
            }

            try {
                /** @var non-empty-string $addressString */
                $address = Address::parse($addressString);
                return [new IPHost($address, $zone), $port];
            } catch (IP\Exception\InvalidArgumentException) {
                return [new RegisteredNameHost('[' . $insideBrackets . ']'), $port];
            }
        }

        $port = null;
        $hostString = $hostPort;
        $firstColon = strpos($hostPort, ':');
        if ($firstColon !== false) {
            $hostString = substr($hostPort, 0, $firstColon);
            $port = self::parsePort(substr($hostPort, $firstColon + 1));
        }

        if (preg_match('/^(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})$/D', $hostString)) {
            try {
                /** @var non-empty-string $hostString */
                $address = Address::parse($hostString);
                return [new IPHost($address), $port];
            } catch (IP\Exception\InvalidArgumentException) {
                // @mago-expect lint:no-empty-catch-clause - not a valid IP (e.g. 999.999.999.999), fall through to registered name
            }
        }

        $hostString = mb_strtolower($hostString, 'UTF-8');

        /** @var non-empty-string $hostString */
        return [new RegisteredNameHost($hostString), $port];
    }

    /**
     * Parse a port, which may be empty.
     *
     * @return null|int<0, 65535>
     *
     * @throws InvalidIRIException If the port is not an integer between 0 and 65535.
     *
     * @link https://datatracker.ietf.org/doc/html/rfc3986#section-3.2.3
     *
     * @pure
     */
    private static function parsePort(string $port): null|int
    {
        if ($port === '') {
            return null;
        }

        $value = (int) $port;
        if (!preg_match('/^[0-9]+$/D', $port) || $value > 65_535) {
            throw InvalidIRIException::forInvalidPort($port);
        }

        /** @var int<0, 65535> */
        return $value;
    }
}
