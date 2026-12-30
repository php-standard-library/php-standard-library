<?php

declare(strict_types=1);

namespace Psl\Punycode\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psl\Punycode;
use Psl\Punycode\Exception\EncodingException;

use function str_repeat;

final class PunycodeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function encodeProvider(): iterable
    {
        yield 'German münchen' => ['münchen', 'mnchen-3ya'];
        yield 'Japanese 例え' => ['例え', 'r8jz45g'];
        yield 'German bücher' => ['bücher', 'bcher-kva'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function decodeProvider(): iterable
    {
        yield 'German münchen' => ['mnchen-3ya', 'münchen'];
        yield 'Japanese 例え' => ['r8jz45g', '例え'];
        yield 'German bücher' => ['bcher-kva', 'bücher'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUtf8Provider(): iterable
    {
        yield 'byte that UTF-8 never uses' => ["b\xFFcher"];
        yield 'cut off sequence' => ["b\xC3"];
        yield 'surrogate' => ["\xED\xA0\x80"];
        yield 'overlong form' => ["\xC0\xAF"];
    }

    #[DataProvider('encodeProvider')]
    public function testEncode(string $input, string $expected): void
    {
        static::assertSame($expected, Punycode\encode($input));
    }

    #[DataProvider('decodeProvider')]
    public function testDecode(string $input, string $expected): void
    {
        static::assertSame($expected, Punycode\decode($input));
    }

    public function testDecodeRoundTrip(): void
    {
        $inputs = ['münchen', '例え', 'bücher'];

        foreach ($inputs as $input) {
            $encoded = Punycode\encode($input);
            $decoded = Punycode\decode($encoded);

            static::assertSame($input, $decoded);
        }
    }

    public function testDecodeBadInput(): void
    {
        $this->expectException(EncodingException::class);

        Punycode\decode('!!!invalid!!!');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rfc3492VectorsEncodeProvider(): iterable
    {
        yield 'Arabic (Egyptian)' => ['ليهمابتكلموشعربي؟', 'egbpdaj6bu4bxfgehfvwxn'];
        yield 'Chinese (simplified)' => ['他们为什么不说中文', 'ihqwcrb4cv8a8dqg056pqjye'];
        yield 'Chinese (traditional)' => ['他們爲什麽不說中文', 'ihqwctvzc91f659drss3x8bo0yb'];
        yield 'Hindi (Devanagari)' => ['यहलोगहिन्दीक्योंनहींबोलसकतेहैं', 'i1baa7eci9glrd9b2ae1bj0hfcgg6iyaf8o0a1dig0cd'];
        yield 'Japanese (kanji+hiragana)' => [
            'なぜみんな日本語を話してくれないのか',
            'n8jok5ay5dzabd5bym9f0cm5685rrjetr6pdxa',
        ];
        yield 'Russian (Cyrillic)' => ['почемужеонинеговорятпорусски', 'b1abfaaepdrnnbgefbadotcwatmq2g4l'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rfc3492VectorsDecodeProvider(): iterable
    {
        yield 'Arabic (Egyptian)' => ['egbpdaj6bu4bxfgehfvwxn', 'ليهمابتكلموشعربي؟'];
        yield 'Chinese (simplified)' => ['ihqwcrb4cv8a8dqg056pqjye', '他们为什么不说中文'];
        yield 'Chinese (traditional)' => ['ihqwctvzc91f659drss3x8bo0yb', '他們爲什麽不說中文'];
        yield 'Russian (Cyrillic)' => ['b1abfaaepdrnnbgefbadotcwatmq2g4l', 'почемужеонинеговорятпорусски'];
    }

    #[DataProvider('rfc3492VectorsEncodeProvider')]
    public function testRFC3492VectorEncode(string $input, string $expected): void
    {
        static::assertSame($expected, Punycode\encode($input));
    }

    #[DataProvider('rfc3492VectorsDecodeProvider')]
    public function testRFC3492VectorDecode(string $input, string $expected): void
    {
        static::assertSame($expected, Punycode\decode($input));
    }

    public function testPureASCIIInputUnchanged(): void
    {
        static::assertSame('example', Punycode\encode('example'));
    }

    public function testPureASCIIEncodeDecodeWithDelimiter(): void
    {
        $encoded = Punycode\encode('abc');
        static::assertSame('abc', $encoded);

        $input = 'abcü';
        $encoded = Punycode\encode($input);
        $decoded = Punycode\decode($encoded);
        static::assertSame($input, $decoded);
    }

    public function testSingleASCIICharacter(): void
    {
        static::assertSame('a', Punycode\encode('a'));
    }

    public function testSingleUnicodeCharacter(): void
    {
        $encoded = Punycode\encode('ü');
        $decoded = Punycode\decode($encoded);

        static::assertSame('ü', $decoded);
    }

    public function testVeryLongUnicodeString(): void
    {
        $input = str_repeat('日本', 50);
        $encoded = Punycode\encode($input);
        $decoded = Punycode\decode($encoded);

        static::assertSame($input, $decoded);
    }

    public function testEmptyStringEncode(): void
    {
        static::assertSame('', Punycode\encode(''));
    }

    public function testEmptyStringDecode(): void
    {
        static::assertSame('', Punycode\decode(''));
    }

    public function testMixedASCIIAndUnicode(): void
    {
        $input = 'hello世界';
        $encoded = Punycode\encode($input);
        $decoded = Punycode\decode($encoded);

        static::assertSame($input, $decoded);
    }

    #[DataProvider('invalidUtf8Provider')]
    public function testEncodeRejectsInvalidUtf8(string $input): void
    {
        $this->expectException(EncodingException::class);
        $this->expectExceptionMessage('Invalid Punycode input: not valid UTF-8.');

        Punycode\encode($input);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedPunycodeProvider(): iterable
    {
        yield 'surrogate, first' => ['ib9b', 'surrogate code point'];
        yield 'surrogate, last' => ['zy0c', 'surrogate code point'];
        yield 'above U+10FFFF' => ['en32g', 'code point above U+10FFFF'];
        yield 'above U+10FFFF after ASCII' => ['ab-9999999a', 'code point above U+10FFFF'];
        yield 'integer overflow' => ['9999999999999999999999999a', 'integer overflow'];
        yield 'byte above 127 before the hyphen' => ["\xFF-kva", 'non-ASCII character before the last hyphen'];
        yield 'UTF-8 before the hyphen' => ['ü-kva', 'non-ASCII character before the last hyphen'];
    }

    #[DataProvider('malformedPunycodeProvider')]
    public function testDecodeRejectsMalformedInput(string $input, string $message): void
    {
        $this->expectException(EncodingException::class);
        $this->expectExceptionMessage($message);

        Punycode\decode($input);
    }

    public function testDecodeKeepsCodePointsNextToTheRejectedOnes(): void
    {
        static::assertSame("\u{D7FF}", Punycode\decode('hb9b'));
        static::assertSame("\u{E000}", Punycode\decode('0y0c'));
        static::assertSame("\u{10FFFF}", Punycode\decode('dn32g'));
    }

    /**
     * The time must not grow with the square of the length.
     */
    public function testEncodeALongString(): void
    {
        $input = str_repeat('é', 100_000);

        static::assertSame($input, Punycode\decode(Punycode\encode($input)));
    }
}
