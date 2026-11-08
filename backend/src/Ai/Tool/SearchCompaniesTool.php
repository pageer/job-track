<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Repository\CompanyRepository;

final class SearchCompaniesTool implements Tool
{
    public function __construct(
        private CompanyRepository $companyRepository,
    ) {
    }

    public function name(): string
    {
        return 'search_companies';
    }

    public function description(): string
    {
        return 'Search the signed-in user\'s companies by name, with job and person counts.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'description' => 'Optional text to match against the company name.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
            ],
            'additionalProperties' => false,
        ];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        $companies = $this->companyRepository->searchForUser(
            (int) $user->getId(),
            Arguments::optionalString($args, 'query'),
            Arguments::limit($args),
        );

        return new ToolResult([
            'companies' => array_map(Payloads::company(...), $companies),
        ]);
    }
}
