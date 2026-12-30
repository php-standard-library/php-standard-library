<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psl\DateTime\Duration;
use Psl\DNS\DNSSEC\Algorithm;
use Psl\DNS\Record\ARecord;
use Psl\DNS\Record\DNSKEYRecord;
use Psl\DNS\Record\NSECRecord;
use Psl\DNS\Record\RecordInterface;
use Psl\DNS\Record\RecordType;
use Psl\DNS\Record\RRSIGRecord;
use Psl\DNS\ResolverInterface;
use Psl\DNS\Response;
use Psl\DNS\ResponseCode;
use Psl\DNSSEC\Exception\InvalidProofException;
use Psl\DNSSEC\Internal\KeyTag;
use Psl\DNSSEC\Internal\RRSIG\RRSIGVerifier;
use Psl\DNSSEC\SecureResolver;
use Psl\DNSSEC\StaticTrustChainResolver;
use Psl\IP\Address;
use ReflectionMethod;

use function array_map;
use function array_merge;
use function sodium_crypto_sign_detached;
use function sodium_crypto_sign_keypair;
use function sodium_crypto_sign_publickey;
use function sodium_crypto_sign_secretkey;

final class NameSpellingTest extends TestCase
{
    /**
     * Each spelling has the encoded form of the owner, so the signature of its record is valid for it too.
     *
     * @return iterable<string, array{string}>
     */
    public static function spellings(): iterable
    {
        yield 'label that ends in a dot' => ['xn--bcher-kva..example'];
        yield 'label that starts with a dot' => ['.xn--bcher-kva.example'];
        yield 'Unicode label' => ['bücher.example'];
    }

    #[DataProvider('spellings')]
    public function testAnotherSpellingOfAnOwnerDoesNotWidenItsDenial(string $owner): void
    {
        $apex = new NSECRecord('example', Duration::seconds(300), 'a.example', [RecordType::SOA]);
        $nsec = new NSECRecord($owner, Duration::seconds(300), 'z.example', [RecordType::A]);
        $resolver = $this->resolver([], [$apex, $nsec], ResponseCode::NonExistentDomain);

        $this->expectException(InvalidProofException::class);
        $resolver->query('host.example', RecordType::A);
    }

    public function testATrailingDotInTheQueryDoesNotWidenADenial(): void
    {
        $last = new NSECRecord('z.example', Duration::seconds(300), 'example', [RecordType::A]);
        $resolver = $this->resolver([], [$last], ResponseCode::NonExistentDomain);

        $this->expectException(InvalidProofException::class);
        $resolver->query('host.example.', RecordType::A);
    }

    public function testATrailingDotInTheQueryDoesNotHideAProof(): void
    {
        $nsec = new NSECRecord('host.example', Duration::seconds(300), 'z.example', [RecordType::A]);

        static::assertTrue($this->resolver([], [$nsec])->query('host.example.', RecordType::AAAA)->authenticatedData);
    }

    public function testAUnicodeQueryNameMatchesItsPunycodeAnswer(): void
    {
        $answer = new ARecord('xn--bcher-kva.example', Duration::seconds(300), Address::v4('192.0.2.1'));
        $response = $this->resolver([$answer], [])->query('bücher.example', RecordType::A);

        static::assertTrue($response->authenticatedData);
        static::assertContains($answer, $response->answers);
    }

    /**
     * @param list<RecordInterface> $answers
     * @param list<RecordInterface> $authority
     */
    private function resolver(
        array $answers,
        array $authority,
        ResponseCode $code = ResponseCode::NoError,
    ): SecureResolver {
        $pair = sodium_crypto_sign_keypair();
        $key = new DNSKEYRecord(
            'example',
            Duration::seconds(300),
            257,
            3,
            Algorithm::ED25519,
            sodium_crypto_sign_publickey($pair),
        );
        $sign = static fn(RecordInterface $record): array => [$record, self::sign($record, $key, $pair)];
        $inner = $this->createStub(ResolverInterface::class);
        $inner
            ->method('query')
            ->willReturn(
                new Response(
                    1,
                    $code,
                    array_merge(...array_map($sign, $answers)),
                    array_merge(...array_map($sign, $authority)),
                    [],
                    authenticatedData: true,
                ),
            );

        return new SecureResolver($inner, new StaticTrustChainResolver(['example' => [$key]]));
    }

    private static function sign(RecordInterface $record, DNSKEYRecord $key, string $pair): RRSIGRecord
    {
        $rrsig = static fn(string $signature): RRSIGRecord => new RRSIGRecord(
            $record->name,
            $record->duration,
            $record->kind,
            $key->algorithm,
            $record->name === 'example' ? 1 : 2,
            300,
            2_000_000_000,
            1_000_000_000,
            KeyTag::compute($key),
            $key->name,
            $signature,
        );
        $data = new ReflectionMethod(RRSIGVerifier::class, 'buildSignedData')->invoke(null, $rrsig(''), [$record]);

        return $rrsig(sodium_crypto_sign_detached($data, sodium_crypto_sign_secretkey($pair)));
    }
}
