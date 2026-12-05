<?php

declare(strict_types=1);

namespace App\Command;

use App\Exception\DomainValidationException;
use App\Repository\UserRepository;
use App\Service\ApiTokenService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:token:create',
    description: 'Creates an MCP bearer token. The plaintext secret is printed once — store it now.',
)]
class TokenCreateCommand extends Command
{
    public function __construct(
        private ApiTokenService $tokenService,
        private UserRepository $userRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'The user email address')
            ->addArgument('label', InputArgument::REQUIRED, 'A label for the token, e.g. "work laptop"')
            ->addOption('expires', null, InputOption::VALUE_REQUIRED, 'Optional expiry date (YYYY-MM-DD)');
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

        $label = trim((string) $input->getArgument('label'));
        if ('' === $label || mb_strlen($label) > 64) {
            $io->error('The label must be 1-64 characters long.');

            return Command::FAILURE;
        }

        try {
            $expiresAt = ApiTokenService::parseExpiry($input->getOption('expires'));
        } catch (DomainValidationException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $created = $this->tokenService->generate($user, $label, $expiresAt);

        $io->success(sprintf('Token "%s" created for %s.', $label, $email));
        $io->text('Use it as a Bearer token against /mcp, e.g. Authorization: Bearer <token>.');
        $io->section('Token (shown only once — copy it now)');
        $io->writeln($created->plaintext);

        return Command::SUCCESS;
    }
}
