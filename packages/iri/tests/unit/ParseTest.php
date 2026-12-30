<?php

declare(strict_types=1);

namespace Psl\IRI\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psl\IRI;
use Psl\IRI\Exception\InvalidIRIException;
use Psl\URI\Authority\IPHost;
use Psl\URI\Authority\RegisteredNameHost;

use function array_fill;
use function function_exists;
use function implode;
use function mb_strlen;
use function str_repeat;

final class ParseTest extends TestCase
{
    public function testUnicodeHost(): void
    {
        $iri = IRI\parse('http://例え.jp/');

        static::assertNotNull($iri->authority);
        static::assertInstanceOf(RegisteredNameHost::class, $iri->authority->host);
        static::assertSame('例え.jp', $iri->authority->host->name);
    }

    public function testUnicodePath(): void
    {
        $iri = IRI\parse('http://example.com/パス');

        static::assertSame('/パス', $iri->path);
    }

    public function testUnicodeQuery(): void
    {
        $iri = IRI\parse('http://example.com/?q=日本語');

        static::assertSame('q=日本語', $iri->query);
    }

    public function testUnicodeFragment(): void
    {
        $iri = IRI\parse('http://example.com/#フラグ');

        static::assertSame('フラグ', $iri->fragment);
    }

    public function testFullUnicodeIRI(): void
    {
        $iri = IRI\parse('http://例え.jp/パス?q=日本語#フラグ');

        static::assertSame('http', $iri->scheme);
        static::assertNotNull($iri->authority);
        static::assertInstanceOf(RegisteredNameHost::class, $iri->authority->host);
        static::assertSame('例え.jp', $iri->authority->host->name);
        static::assertSame('/パス', $iri->path);
        static::assertSame('q=日本語', $iri->query);
        static::assertSame('フラグ', $iri->fragment);
    }

    public function testASCIIPassthrough(): void
    {
        $iri = IRI\parse('http://example.com/path?q=1#f');

        static::assertSame('http', $iri->scheme);
        static::assertNotNull($iri->authority);
        static::assertInstanceOf(RegisteredNameHost::class, $iri->authority->host);
        static::assertSame('example.com', $iri->authority->host->name);
        static::assertSame('/path', $iri->path);
        static::assertSame('q=1', $iri->query);
        static::assertSame('f', $iri->fragment);
    }

    public function testPrivateUseInQuery(): void
    {
        $iri = IRI\parse("http://example.com/?q=\xEE\x80\x80");

        static::assertSame("q=\xEE\x80\x80", $iri->query);
    }

    public function testPrivateUseOutsideQueryRejected(): void
    {
        $this->expectException(InvalidIRIException::class);

        IRI\parse("http://example.com/\xEE\x80\x80");
    }

    public function testSchemeNormalization(): void
    {
        $iri = IRI\parse('HTTP://例え.jp/');

        static::assertSame('http', $iri->scheme);
    }

    public function testIPv6Host(): void
    {
        $iri = IRI\parse('http://[::1]/');

        static::assertInstanceOf(IPHost::class, $iri->authority?->host);
    }

    public function testNFCNormalization(): void
    {
        if (!function_exists('normalizer_normalize')) {
            static::markTestSkipped('intl extension required');
        }

        $decomposed = "http://example.com/\xC3\xBC";
        $composed = "http://example.com/\xC3\xBC";

        $iriDecomposed = IRI\parse($decomposed);
        $iriComposed = IRI\parse($composed);

        static::assertSame($iriComposed->path, $iriDecomposed->path);
    }

    public function testArabicHost(): void
    {
        $iri = IRI\parse('http://مثال.إختبار/');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertInstanceOf(RegisteredNameHost::class, $authority->host);
        static::assertSame('مثال.إختبار', $authority->host->name);
    }

    public function testChineseHost(): void
    {
        $iri = IRI\parse('http://中文.公司.cn/');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertInstanceOf(RegisteredNameHost::class, $authority->host);
        static::assertSame('中文.公司.cn', $authority->host->name);
    }

