<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\ApiTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:token:delete',
    description: 'Deletes an MCP bearer token, immediately revoking it.',
)]
class TokenDeleteCommand extends Command
{
    public function __construct(
        private ApiTokenRepository $tokenRepository,
        private EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('tokenId', InputArgument::REQUIRED, 'The token id (see app:token:list)');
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

        if (!$io->confirm(sprintf('Delete token "%s" (id %d)? Clients using it will stop working.', $token->getLabel(), $tokenId))) {
            $io->note('Aborted — the token was not deleted.');

            return Command::SUCCESS;
        }

        $this->entityManager->remove($token);
        $this->entityManager->flush();

        $io->success('Token deleted.');

        return Command::SUCCESS;
    }
}
