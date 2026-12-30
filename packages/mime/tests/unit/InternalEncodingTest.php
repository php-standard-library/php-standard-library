<?php

declare(strict_types=1);

namespace Psl\MIME\Tests\Unit;

use Override;
use PHPUnit\Framework\TestCase;
use Psl\IO;
use Psl\MIME\ContentDisposition;
use Psl\MIME\Headers;
use Psl\MIME\MediaRange;
use Psl\MIME\MediaType;
use Psl\MIME\MultiPart\Form;
use Psl\MIME\MultiPart\Parser;
use Psl\MIME\Part\Part;

use function iterator_to_array;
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

        mb_internal_encoding('UTF-16');
    }

    #[Override]
    protected function tearDown(): void
    {
        mb_internal_encoding($this->internalEncoding);
    }

    public function testParseMediaType(): void
    {
        static::assertSame('image/png', MediaType::parse('Image/PNG')->toString());
    }

    public function testParseMediaRange(): void
    {
        static::assertSame('image/*', MediaRange::parse('Image/*')->toString());
    }

    public function testMediaTypeFromExtension(): void
    {
        static::assertSame('application/json', MediaType::fromExtension('JSON')?->toString());
    }

    public function testParseExtendedParameter(): void
    {
        static::assertSame('é.txt', ContentDisposition::parse("attachment; filename*=UTF-8''%C3%A9.txt")->filename());
        static::assertSame('é.txt', ContentDisposition::parse("attachment; filename*=ISO-8859-1''%E9.txt")->filename());
    }

    public function testParserDecodesTheTransferEncoding(): void
    {
        $body = "--boundary\r\nContent-Transfer-Encoding: BASE64\r\n\r\nSGVsbG8=\r\n--boundary--\r\n";

        $parser = new Parser('boundary', decodeTransferEncoding: true);
        $parts = iterator_to_array($parser->parse(new IO\MemoryHandle($body)), false);

        static::assertSame('Hello', $parts[0]->body()->readAll());
    }

    public function testFormDecodesTheTransferEncoding(): void
    {
        $form = new Form('boundary');
        $form->addPart('file', new Part(Headers::fromPairs([
            ['Content-Disposition',       'attachment'],
            ['Content-Transfer-Encoding', 'BASE64'],
        ]), new IO\MemoryHandle('SGVsbG8=')));

        $body = $form->body()->readAll();

        static::assertStringContainsString("\r\n\r\nHello\r\n", $body);
        static::assertStringNotContainsString('Content-Transfer-Encoding', $body);
        static::assertStringNotContainsString('attachment', $body);
    }
}