    public function testKoreanPath(): void
    {
        $iri = IRI\parse('http://example.com/한국어/경로');

        static::assertSame('/한국어/경로', $iri->path);
    }

    public function testCyrillicHost(): void
    {
        $iri = IRI\parse('http://пример.испытание/');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertInstanceOf(RegisteredNameHost::class, $authority->host);
        static::assertSame('пример.испытание', $authority->host->name);
    }

    public function testMixedScriptsInPathAndQuery(): void
    {
        $iri = IRI\parse('http://example.com/日本語/Ελληνικά?q=العربية#кириллица');

        static::assertSame('/日本語/Ελληνικά', $iri->path);
        static::assertSame('q=العربية', $iri->query);
        static::assertSame('кириллица', $iri->fragment);
    }

    public function testUnicodeInUserInfo(): void
    {
        $iri = IRI\parse('http://пользователь@example.com/');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertSame('пользователь', $authority->userInfo);
    }

    public function testEncodedAndUnencodedMixInPath(): void
    {
        $iri = IRI\parse('http://example.com/%E3%83%91%E3%82%B9/日本語');

        static::assertSame('/%E3%83%91%E3%82%B9/日本語', $iri->path);
    }

    public function testSupplementaryPlaneCharacterInPath(): void
    {
        $iri = IRI\parse("http://example.com/\xF0\x9D\x84\x9E");

        static::assertSame("/\xF0\x9D\x84\x9E", $iri->path);
    }

    public function testSupplementaryPlaneCharacterU10000(): void
    {
        $iri = IRI\parse("http://example.com/\u{10000}");

        static::assertSame("/\u{10000}", $iri->path);
    }

    public function testUcscharBoundaryLowerU00A0(): void
    {
        $iri = IRI\parse("http://example.com/\u{00A0}test");

        static::assertSame("/\u{00A0}test", $iri->path);
    }

    public function testUcscharBoundaryUpperU_D7FF(): void
    {
        $iri = IRI\parse("http://example.com/\u{D7FF}");

        static::assertSame("/\u{D7FF}", $iri->path);
    }

    public function testUcscharBoundaryU_F900(): void
    {
        $iri = IRI\parse("http://example.com/\u{F900}");

        static::assertStringStartsWith('/', $iri->path);
        static::assertSame(2, mb_strlen($iri->path));
    }

    public function testUcscharBoundaryU_FDCF(): void
    {
        $iri = IRI\parse("http://example.com/\u{FDCF}");

        static::assertSame("/\u{FDCF}", $iri->path);
    }

    public function testUcscharBoundaryU_FDF0(): void
    {
        $iri = IRI\parse("http://example.com/\u{FDF0}");

        static::assertSame("/\u{FDF0}", $iri->path);
    }

    public function testUcscharBoundaryU_FFEF(): void
    {
        $iri = IRI\parse("http://example.com/\u{FFEF}");

        static::assertSame("/\u{FFEF}", $iri->path);
    }

    public function testUcscharPlane1U_1FFFD(): void
    {
        $iri = IRI\parse("http://example.com/\u{1FFFD}");

        static::assertSame("/\u{1FFFD}", $iri->path);
    }

    public function testASCIIOnlyPassthrough(): void
    {
        $iri = IRI\parse('http://user:pass@example.com:8080/a/b/c?x=1&y=2#sec');

        static::assertSame('http', $iri->scheme);
        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertSame('user:pass', $authority->userInfo);
        static::assertInstanceOf(RegisteredNameHost::class, $authority->host);
        static::assertSame('example.com', $authority->host->name);
        static::assertSame(8080, $authority->port);
        static::assertSame('/a/b/c', $iri->path);
        static::assertSame('x=1&y=2', $iri->query);
        static::assertSame('sec', $iri->fragment);
    }

    public function testVeryLongUnicodePath(): void
    {
        $segment = '日本語';
        $longPath = '/' . implode('/', array_fill(0, 100, $segment));
        $iri = IRI\parse('http://example.com' . $longPath);

        static::assertSame($longPath, $iri->path);
    }

