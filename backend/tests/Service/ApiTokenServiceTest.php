<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\ApiToken;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Repository\ApiTokenRepository;
use App\Service\ApiTokenService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class ApiTokenServiceTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        $this->user = new User();
        $this->setId($this->user, 1);
        $this->user->setEmail('user@example.com')->setName('User');
    }

    public function testGeneratePersistsTheHashAndReturnsThePlaintextOnce(): void
    {
        $persisted = null;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (mixed $entity) use (&$persisted): void {
            $persisted = $entity;
        });

        $repository = $this->createMock(ApiTokenRepository::class);
        $service = new ApiTokenService($repository, $entityManager);

        $created = $service->generate($this->user, 'work laptop');

        $this->assertSame($persisted, $created->token);
        $this->assertSame($this->user, $created->token->getUser());
        $this->assertSame('work laptop', $created->token->getLabel());
        $this->assertNull($created->token->getExpiresAt());

        // 4-char prefix + 43 chars of base64url from 32 random bytes.
        $this->assertSame(47, mb_strlen($created->plaintext));
        $this->assertSame('jtk_', mb_substr($created->plaintext, 0, 4));
        $this->assertSame(1, preg_match('/^jtk_[A-Za-z0-9_-]{43}$/', $created->plaintext));
        $this->assertSame(mb_substr($created->plaintext, 0, 11), $created->token->getTokenPrefix());
        $this->assertSame(hash('sha256', $created->plaintext), $created->token->getTokenHash());
    }

    public function testGenerateAcceptsAnExpiry(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $service = new ApiTokenService($this->createMock(ApiTokenRepository::class), $entityManager);

        $expiresAt = new \DateTimeImmutable('+30 days');
        $created = $service->generate($this->user, 'laptop', $expiresAt);

        $this->assertSame($expiresAt, $created->token->getExpiresAt());
    }

    public function testVerifyResolvesTheTokenForItsPlaintext(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $service = new ApiTokenService($this->createMock(ApiTokenRepository::class), $entityManager);
        $created = $service->generate($this->user, 'laptop');

        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('findByHash')->willReturnCallback(
            fn (string $hash): ?ApiToken => hash('sha256', $created->plaintext) === $hash ? $created->token : null,
        );

        $finder = new ApiTokenService($repository, $this->createMock(EntityManagerInterface::class));

        $this->assertSame($created->token, $finder->verify($created->plaintext));
        $this->assertNull($finder->verify('jtk_' . str_repeat('a', 43)));
        $this->assertNull($finder->verify('not-a-token'));
        $this->assertNull($finder->verify(''));
    }

    public function testVerifyRejectsAnExpiredToken(): void
    {
        $token = new ApiToken();
        $this->setId($token, 2);
        $token->setUser($this->user)
            ->setLabel('old')
            ->setTokenHash(str_repeat('a', 64))
            ->setTokenPrefix('jtk_abcdef')
            ->setExpiresAt(new \DateTimeImmutable('-1 hour'));

        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('findByHash')->willReturn($token);

        $service = new ApiTokenService($repository, $this->createMock(EntityManagerInterface::class));

        $this->assertNull($service->verify('jtk_' . str_repeat('a', 43)));
    }

    public function testVerifyTouchesLastUsedAtMostOncePerInterval(): void
    {
        $token = new ApiToken();
        $this->setId($token, 2);
        $token->setUser($this->user)
            ->setLabel('laptop')
            ->setTokenHash(str_repeat('a', 64))
            ->setTokenPrefix('jtk_abcdef');

        // Fresh token (never used): the first verify must write lastUsedAt.
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('findByHash')->willReturn($token);

        $service = new ApiTokenService($repository, $entityManager);
        $this->assertSame($token, $service->verify('jtk_' . str_repeat('a', 43)));
        $this->assertNotNull($token->getLastUsedAt());

        // A token verified moments ago must not trigger another write.
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('findByHash')->willReturn($token);

        $service = new ApiTokenService($repository, $entityManager);
        $this->assertSame($token, $service->verify('jtk_' . str_repeat('a', 43)));
    }

    public function testRegenerateReplacesTheSecretOnTheSameRow(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $service = new ApiTokenService($this->createMock(ApiTokenRepository::class), $entityManager);
        $created = $service->generate($this->user, 'laptop');
        $oldHash = $created->token->getTokenHash();

        $expiresAt = new \DateTimeImmutable('+60 days');
        $regenerated = $service->regenerate($created->token, $expiresAt);

        $this->assertSame($created->token, $regenerated->token);
        $this->assertNotSame($oldHash, $regenerated->token->getTokenHash());
        $this->assertNotSame($created->plaintext, $regenerated->plaintext);
        $this->assertSame(hash('sha256', $regenerated->plaintext), $regenerated->token->getTokenHash());
        $this->assertSame($expiresAt, $regenerated->token->getExpiresAt());
    }

    public function testParseExpiryNormalizesToEndOfDay(): void
    {
        $expiresAt = ApiTokenService::parseExpiry('2027-03-15');

        $this->assertNotNull($expiresAt);
        $this->assertSame('2027-03-15 23:59:59', $expiresAt->format('Y-m-d H:i:s'));
    }

    public function testParseExpiryTreatsEmptyAsNoExpiry(): void
    {
        $this->assertNull(ApiTokenService::parseExpiry(null));
        $this->assertNull(ApiTokenService::parseExpiry(''));
    }

    public function testParseExpiryRejectsNonDatesAndPastDates(): void
    {
        $this->expectException(DomainValidationException::class);
        ApiTokenService::parseExpiry('not-a-date');
    }

    public function testParseExpiryRejectsAPastDate(): void
    {
        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('The expiry must be a date (YYYY-MM-DD) in the future.');

        ApiTokenService::parseExpiry('2020-01-01');
    }

    public function testParseExpiryRejectsACalendarDateThatDoesNotExist(): void
    {
        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('The expiry must be a date (YYYY-MM-DD) in the future.');

        // PHP's parser would silently normalise this to 2027-03-03.
        ApiTokenService::parseExpiry('2027-02-31');
    }

    private function setId(object $entity, int $id): void
    {
        $property = new ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
