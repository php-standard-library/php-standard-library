<?php

declare(strict_types=1);

namespace Psl\IRI\Tests\Unit;

use Override;
use PHPUnit\Framework\TestCase;
use Psl\IRI;
use Psl\IRI\Exception\InvalidIRIException;

use function mb_internal_encoding;

/**
 * `mb_internal_encoding()` belongs to the application, and must not change the result.
 */
final class InternalEncodingTest extends TestCase
{
    private string $internalEncoding;

    #[Override]
    protected function setUp(): void
    {
        $this->internalEncoding = mb_internal_encoding();

        mb_internal_encoding('ISO-8859-1');
    }

    #[Override]
    protected function tearDown(): void
    {
        mb_internal_encoding($this->internalEncoding);
    }

    public function testParseLowercasesAUnicodeHost(): void
    {
        static::assertSame('https://bücher.example/', IRI\parse('https://BÜCHER.example/')->toString());
    }

    public function testParseChecksUnicodeCharacters(): void
    {
        static::assertSame('http://example.com/パス', IRI\parse('http://example.com/パス')->toString());

        $this->expectException(InvalidIRIException::class);

        IRI\parse("http://example.com/\u{E000}");
    }

    public function testParseNamesTheRejectedCharacter(): void
    {
        $this->expectException(InvalidIRIException::class);
        $this->expectExceptionMessage('U+0085');

        IRI\parse("http://example.com/\u{85}");
    }

    public function testToURI(): void
    {
        static::assertSame('https://xn--bcher-kva.example/', IRI\parse('https://BÜCHER.example/')->toURI()->toString());

        mb_internal_encoding('UTF-16');

        static::assertSame('https://xn--bcher-kva.example/', IRI\parse('https://BÜCHER.example/')->toURI()->toString());
    }
}
