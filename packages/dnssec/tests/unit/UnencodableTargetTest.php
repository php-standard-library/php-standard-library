<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psl\DateTime\Duration;
use Psl\DNS\Exception\InvalidArgumentException;
use Psl\DNS\Exception\ProtocolException;
use Psl\DNS\Internal\Encoder;
use Psl\DNS\Record\ARecord;
use Psl\DNS\Record\CNAMERecord;
use Psl\DNS\Record\DNAMERecord;
use Psl\DNS\Record\RecordInterface;
use Psl\DNS\Record\RecordType;
use Psl\DNS\Record\SOARecord;
use Psl\DNS\ResolverInterface;
use Psl\DNS\Response;
use Psl\DNS\ResponseCode;
use Psl\DNSSEC\SecureResolver;
use Psl\DNSSEC\TrustChainResolverInterface;
use Psl\DNSSEC\TrustChainResult;
use Psl\DNSSEC\TrustChainStatus;
use Psl\IP\Address;

use function array_fill;
use function implode;
use function str_repeat;

final class UnencodableTargetTest extends TestCase
{
    /**
     * 60 octets as UTF-8, which fits in a reply, and more than 63 as Punycode, which cannot be encoded.
     */
    private const string LONG_LABEL = '春眠不覚暁処処聞啼鳥夜来風雨声花落知多少';

    /**
     * @return iterable<string, array{0: list<RecordInterface>, 1?: list<RecordInterface>}>
     */
    public static function answers(): iterable
    {
        $ttl = Duration::seconds(300);
        $cname = new CNAMERecord('www.example', $ttl, self::LONG_LABEL . '.example');

        yield 'CNAME' => [
            [$cname],
            [new SOARecord('example', $ttl, 'ns.example', 'mail.example', 1, $ttl, $ttl, $ttl, $ttl)],
        ];
        yield 'CNAME and its target' => [[$cname, new ARecord($cname->target, $ttl, Address::v4('192.0.2.1'))]];
        yield 'DNAME' => [[new DNAMERecord('example', $ttl, implode('.', array_fill(0, 4, str_repeat('a', 62))))]];
    }

    /**
     * @param list<RecordInterface> $answers
     * @param list<RecordInterface> $authority
     */
    #[DataProvider('answers')]
    public function testATargetThatCannotBeEncodedIsAMalformedResponse(array $answers, array $authority = []): void
    {
        $inner = $this->createStub(ResolverInterface::class);
        $inner->method('query')->willReturn(new Response(1, ResponseCode::NoError, $answers, $authority, []));

        $this->expectException(ProtocolException::class);
        $this->expectExceptionMessageMatches('/exceeds maximum (encoded )?length of (63|255) octets/');

        $this->secure($inner)->query('www.example', RecordType::A);
    }

    public function testAQueryNameThatCannotBeEncodedIsStillAnInvalidArgument(): void
    {
        $inner = $this->createStub(ResolverInterface::class);
        // Some resolvers, such as `StaticResolver`, never encode the query name.
        $inner->method('query')->willReturn(new Response(1, ResponseCode::NoError, [], [], []));

        $this->expectException(InvalidArgumentException::class);

        $this->secure($inner)->query(self::LONG_LABEL . '.example', RecordType::A);
    }

    /**
     * Encodes each zone, as a chain resolver that queries its DS records does, and finds it unsigned.
     */
    private function secure(ResolverInterface $inner): SecureResolver
    {
        $chain = $this->createStub(TrustChainResolverInterface::class);
        $chain
            ->method('resolve')
            ->willReturnCallback(static function (string $zone): TrustChainResult {
                Encoder::encodeName($zone);

                return new TrustChainResult(TrustChainStatus::Insecure, []);
            });

        return new SecureResolver($inner, $chain);
    }
}
