<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Tests\Unit\Internal;

use PHPUnit\Framework\TestCase;
use Psl\DateTime\Duration;
use Psl\DNS\DNSSEC\Algorithm;
use Psl\DNS\Record\NSRecord;
use Psl\DNS\Record\RecordInterface;
use Psl\DNS\Record\RRSIGRecord;
use Psl\DNSSEC\Internal\RRSIG\RRSIGVerifier;
use ReflectionMethod;

use function chr;
use function str_repeat;
use function strlen;
use function substr;

final class SignedDataTest extends TestCase
{
    /**
     * The type, algorithm, labels, original TTL, expiration, inception and key tag before the signer's name.
     */
    private const int FIXED_PREFIX = 18;

    public function testOrdersRecordsByTheirDataAndNotByItsLength(): void
    {
        $long = new NSRecord('example', Duration::seconds(300), 'a.longer.example');
        $short = new NSRecord('example', Duration::seconds(300), 'zz.example');

        static::assertSame(
            self::rr("\x00\x02", "\x01a\x06longer\x07example\x00") . self::rr("\x00\x02", "\x02zz\x07example\x00"),
            self::signed([$short, $long]),
        );
    }

    /**
     * @param non-empty-list<RecordInterface> $rrset
     */
    private static function signed(array $rrset): string
    {
        $rrsig = new RRSIGRecord(
            $rrset[0]->name,
            Duration::seconds(300),
            $rrset[0]->kind,
            Algorithm::ED25519,
            1,
            300,
            2_000_000_000,
            1_000_000_000,
            1,
            'example',
            str_repeat("\0", 64),
        );
        $data = new ReflectionMethod(RRSIGVerifier::class, 'buildSignedData')->invoke(null, $rrsig, $rrset);

        return substr($data, self::FIXED_PREFIX + strlen("\x07example\x00"));
    }

    private static function rr(string $type, string $rdata): string
    {
        return "\x07example\x00" . $type . "\x00\x01\x00\x00\x01\x2C\x00" . chr(strlen($rdata)) . $rdata;
    }
}