    public function testNFDToNFCNormalization(): void
    {
        $nfd = "http://example.com/u\xCC\x88ber";
        $nfc = "http://example.com/\xC3\xBCber";

        $iriNfd = IRI\parse($nfd);
        $iriNfc = IRI\parse($nfc);

        static::assertSame($iriNfc->path, $iriNfd->path);
    }

    public function testEmptyPathWithUnicodeQuery(): void
    {
        $iri = IRI\parse('http://example.com?q=日本語');

        static::assertSame('', $iri->path);
        static::assertSame('q=日本語', $iri->query);
    }

    public function testCharacterU0080Rejected(): void
    {
        $this->expectException(InvalidIRIException::class);

        IRI\parse("http://example.com/\xC2\x80");
    }

    public function testNonCharacterFFFERejectedInPath(): void
    {
        $this->expectException(InvalidIRIException::class);

        IRI\parse("http://example.com/\u{FFFE}");
    }

    public function testNonCharacterFFFFRejectedInPath(): void
    {
        $this->expectException(InvalidIRIException::class);

        IRI\parse("http://example.com/\u{FFFF}");
    }

    public function testPrivateUseInQueryAllowed(): void
    {
        $iri = IRI\parse("http://example.com/?q=\u{E000}");

        static::assertSame("q=\u{E000}", $iri->query);
    }

    public function testPrivateUseInFragmentRejected(): void
    {
        $this->expectException(InvalidIRIException::class);

        IRI\parse("http://example.com/#\u{E000}");
    }

    public function testIPv6WithUnicodePath(): void
    {
        $iri = IRI\parse('http://[::1]/パス');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertInstanceOf(IPHost::class, $authority->host);
        static::assertSame('/パス', $iri->path);
    }

    public function testSchemeWithUnicodeHostAndPort(): void
    {
        $iri = IRI\parse('https://例え.jp:443/');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertSame(443, $authority->port);
        static::assertInstanceOf(RegisteredNameHost::class, $authority->host);
        static::assertSame('例え.jp', $authority->host->name);
    }

    public function testIPv4HostReturnedAsIs(): void
    {
        $iri = IRI\parse('http://192.168.1.1/path');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertInstanceOf(IPHost::class, $authority->host);
        static::assertSame('192.168.1.1', $authority->host->address->toString());
    }

    public function testIPv6HostReturnedAsIs(): void
    {
        $iri = IRI\parse('http://[::1]/path');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertInstanceOf(IPHost::class, $authority->host);
        static::assertSame('::1', $authority->host->address->toString());
    }

    public function testIPv6WithZoneId(): void
    {
        $iri = IRI\parse('http://[fe80::1%25eth0]/path');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertInstanceOf(IPHost::class, $authority->host);
        static::assertSame('fe80::1', $authority->host->address->toString());
        static::assertSame('eth0', $authority->host->zone);
    }

    public function testInvalidBracketedHostFallsToRegisteredName(): void
    {
        $iri = IRI\parse('http://[not-an-ip]/path');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertInstanceOf(RegisteredNameHost::class, $authority->host);
        static::assertSame('[not-an-ip]', $authority->host->name);
    }

    public function testInvalidSchemeThrows(): void
    {
        $this->expectException(InvalidIRIException::class);

        IRI\parse('1bad-scheme://example.com');
    }

