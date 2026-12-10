<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\ApiToken;
use App\Entity\User;
use App\Repository\ApiTokenRepository;
use App\Repository\UserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:token:list',
    description: 'Lists the MCP bearer tokens for a user (prefixes only — plaintext is never retrievable).',
)]
class TokenListCommand extends Command
{
    public function __construct(
        private ApiTokenRepository $tokenRepository,
        private UserRepository $userRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'The user email address');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = trim((string) $input->getArgument('email'));
        $user = $this->userRepository->findOneBy(['email' => $email]);
        if (null === $user) {
            $io->error(sprintf('No user with the email "%s" exists.', $email));

            return Command::FAILURE;
        }

        $tokens = $this->tokenRepository->findForUser($user);
        if ([] === $tokens) {
            $io->warning(sprintf('The user "%s" has no API tokens.', $email));

            return Command::SUCCESS;
        }

        $io->title(sprintf('API tokens for %s', $email));
        $rows = array_map(static fn (ApiToken $token): array => [
            $token->getId(),
            $token->getLabel(),
            $token->getTokenPrefix() . '…',
            $token->getCreatedAt()->format('Y-m-d H:i'),
            $token->getExpiresAt()?->format('Y-m-d') ?? 'never',
            $token->getLastUsedAt()?->format('Y-m-d H:i') ?? 'never',
        ], $tokens);
        $io->table(['ID', 'Label', 'Prefix', 'Created', 'Expires', 'Last used'], $rows);

        return Command::SUCCESS;
    }
}
