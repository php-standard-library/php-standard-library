<?php

declare(strict_types=1);

namespace Psl\Punycode\Tests\Unit;

use Override;
use PHPUnit\Framework\TestCase;
use Psl\Punycode;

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

    public function testEncode(): void
    {
        static::assertSame('bcher-kva', Punycode\encode('bücher'));
    }

    public function testDecode(): void
    {
        static::assertSame('bücher', Punycode\decode('bcher-kva'));
    }
}
