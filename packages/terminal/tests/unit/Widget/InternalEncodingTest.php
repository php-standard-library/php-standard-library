<?php

declare(strict_types=1);

namespace Psl\Terminal\Tests\Unit\Widget;

use Override;
use PHPUnit\Framework\TestCase;
use Psl\Terminal\Buffer;
use Psl\Terminal\Rect;
use Psl\Terminal\Widget\TextInput;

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

    public function testCursorCountsCharacters(): void
    {
        $buffer = new Buffer(10, 1);

        TextInput::new()
            ->value('éàü')
            ->cursor(1)
            ->render(new Rect(0, 0, 10, 1), $buffer);

        static::assertSame('é', $buffer->get(0, 0)?->grapheme);
        static::assertSame('à', $buffer->get(1, 0)?->grapheme);
        static::assertSame('ü', $buffer->get(2, 0)?->grapheme);
    }

    public function testCursorAfterTheLastCharacter(): void
    {
        $buffer = new Buffer(10, 1);

        TextInput::new()
            ->value('éàü')
            ->cursor(3)
            ->render(new Rect(0, 0, 10, 1), $buffer);

        static::assertSame("\u{2588}", $buffer->get(3, 0)?->grapheme);
    }

    public function testScroll(): void
    {
        $buffer = new Buffer(3, 1);

        TextInput::new()
            ->value('éàüö')
            ->cursor(4)
            ->render(new Rect(0, 0, 3, 1), $buffer);

        static::assertSame('ü', $buffer->get(0, 0)?->grapheme);
        static::assertSame('ö', $buffer->get(1, 0)?->grapheme);
        static::assertSame("\u{2588}", $buffer->get(2, 0)?->grapheme);
    }

    public function testPlaceholder(): void
    {
        $buffer = new Buffer(10, 1);

        TextInput::new()->placeholder('écrire')->render(new Rect(0, 0, 10, 1), $buffer);

        static::assertSame('é', $buffer->get(0, 0)?->grapheme);
    }
}
