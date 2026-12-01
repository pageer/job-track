<?php

declare(strict_types=1);

namespace App\Command;

use App\Exception\DomainValidationException;
use App\Repository\ApiTokenRepository;
use App\Service\ApiTokenService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:token:regenerate',
    description: 'Replaces an MCP token\'s secret. The new plaintext is printed once — store it now.',
)]
class TokenRegenerateCommand extends Command
{
    public function __construct(
        private ApiTokenService $tokenService,
        private ApiTokenRepository $tokenRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('tokenId', InputArgument::REQUIRED, 'The token id (see app:token:list)')
            ->addOption('expires', null, InputOption::VALUE_REQUIRED, 'New optional expiry date (YYYY-MM-DD)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $tokenId = (int) $input->getArgument('tokenId');
        $token = $this->tokenRepository->find($tokenId);
        if (null === $token) {
            $io->error(sprintf('No API token with id "%d" exists.', $tokenId));

            return Command::FAILURE;
        }

        try {
            $expiresAt = ApiTokenService::parseExpiry($input->getOption('expires'));
        } catch (DomainValidationException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $regenerated = $this->tokenService->regenerate($token, $expiresAt);

        $io->success(sprintf('Token "%s" (id %d) regenerated.', $regenerated->token->getLabel(), $tokenId));
        $io->text('The old secret is now invalid. Use the new one as a Bearer token against /mcp.');
        $io->section('Token (shown only once — copy it now)');
        $io->writeln($regenerated->plaintext);

        return Command::SUCCESS;
    }
}
