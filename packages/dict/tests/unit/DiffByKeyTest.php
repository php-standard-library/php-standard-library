<?php

declare(strict_types=1);

namespace Psl\Dict\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psl\Dict;
use Psl\Vec;

final class DiffByKeyTest extends TestCase
{
    #[DataProvider('provideData')]
    public function testDiffByKey(array $expected, iterable $first, iterable $second, iterable ...$rest): void
    {
        static::assertSame($expected, Dict\diff_by_key($first, $second, ...$rest));
    }

    public static function provideData(): iterable
    {
        yield [[], [], [], []];
        yield [[], [], [1, 2, 3]];
        yield [[], [], [1, 2, 3], []];
        yield [[], [], [1, 2, 3], [], [4, 5]];

        yield [[1, 2], [1, 2], [], []];
        yield [[1, 2], [1, 2], ['foo' => 2], []];
        yield [[1, 2], [1, 2], [], ['baz' => 1]];
        yield [[6 => 7, 7 => 8], Vec\range(1, 8), Vec\range(1, 6), []];
        yield [[7 => 8], Vec\range(1, 8), Vec\range(1, 6), [6 => 7]];
    }

    public function testDiffByKeyWithStringKeysInRest(): void
    {
        static::assertSame(
            ['d' => 4],
            Dict\diff_by_key(
                ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4],
                ['a' => 0],
                ...['x' => ['b' => 0], 'y' => ['c' => 0]],
            ),
        );
    }
}
