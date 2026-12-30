<?php

declare(strict_types=1);

namespace Psl\DNSSEC\Tests\Unit;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psl\DateTime\Duration;
use Psl\DNS\DNSSEC\Algorithm;
use Psl\DNS\DNSSEC\DigestAlgorithm;
use Psl\DNS\Internal\Base32Hex;
use Psl\DNS\Internal\Encoder;
use Psl\DNS\Record\ARecord;
use Psl\DNS\Record\CNAMERecord;
use Psl\DNS\Record\DNAMERecord;
use Psl\DNS\Record\DNSKEYRecord;
use Psl\DNS\Record\DSRecord;
use Psl\DNS\Record\NSEC3Record;
use Psl\DNS\Record\NSECRecord;
use Psl\DNS\Record\RecordInterface;
use Psl\DNS\Record\RecordType;
use Psl\DNS\Record\RRSIGRecord;
use Psl\DNS\ResolverInterface;
use Psl\DNS\Response;
use Psl\DNS\ResponseCode;
use Psl\DNSSEC\Exception\InvalidProofException;
use Psl\DNSSEC\Internal\KeyTag;
use Psl\DNSSEC\Internal\NSEC\NSEC3Hash;
use Psl\DNSSEC\Internal\RRSIG\RRSIGVerifier;
use Psl\DNSSEC\SecureResolver;
use Psl\DNSSEC\TrustAnchor;
use Psl\DNSSEC\TrustChainResolver;
use Psl\DNSSEC\TrustChainStatus;
use Psl\IP\Address;
use ReflectionMethod;

use function hash;
use function pack;
use function sodium_crypto_sign_detached;
use function sodium_crypto_sign_keypair;
use function sodium_crypto_sign_publickey;
use function sodium_crypto_sign_secretkey;
use function substr_count;
use function time;

final class ZoneCutTest extends TestCase
{
    /** @return iterable<string, array{bool}> */
    public static function proofKinds(): iterable
    {
        yield 'NSEC' => [false];
        yield 'NSEC3' => [true];
    }

    #[DataProvider('proofKinds')]
    public function testDsNodataAtHostKeepsParentKeys(bool $nsec3): void
    {
        [$chain, $parent] = $this->chain($nsec3, [RecordType::A]);
        $result = $chain->resolve('branch.example');

        static::assertSame(TrustChainStatus::Secure, $result->status);
        static::assertSame([$parent], $result->keys);
    }

    #[DataProvider('proofKinds')]
    public function testStrippedSignatureCannotDowngradeHost(bool $nsec3): void
    {
        [$chain, , , $inner] = $this->chain($nsec3, [RecordType::A]);
        $resolver = new SecureResolver($inner, $chain);

        $this->expectException(InvalidProofException::class);
        $resolver->query('branch.example', RecordType::A);
    }

    #[DataProvider('proofKinds')]
    public function testUnsignedDelegationIsInsecure(bool $nsec3): void
    {
        [$chain] = $this->chain($nsec3, [RecordType::NS]);

        static::assertSame(TrustChainStatus::Insecure, $chain->resolve('branch.example')->status);
    }

    #[DataProvider('proofKinds')]
    public function testChildApexProofCannotEstablishUnsignedDelegation(bool $nsec3): void
    {
        [$chain] = $this->chain($nsec3, [RecordType::NS, RecordType::SOA]);

        static::assertSame(TrustChainStatus::Bogus, $chain->resolve('branch.example')->status);
    }

    #[DataProvider('proofKinds')]
    public function testCnameProofCannotEstablishDsNodata(bool $nsec3): void
    {
        [$chain] = $this->chain($nsec3, [RecordType::CNAME]);

        static::assertSame(TrustChainStatus::Bogus, $chain->resolve('branch.example')->status);
    }

    #[DataProvider('proofKinds')]
    public function testEmptyNonterminalKeepsParentKeys(bool $nsec3): void
    {
        [$chain, $parent] = $this->chain($nsec3, [], true);
        $result = $chain->resolve('branch.example');

        static::assertSame(TrustChainStatus::Secure, $result->status);
        static::assertSame([$parent], $result->keys);
    }

    #[DataProvider('proofKinds')]
    public function testChainContinuesBelowEmptyNonterminal(bool $nsec3): void
    {
        [$chain, , $child] = $this->chain($nsec3, [], true);
        $result = $chain->resolve('signed.branch.example');

        static::assertSame(TrustChainStatus::Secure, $result->status);
        static::assertSame([$child], $result->keys);
    }

    /**
     * @return iterable<string, array{RecordInterface, string}>
     */
    public static function aliases(): iterable
    {
        $duration = Duration::seconds(300);

        yield 'CNAME' => [new CNAMERecord('branch.example', $duration, 'elsewhere.test'), 'branch.example'];
        yield 'DNAME above the name' => [new DNAMERecord('branch.example', $duration, 'test'), 'a.branch.example'];
    }

