<?php

declare(strict_types=1);

namespace Psl\DNS\Tests\Unit\Internal;

use PHPUnit\Framework\TestCase;
use Psl\DNS\Internal\DNSName;

use function str_repeat;

final class DnsNameTest extends TestCase
{
    public function testCaselessEqualsMatchesSameCase(): void
    {
        static::assertTrue(DNSName::caselessEquals('example.com', 'example.com'));
    }

    public function testCaselessEqualsMatchesDifferentCase(): void
    {
        static::assertTrue(DNSName::caselessEquals('EXAMPLE.COM', 'example.com'));
    }

    public function testCaselessEqualsRejectsDifferentNames(): void
    {
        static::assertFalse(DNSName::caselessEquals('example.com', 'example.org'));
    }

    public function testCaselessEqualsEmptyStrings(): void
    {
        static::assertTrue(DNSName::caselessEquals('', ''));
    }

    public function testCanonicalOrderSameNameReturnsZero(): void
    {
        static::assertSame(0, DNSName::canonicalOrder('example.com', 'example.com'));
    }

    public function testCanonicalOrderCaseInsensitive(): void
    {
        static::assertSame(0, DNSName::canonicalOrder('EXAMPLE.COM', 'example.com'));
    }

    public function testCanonicalOrderSortsByRightmostLabel(): void
    {
        static::assertLessThan(0, DNSName::canonicalOrder('a.com', 'a.org'));
        static::assertGreaterThan(0, DNSName::canonicalOrder('a.org', 'a.com'));
    }

    public function testCanonicalOrderParentBeforeChild(): void
    {
        static::assertLessThan(0, DNSName::canonicalOrder('example.com', 'a.example.com'));
    }

    public function testCanonicalOrderSiblings(): void
    {
        static::assertLessThan(0, DNSName::canonicalOrder('a.example.com', 'b.example.com'));
        static::assertGreaterThan(0, DNSName::canonicalOrder('z.example.com', 'a.example.com'));
    }

    public function testCanonicalizeGivesOneSpelling(): void
    {
        static::assertSame('www.example.com', DNSName::canonicalize('WWW..Example.com.'));
        static::assertSame('bücher.example', DNSName::canonicalize('bücher.example'));
        static::assertSame("\x00.example", DNSName::canonicalize("\x00.example"));
        static::assertSame('', DNSName::canonicalize('.'));
        static::assertSame('', DNSName::canonicalize(''));
    }

    public function testCanonicalizeQueryUsesPunycode(): void
    {
        static::assertSame('xn--bcher-kva.example', DNSName::canonicalizeQuery('Bücher..Example.'));
        static::assertSame('0.example', DNSName::canonicalizeQuery('0.example'));
        static::assertSame('', DNSName::canonicalizeQuery('.'));
    }

    public function testCanonicalizeQueryKeepsANameThatCannotBeEncoded(): void
    {
        $label = str_repeat('a', 64);

        static::assertSame($label . '.example', DNSName::canonicalizeQuery($label . '.EXAMPLE.'));
    }

    public function testComparisonsIgnoreTheSpelling(): void
    {
        static::assertTrue(DNSName::caselessEquals('m..example', 'm.example.'));
        static::assertSame(0, DNSName::canonicalOrder('m..example', 'm.example.'));
    }

    public function testCanonicalOrderComparesDigitsAsOctets(): void
    {
        static::assertLessThan(0, DNSName::canonicalOrder('10.example.com', '9.example.com'));
        static::assertGreaterThan(0, DNSName::canonicalOrder('50.example.com', '100.example.com'));
        static::assertNotSame(0, DNSName::canonicalOrder('1.example.com', '01.example.com'));
    }

    public function testGetAncestorsFromLeaf(): void
    {
        $ancestors = DNSName::getAncestors('sub.example.com');

        static::assertSame(['sub.example.com', 'example.com', 'com', '.'], $ancestors);
    }

    public function testGetAncestorsSingleLabel(): void
    {
        $ancestors = DNSName::getAncestors('com');

        static::assertSame(['com', '.'], $ancestors);
    }

    public function testGetAncestorsEmpty(): void
    {
        static::assertSame(['.'], DNSName::getAncestors(''));
        static::assertSame(['.'], DNSName::getAncestors('.'));
    }

    public function testGetParentName(): void
    {
        static::assertSame('example.com', DNSName::getParentName('sub.example.com'));
    }

    public function testGetParentNameTld(): void
    {
        static::assertSame('com', DNSName::getParentName('example.com'));
    }

    public function testGetParentNameSingleLabel(): void
    {
        static::assertSame('.', DNSName::getParentName('com'));
    }

    public function testGetParentNameEmpty(): void
    {
        static::assertSame('.', DNSName::getParentName(''));
    }
}
