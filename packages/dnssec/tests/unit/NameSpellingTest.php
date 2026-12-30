<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psl\DateTime\Duration;
use Psl\DNS\DNSSEC\Algorithm;
use Psl\DNS\Record\ARecord;
use Psl\DNS\Record\CNAMERecord;
use Psl\DNS\Record\DNSKEYRecord;
use Psl\DNS\Record\NSECRecord;
use Psl\DNS\Record\RecordInterface;
use Psl\DNS\Record\RecordType;
use Psl\DNS\Record\RRSIGRecord;
use Psl\DNS\ResolverInterface;
use Psl\DNS\Response;
use Psl\DNS\ResponseCode;
use Psl\DNSSEC\Exception\ExceptionInterface;
use Psl\DNSSEC\Exception\InvalidProofException;
use Psl\DNSSEC\Exception\SignatureFailedException;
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
use function str_contains;

final class NameSpellingTest extends TestCase
{
    /**
     * Spellings of `xn--bcher-kva.example`, whose record is signed.
     *
     * @return iterable<string, array{string, class-string<ExceptionInterface>}>
     */
    public static function spellings(): iterable
    {
        yield 'label that ends in a dot' => ['xn--bcher-kva..example', InvalidProofException::class];
        yield 'label that starts with a dot' => ['.xn--bcher-kva.example', InvalidProofException::class];
        yield 'Unicode label' => ['bücher.example', SignatureFailedException::class];
    }

    /**
     * @param class-string<ExceptionInterface> $exception
     */
    #[DataProvider('spellings')]
    public function testAnotherSpellingOfAnOwnerDoesNotWidenItsDenial(string $owner, string $exception): void
    {
        $apex = new NSECRecord('example', Duration::seconds(300), 'a.example', [RecordType::SOA]);
        $nsec = new NSECRecord($owner, Duration::seconds(300), 'z.example', [RecordType::A]);
        $resolver = $this->resolver([], [$apex, $nsec], ResponseCode::NonExistentDomain);

        $this->expectException($exception);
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
     * @return iterable<string, array{bool}>
     */
    public static function signatures(): iterable
    {
        yield 'signed' => [true];
        yield 'forged' => [false];
    }

    /**
     * An unsigned zone at `xn--bcher-kva.example` says nothing about the name with raw octets, which is another one.
     */
    #[DataProvider('signatures')]
    public function testARawUnicodeTargetDoesNotGetTheStatusOfItsPunycodeName(bool $isSigned): void
    {
        $alias = new CNAMERecord('www.example', Duration::seconds(300), 'bücher.example');
        $target = new ARecord('bücher.example', Duration::seconds(300), Address::v4('192.0.2.1'));
        $resolver = $this->resolver(
            $isSigned ? [$alias, $target] : [$alias],
            [],
            insecure: ['xn--bcher-kva.example'],
            unsigned: $isSigned ? [] : [$target],
        );

        if (!$isSigned) {
            $this->expectException(InvalidProofException::class);
        }

        static::assertTrue($resolver->query('www.example', RecordType::A)->authenticatedData);
    }

    /**
     * @param list<RecordInterface> $answers
     * @param list<RecordInterface> $authority
     * @param list<string> $insecure
     * @param list<RecordInterface> $unsigned
     */
    private function resolver(
        array $answers,
        array $authority,
        ResponseCode $code = ResponseCode::NoError,
        array $insecure = [],
        array $unsigned = [],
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
                    [...array_merge(...array_map($sign, $answers)), ...$unsigned],
                    array_merge(...array_map($sign, $authority)),
                    [],
                    authenticatedData: true,
                ),
            );

        return new SecureResolver($inner, new StaticTrustChainResolver(['example' => [$key]], $insecure));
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
        // The zone signs its own spelling of the owner, whatever the record says.
        $signed = $record instanceof NSECRecord && str_contains($record->name, 'cher')
            ? new NSECRecord('xn--bcher-kva.example', $record->duration, $record->nextDomainName, $record->types)
            : $record;
        $data = new ReflectionMethod(RRSIGVerifier::class, 'buildSignedData')->invoke(null, $rrsig(''), [$signed]);

        return $rrsig(sodium_crypto_sign_detached($data, sodium_crypto_sign_secretkey($pair)));
    }
}
