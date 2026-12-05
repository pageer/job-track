<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Repository\PersonRepository;

final class SearchPeopleTool implements Tool
{
    public function __construct(
        private PersonRepository $personRepository,
    ) {
    }

    public function name(): string
    {
        return 'search_people';
    }

    public function description(): string
    {
        return 'Search the signed-in user\'s contacts by name, email or company. Use this before creating a person to avoid duplicates.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'description' => 'Optional text to match against name, email or company name.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
            ],
            'additionalProperties' => false,
        ];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        $people = $this->personRepository->searchForUser(
            (int) $user->getId(),
            Arguments::optionalString($args, 'query'),
            Arguments::limit($args),
        );

        return new ToolResult([
            'people' => array_map(Payloads::personSummary(...), $people),
        ]);
    }
}
