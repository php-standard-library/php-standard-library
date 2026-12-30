<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Tests\Unit\Internal;

use PHPUnit\Framework\TestCase;
use Psl\DateTime\Duration;
use Psl\DNS\DNSSEC\Algorithm;
use Psl\DNS\Record\HTTPSRecord;
use Psl\DNS\Record\NSECRecord;
use Psl\DNS\Record\NSRecord;
use Psl\DNS\Record\RecordInterface;
use Psl\DNS\Record\RecordType;
use Psl\DNS\Record\RRSIGRecord;
use Psl\DNS\Record\SVCBRecord;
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
     * The NSEC record of the root holds type 63, for example.
     */
    public function testKeepsTheTypesThatHaveNoRecordType(): void
    {
        $nsec = new NSECRecord('example', Duration::seconds(300), 'a.example', [RecordType::A], [63, 65_534]);

        static::assertSame(
            self::rr(
                "\x00\x2F",
                "\x01a\x07example\x00\x00\x08\x40\0\0\0\0\0\0\x01\xFF\x20" . str_repeat("\0", 31) . "\x02",
            ),
            self::signed([$nsec]),
        );
    }

    /**
     * A server that signs a denial for each query uses the name with a null byte before it as the next name.
     */
    public function testKeepsTheNextNameAsItIs(): void
    {
        $nsec = new NSECRecord('example', Duration::seconds(300), "\x00.WWW.example", [RecordType::A]);

        static::assertSame(self::rr("\x00\x2F", "\x01\x00\x03WWW\x07example\x00\x00\x01\x40"), self::signed([$nsec]));
    }

    /**
     * A label can hold any octets (RFC 2181 section 11), and the signature covers them as they were sent.
     */
    public function testKeepsUnicodeLabelsAsTheyAre(): void
    {
        $nsec = new NSECRecord('example', Duration::seconds(300), "b\xC3\xBC.example", [RecordType::A]);

        static::assertSame(self::rr("\x00\x2F", "\x03b\xC3\xBC\x07example\x00\x00\x01\x40"), self::signed([$nsec]));
    }

    /**
     * The names in these types are not among those that become lowercase (RFC 4034 section 6.2).
     */
    public function testKeepsTheCaseOfServiceTargets(): void
    {
        static::assertSame(
            self::rr("\x00\x41", "\x00\x01\x03Svc\x07example\x00"),
            self::signed([new HTTPSRecord('example', Duration::seconds(300), 1, 'Svc.example', [])]),
        );
        static::assertSame(
            self::rr("\x00\x40", "\x00\x01\x03Svc\x07example\x00"),
            self::signed([new SVCBRecord('example', Duration::seconds(300), 1, 'Svc.example', [])]),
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
