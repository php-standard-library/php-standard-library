<?php

declare(strict_types=1);

namespace Psl\Type\Tests\Unit;

use Override;
use PHPUnit\Framework\TestCase;
use Psl\Type;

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

    public function testBoolCoercesAString(): void
    {
        static::assertTrue(Type\bool()->coerce('TRUE'));
        static::assertFalse(Type\bool()->coerce('False'));
    }
}
