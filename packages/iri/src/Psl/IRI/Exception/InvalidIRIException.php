<?php

declare(strict_types=1);

namespace Psl\IRI\Exception;

use function dechex;
use function str_pad;

use const STR_PAD_LEFT;

/**
 * Exception thrown when an IRI string is invalid per RFC 3987.
 *
 * @link https://datatracker.ietf.org/doc/html/rfc3987
 *
 * @api
 */
final class InvalidIRIException extends InvalidArgumentException
{
    /**
     * @psalm-mutation-free
     */
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    /**
     * Create an exception for an invalid Unicode code point in an IRI.
     *
     * @link https://datatracker.ietf.org/doc/html/rfc3987#section-2.2
     *
     * @pure
     */
    public static function forInvalidUnicodeCharacter(int $codepoint): self
    {
        /** @var non-negative-int $codepoint */
        return new self(
            'Invalid Unicode character U+' . str_pad(dechex($codepoint), 4, '0', STR_PAD_LEFT) . ' in IRI.',
        );
    }

    /**
     * Create an exception for an IRI that is not valid UTF-8.
     *
     * @pure
     */
    public static function forInvalidEncoding(): self
    {
        return new self('The IRI is not valid UTF-8.');
    }

    /**
     * Create an exception for private-use characters outside the query component.
     *
     * @link https://datatracker.ietf.org/doc/html/rfc3987#section-2.2
     *
     * @pure
     */
    public static function forPrivateUseOutsideQuery(): self
    {
        return new self('Unicode private use characters are only allowed in the query component of an IRI.');
    }

    /**
     * Create an exception for an invalid IDNA label.
     *
     * @link https://datatracker.ietf.org/doc/html/rfc5891
     *
     * @pure
     */
    public static function forInvalidIDNALabel(string $label): self
    {
        return new self('Invalid IDNA label "' . $label . '".');
    }

    /**
     * Create an exception for a port that is not an integer between 0 and 65535.
     *
     * @link https://datatracker.ietf.org/doc/html/rfc3986#section-3.2.3
     *
     * @pure
     */
    public static function forInvalidPort(string $port): self
    {
        return new self('Invalid IRI port "' . $port . '": must be an integer between 0 and 65535.');
    }
}