    /**
     * A resolver follows the alias, so its reply can also hold the DS records of the target.
     */
    #[DataProvider('aliases')]
    public function testAliasKeepsParentKeys(RecordInterface $alias, string $name): void
    {
        [$chain, $parent] = $this->chain(false, [RecordType::DNAME], alias: $alias);
        $result = $chain->resolve($name);

        static::assertSame(TrustChainStatus::Secure, $result->status);
        static::assertSame([$parent], $result->keys);
    }

    #[DataProvider('aliases')]
    public function testAliasNeedsASignatureOfTheParent(RecordInterface $alias, string $name): void
    {
        [$chain] = $this->chain(false, [RecordType::DNAME], alias: $alias, isAliasForged: true);

        static::assertSame(TrustChainStatus::Bogus, $chain->resolve($name)->status);
    }

    public function testAliasBelowADnameCanComeWithAnUnsignedCname(): void
    {
        $duration = Duration::seconds(300);
        $cname = new CNAMERecord('a.branch.example', $duration, 'a.test');
        [$chain, $parent] = $this->chain(
            false,
            [RecordType::DNAME],
            alias: new DNAMERecord('branch.example', $duration, 'test'),
            extraAnswers: [$cname],
        );
        $result = $chain->resolve('a.branch.example');

        static::assertSame(TrustChainStatus::Secure, $result->status);
        static::assertSame([$parent], $result->keys);
    }

    /**
     * @return iterable<string, array{list<RecordInterface>, TrustChainStatus}>
     */
    public static function wildcardAliasProofs(): iterable
    {
        $duration = Duration::seconds(300);
        $nsec = static fn(string $owner, string $next): NSECRecord => new NSECRecord(
            $owner,
            $duration,
            $next,
            [RecordType::A],
        );
        $nsec3 = static fn(int $flags): NSEC3Record => new NSEC3Record(
            '00000000000000000000000000000000.example',
            $duration,
            1,
            $flags,
            0,
            '',
            'VVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVV',
            [RecordType::A],
        );

        yield 'no proof' => [[], TrustChainStatus::Bogus];
        yield 'NSEC that covers the name' => [[$nsec('a.example', 'c.example')], TrustChainStatus::Secure];
        yield 'NSEC that matches the name' => [[$nsec('branch.example', 'c.example')], TrustChainStatus::Bogus];
        yield 'NSEC that covers another name' => [[$nsec('c.example', 'd.example')], TrustChainStatus::Bogus];
        yield 'NSEC3' => [[$nsec3(0)], TrustChainStatus::Secure];
        yield 'NSEC3 with Opt-Out' => [[$nsec3(1)], TrustChainStatus::Insecure];
    }

    /**
     * The signature of a wildcard fits every name below its parent, so it could be replayed for a delegation.
     *
     * @param list<RecordInterface> $proofs
     */
    #[DataProvider('wildcardAliasProofs')]
    public function testAliasFromAWildcardNeedsProofThatTheNameDoesNotExist(
        array $proofs,
        TrustChainStatus $status,
    ): void {
        [$chain, $parent] = $this->chain(
            false,
            [],
            alias: new CNAMERecord('branch.example', Duration::seconds(300), 'elsewhere.test'),
            isAliasFromWildcard: true,
            aliasProofs: $proofs,
        );
        $result = $chain->resolve('branch.example');

        static::assertSame($status, $result->status);
        static::assertSame($status === TrustChainStatus::Secure ? [$parent] : [], $result->keys);
    }