    public function testSchemeWithTrailingNewlineThrows(): void
    {
        $this->expectException(InvalidIRIException::class);

        IRI\parse("http\n://example.com");
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideControlCharactersAndSpaces(): iterable
    {
        yield 'line break in host' => ["http://例え\r\nX: y/", '000d'];
        yield 'line break after port' => ["http://example.com:80\n", '000a'];
        yield 'line break after port of IPv6 host' => ["http://[::1]:80\n", '000a'];
        yield 'NUL in host' => ["http://例え\0.jp/", '0000'];
        yield 'space in host' => ['http://例 え.jp/', '0020'];
        yield 'tab in user info' => ["http://us\ter@例え.jp/", '0009'];
        yield 'line break in path' => ["http://例え.jp/パ\r\nX: y", '000d'];
        yield 'unit separator in path' => ["/パ\x1Fス", '001f'];
        yield 'space in query' => ['http://例え.jp/?q=a b', '0020'];
        yield 'delete in fragment' => ["http://例え.jp/#a\x7F", '007f'];
        yield 'next line (U+0085) in host' => ["http://例え\u{85}.jp/", '0085'];
    }

    #[DataProvider('provideControlCharactersAndSpaces')]
    public function testControlCharacterOrSpaceThrows(string $input, string $codepoint): void
    {
        $this->expectException(InvalidIRIException::class);
        $this->expectExceptionMessage('Invalid Unicode character U+' . $codepoint . ' in IRI.');

        IRI\parse($input);
    }

    public function testPercentEncodedControlCharactersAndSpacesAreKept(): void
    {
        static::assertSame('http://host/%00%20%0A?q=%20#%7F', IRI\parse('http://host/%00%20%0A?q=%20#%7F')->toString());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidPorts(): iterable
    {
        yield 'letter in port' => ['http://例え.jp:8x/', '8x'];
        yield 'negative port' => ['http://例え.jp:-1/', '-1'];
        yield 'port above the maximum' => ['http://例え.jp:65536/', '65536'];
        yield 'two ports' => ['http://例え.jp:80:81/', '80:81'];
        yield 'colon in host' => ['http://例え.jp:b:80/', 'b:80'];
        yield 'user info without a host' => ['http://user:pass/', 'pass'];
        yield 'IPv4 host' => ['http://127.0.0.1:x/', 'x'];
        yield 'IPv6 host' => ['http://[::1]:x/', 'x'];
        yield 'IPv6 host, port above the maximum' => ['http://[::1]:65536/', '65536'];
        yield 'IPv6 host without brackets' => ['http://::1/', ':1'];
    }

    #[DataProvider('provideInvalidPorts')]
    public function testInvalidPortThrows(string $input, string $port): void
    {
        $this->expectException(InvalidIRIException::class);
        $this->expectExceptionMessage('Invalid IRI port "' . $port . '": must be an integer between 0 and 65535.');

        IRI\parse($input);
    }

    public function testRegexFailureReturnsEmptyIRI(): void
    {
        $iri = IRI\parse('');

        static::assertNull($iri->scheme);
        static::assertNull($iri->authority);
        static::assertSame('', $iri->path);
    }

    public function testIPv4LikeButInvalidFallsToRegisteredName(): void
    {
        $iri = IRI\parse('http://999.999.999.999/path');

        $authority = $iri->authority;
        static::assertNotNull($authority);
        static::assertInstanceOf(RegisteredNameHost::class, $authority->host);
        static::assertSame('999.999.999.999', $authority->host->name);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidUtf8(): iterable
    {
        yield 'path' => ["http://example.com/\xFF"];
        yield 'host' => ["http://b\xFFcher.example/"];
        yield 'query' => ["http://example.com/?\xFF"];
        yield 'fragment' => ["http://example.com/#\xFF"];
        yield 'cut off sequence' => ["http://example.com/\xC3"];
        yield 'surrogate' => ["http://example.com/\xED\xA0\x80"];
        yield 'after a control character' => ["http://example.com/\n\xFF"];
    }

    #[DataProvider('provideInvalidUtf8')]
    public function testInvalidUtf8Throws(string $input): void
    {
        $this->expectException(InvalidIRIException::class);
        $this->expectExceptionMessage('The IRI is not valid UTF-8.');

        IRI\parse($input);
    }

    /**
     * The time must not grow with the square of the length.
     */
    public function testLongUnicodeComponents(): void
    {
        $long = str_repeat('é', 100_000);

        static::assertSame('/' . $long, IRI\parse('http://example.com/' . $long)->path);
        static::assertSame($long, IRI\parse('http://example.com/?' . $long)->query);
    }
}
