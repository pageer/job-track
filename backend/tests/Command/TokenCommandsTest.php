<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\TokenCreateCommand;
use App\Command\TokenDeleteCommand;
use App\Command\TokenListCommand;
use App\Command\TokenRegenerateCommand;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Repository\ApiTokenRepository;
use App\Repository\UserRepository;
use App\Service\ApiTokenService;
use App\Service\ApiTokenWithSecret;
use App\Tests\EntityFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class TokenCommandsTest extends TestCase
{
    use EntityFactoryTrait;

    private User $user;

    protected function setUp(): void
    {
        $this->user = $this->makeUser(1, 'admin@example.com', 'Admin');
    }

    public function testCreatePrintsThePlaintextOnce(): void
    {
        $created = $this->makeApiToken(5, $this->user, 'work laptop');

        $service = $this->createMock(ApiTokenService::class);
        $service->expects($this->once())
            ->method('generate')
            ->with($this->user, 'work laptop')
            ->willReturn(new ApiTokenWithSecret($created, 'jtk_plaintext-43-characters-aaaaaaaaaaaa'));

        $tester = new CommandTester($this->createCommand($service));
        $exit = $tester->execute(['email' => 'admin@example.com', 'label' => 'work laptop']);

        $this->assertSame(Command::SUCCESS, $exit);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('jtk_plaintext-43-characters-aaaaaaaaaaaa', $display);
        $this->assertStringContainsString('shown only once', $display);
    }

    public function testCreateRejectsAnUnknownEmail(): void
    {
        $tester = new CommandTester($this->createCommand(null));

        $exit = $tester->execute(['email' => 'nobody@example.com', 'label' => 'x']);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('No user with the email', $tester->getDisplay());
    }

    public function testCreateRejectsABlankLabel(): void
    {
        $tester = new CommandTester($this->createCommand(null));

        $exit = $tester->execute(['email' => 'admin@example.com', 'label' => '  ']);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('1-64 characters', $tester->getDisplay());
    }

    public function testCreateReportsAnInvalidExpiry(): void
    {
        $service = $this->createMock(ApiTokenService::class);
        $service->method('parseExpiry')->willThrowException(new DomainValidationException('The expiry must be a date (YYYY-MM-DD) in the future.'));

        $tester = new CommandTester($this->createCommand($service));

        $exit = $tester->execute(['email' => 'admin@example.com', 'label' => 'x', '--expires' => 'not-a-date']);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertStringContainsString('The expiry must be a date', $tester->getDisplay());
    }

    public function testListShowsPrefixesOnly(): void
    {
        $token = $this->makeApiToken(7, $this->user, 'laptop');
        $token->setTokenHash(str_repeat('a', 64))
            ->setTokenPrefix('jtk_Ab3dEfG')
            ->setExpiresAt(new \DateTimeImmutable('2030-01-01 23:59:59'));

        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('findForUser')->willReturn([$token]);

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findOneBy')->willReturn($this->user);

        $tester = new CommandTester(new TokenListCommand($repository, $userRepository));
        $exit = $tester->execute(['email' => 'admin@example.com']);

        $this->assertSame(Command::SUCCESS, $exit);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('jtk_Ab3dEfG', $display);
        $this->assertStringContainsString('laptop', $display);
        $this->assertStringNotContainsString(str_repeat('a', 64), $display);
    }

    public function testListWarnsWhenThereAreNoTokens(): void
    {
        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('findForUser')->willReturn([]);

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findOneBy')->willReturn($this->user);

        $tester = new CommandTester(new TokenListCommand($repository, $userRepository));

        $this->assertSame(Command::SUCCESS, $tester->execute(['email' => 'admin@example.com']));
        $this->assertStringContainsString('no API tokens', $tester->getDisplay());
    }

    public function testListRejectsAnUnknownEmail(): void
    {
        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->expects($this->never())->method('findForUser');

        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findOneBy')->willReturn(null);

        $tester = new CommandTester(new TokenListCommand($repository, $userRepository));

        $this->assertSame(Command::FAILURE, $tester->execute(['email' => 'nobody@example.com']));
        $this->assertStringContainsString('No user with the email', $tester->getDisplay());
    }

    public function testRegenerateReplacesTheSecret(): void
    {
        $token = $this->makeApiToken(7, $this->user, 'laptop');

        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('find')->with(7)->willReturn($token);

        $service = $this->createMock(ApiTokenService::class);
        $service->expects($this->once())
            ->method('regenerate')
            ->with($token)
            ->willReturn(new ApiTokenWithSecret($token, 'jtk_regenerated-value'));

        $tester = new CommandTester(new TokenRegenerateCommand($service, $repository));

        $exit = $tester->execute(['tokenId' => '7']);

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringContainsString('jtk_regenerated-value', $tester->getDisplay());
    }

    public function testRegenerateRejectsAnUnknownToken(): void
    {
        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('find')->willReturn(null);

        $tester = new CommandTester(new TokenRegenerateCommand($this->createMock(ApiTokenService::class), $repository));

        $this->assertSame(Command::FAILURE, $tester->execute(['tokenId' => '7']));
    }

    public function testRegenerateRejectsAnInvalidExpiry(): void
    {
        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('find')->willReturn($this->makeApiToken(7, $this->user));

        $tester = new CommandTester(new TokenRegenerateCommand($this->createMock(ApiTokenService::class), $repository));

        $this->assertSame(Command::FAILURE, $tester->execute(['tokenId' => '7', '--expires' => 'not-a-date']));
        $this->assertStringContainsString('The expiry must be a date', $tester->getDisplay());
    }

    public function testDeleteRequiresConfirmationAndRemovesTheToken(): void
    {
        $token = $this->makeApiToken(7, $this->user, 'laptop');

        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('find')->with(7)->willReturn($token);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('remove')->with($token);
        $entityManager->expects($this->once())->method('flush');

        $tester = new CommandTester(new TokenDeleteCommand($repository, $entityManager));
        $tester->setInputs(['yes']);

        $exit = $tester->execute(['tokenId' => '7']);

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringContainsString('Token deleted.', $tester->getDisplay());
    }

    public function testDeleteAbortsWhenTheUserSaysNo(): void
    {
        $token = $this->makeApiToken(7, $this->user, 'laptop');

        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('find')->with(7)->willReturn($token);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('remove');

        $tester = new CommandTester(new TokenDeleteCommand($repository, $entityManager));
        $tester->setInputs(['no']);

        $exit = $tester->execute(['tokenId' => '7']);

        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringContainsString('not deleted', $tester->getDisplay());
    }

    public function testDeleteRejectsAnUnknownToken(): void
    {
        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('find')->willReturn(null);

        $tester = new CommandTester(new TokenDeleteCommand($repository, $this->createMock(EntityManagerInterface::class)));

        $this->assertSame(Command::FAILURE, $tester->execute(['tokenId' => '7']));
    }

    private function createCommand(?ApiTokenService $service): TokenCreateCommand
    {
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->method('findOneBy')->willReturnCallback(
            fn (array $criteria): ?User => 'admin@example.com' === ($criteria['email'] ?? null) ? $this->user : null,
        );

        return new TokenCreateCommand(
            $service ?? $this->createMock(ApiTokenService::class),
            $userRepository,
        );
    }
}