    /**
     * @param list<RecordType> $types
     * @param list<RecordInterface> $extraAnswers
     * @param list<RecordInterface> $aliasProofs
     * @return array{TrustChainResolver, DNSKEYRecord, DNSKEYRecord, ResolverInterface}
     */
    private function chain(
        bool $nsec3,
        array $types,
        bool $emptyNonterminal = false,
        null|RecordInterface $alias = null,
        bool $isAliasForged = false,
        array $extraAnswers = [],
        bool $isAliasFromWildcard = false,
        array $aliasProofs = [],
    ): array {
        $rootPair = sodium_crypto_sign_keypair();
        $root = self::key('.', $rootPair);
        $parentPair = sodium_crypto_sign_keypair();
        $parent = self::key('example', $parentPair);
        $childPair = sodium_crypto_sign_keypair();
        $child = self::key('signed.branch.example', $childPair);
        $parentDs = self::ds($parent);
        $childDs = self::ds($child);
        $proof = $nsec3
            ? new NSEC3Record(
                Base32Hex::encode(NSEC3Hash::compute('branch.example', 1, 0, '')) . '.example',
                Duration::seconds(300),
                1,
                0,
                0,
                '',
                'VVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVV',
                $types,
            )
            : new NSECRecord(
                $emptyNonterminal ? 'example' : 'branch.example',
                Duration::seconds(300),
                'leaf.branch.example',
                $types,
            );
        $authority = [$proof, self::sign([$proof], $parent, $parentPair)];
        $rootResponse = new Response(1, ResponseCode::NoError, [$root, self::sign([$root], $root, $rootPair)], [], []);
        $parentResponse = new Response(
            1,
            ResponseCode::NoError,
            [$parent, self::sign([$parent], $parent, $parentPair)],
            [],
            [],
        );
        $childResponse = new Response(
            1,
            ResponseCode::NoError,
            [$child, self::sign([$child], $child, $childPair)],
            [],
            [],
        );
        $parentDsResponse = new Response(
            1,
            ResponseCode::NoError,
            [$parentDs, self::sign([$parentDs], $root, $rootPair)],
            [],
            [],
        );
        $childDsResponse = new Response(
            1,
            ResponseCode::NoError,
            [$childDs, self::sign([$childDs], $parent, $parentPair)],
            [],
            [],
        );
        $proofResponse = new Response(1, ResponseCode::NoError, [], $authority, []);
        $aliasResponse = $proofResponse;
        if ($alias !== null) {
            $signature = $isAliasForged
                ? self::sign([$alias], $child, $childPair)
                : self::sign([$alias], $parent, $parentPair, $isAliasFromWildcard ? 1 : null);
            // The proof of the target's zone has nothing to do with the alias.
            $aliasAuthority = [new NSECRecord('test', Duration::seconds(300), 'z.test', [RecordType::SOA])];
            foreach ($aliasProofs as $aliasProof) {
                $aliasAuthority[] = $aliasProof;
                $aliasAuthority[] = self::sign([$aliasProof], $parent, $parentPair);
            }

            $target = new DSRecord(
                'elsewhere.test',
                Duration::seconds(300),
                1,
                Algorithm::ED25519,
                DigestAlgorithm::SHA256,
                'aa',
            );
            $aliasResponse = new Response(
                1,
                ResponseCode::NoError,
                [...$extraAnswers, $alias, $signature, $target],
                $aliasAuthority,
                [],
            );
        }

        $answer = new Response(
            1,
            ResponseCode::NoError,
            [new ARecord('branch.example', Duration::seconds(300), Address::v4('192.0.2.1'))],
            [],
            [],
        );
        $inner = $this->createStub(ResolverInterface::class);
        $inner
            ->method('query')
            ->willReturnCallback(static fn(string $name, RecordType $type): Response => match ([$name, $type]) {
                ['.', RecordType::DNSKEY] => $rootResponse,
                ['example.', RecordType::DNSKEY] => $parentResponse,
                ['signed.branch.example.', RecordType::DNSKEY] => $childResponse,
                ['example.', RecordType::DS] => $parentDsResponse,
                ['branch.example.', RecordType::DS] => $alias instanceof CNAMERecord ? $aliasResponse : $proofResponse,
                ['a.branch.example.', RecordType::DS] => $aliasResponse,
                ['signed.branch.example.', RecordType::DS] => $childDsResponse,
                ['branch.example', RecordType::A] => $answer,
                default => throw new LogicException('Unexpected query: ' . $name . ' ' . $type->name),
            });

        return [new TrustChainResolver($inner, new TrustAnchor([self::ds($root)])), $parent, $child, $inner];
    }

    private static function key(string $zone, string $pair): DNSKEYRecord
    {
        return new DNSKEYRecord(
            $zone,
            Duration::seconds(300),
            257,
            3,
            Algorithm::ED25519,
            sodium_crypto_sign_publickey($pair),
        );
    }

    private static function ds(DNSKEYRecord $key): DSRecord
    {
        return new DSRecord(
            $key->name,
            Duration::seconds(300),
            KeyTag::compute($key),
            $key->algorithm,
            DigestAlgorithm::SHA256,
            hash(
                'sha256',
                Encoder::encodeName($key->name) . pack('nCC', $key->flags, 3, $key->algorithm->value) . $key->publicKey,
            ),
        );
    }

    /** @param non-empty-list<RecordInterface> $rrset */
    private static function sign(array $rrset, DNSKEYRecord $key, string $pair, null|int $labels = null): RRSIGRecord
    {
        $now = time();
        $unsigned = new RRSIGRecord(
            $rrset[0]->name,
            Duration::seconds(300),
            $rrset[0]->kind,
            Algorithm::ED25519,
            $labels ?? ($rrset[0]->name === '.' ? 0 : substr_count($rrset[0]->name, '.') + 1),
            300,
            $now + 3600,
            $now - 3600,
            KeyTag::compute($key),
            $key->name,
            '',
        );
        $data = new ReflectionMethod(RRSIGVerifier::class, 'buildSignedData')->invoke(null, $unsigned, $rrset);

        return new RRSIGRecord(
            $unsigned->name,
            $unsigned->duration,
            $unsigned->typeCovered,
            $unsigned->algorithm,
            $unsigned->labels,
            $unsigned->originalTtl,
            $unsigned->expiration,
            $unsigned->inception,
            $unsigned->keyTag,
            $unsigned->signer,
            sodium_crypto_sign_detached($data, sodium_crypto_sign_secretkey($pair)),
        );
    }
}
