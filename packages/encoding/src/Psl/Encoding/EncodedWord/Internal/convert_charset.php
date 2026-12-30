<?php

declare(strict_types=1);

namespace Psl\Encoding\EncodedWord\Internal;

use Psl\Encoding\Exception;
use ValueError;

use function in_array;
use function mb_convert_encoding;
use function preg_match;
use function str_starts_with;
use function strpos;
use function strtoupper;
use function substr;
use function trim;

/**
 * Convert decoded text from the given charset to UTF-8.
 *
 * @throws Exception\ParsingException If the charset is not supported.
 *
 * @pure
 *
 * @internal
 */
function convert_charset(string $charset, string $text): string
{
    // RFC 2231 §5 allows a language tag after the charset: "=?charset*language?encoding?text?=".
    $languageSeparator = strpos($charset, '*');
    if (false !== $languageSeparator) {
        $charset = substr($charset, 0, $languageSeparator);
    }

    $charset = strtoupper($charset);

    if ($charset === 'UTF-8' || $charset === 'US-ASCII' || $charset === 'ASCII') {
        return $text;
    }

    // mbstring ignores these characters around a name.
    $charset = trim($charset, " \t\"");

    // mbstring reads a comma as a list of charsets to choose from, guesses a charset from `mb_language()`
    // for `AUTO`, `AUT`, `AU` and `A`, and decodes the text a second time for the other names.
    if (
        preg_match('/^[A-Z0-9_.:#()+-]+$/D', $charset) !== 1
        || str_starts_with('AUTO', $charset)
        || in_array(
            $charset,
            ['BASE64', 'HTML', 'HTML-ENTITIES', 'QPRINT', 'QUOTED-PRINTABLE', 'UUENCODE', 'X-UUENCODE'],
            true,
        )
    ) {
        throw Exception\ParsingException::forUnsupportedCharset($charset);
    }

    try {
        $converted = mb_convert_encoding($text, 'UTF-8', $charset);
    } catch (ValueError) { // @mago-expect analysis:avoid-catching-error
        throw Exception\ParsingException::forUnsupportedCharset($charset);
    }

    return $converted !== false ? $converted : $text;
}
