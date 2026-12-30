<?php

declare(strict_types=1);

namespace Psl\URI\Tests\Unit;

use Override;
use PHPUnit\Framework\TestCase;
use Psl\URI;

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

    public function testTemplatePrefixCountsCharacters(): void
    {
        static::assertSame('/%C3%BCb', URI\Template\parse('/{word:2}')->expand(['word' => 'über'])->toString());
    }
}
