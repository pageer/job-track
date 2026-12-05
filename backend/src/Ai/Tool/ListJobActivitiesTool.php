<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Repository\JobActivityRepository;

final class ListJobActivitiesTool implements Tool
{
    public function __construct(
        private JobActivityRepository $jobActivityRepository,
    ) {
    }

    public function name(): string
    {
        return 'list_job_activities';
    }

    public function description(): string
    {
        return 'List the signed-in user\'s job activities, newest first, optionally limited to a date range.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'description' => 'Optional inclusive start date (YYYY-MM-DD).'],
                'to' => ['type' => 'string', 'description' => 'Optional inclusive end date (YYYY-MM-DD).'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
            ],
            'additionalProperties' => false,
        ];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        $activities = $this->jobActivityRepository->searchForUser(
            (int) $user->getId(),
            Arguments::optionalDate($args, 'from'),
            Arguments::optionalDate($args, 'to'),
            Arguments::limit($args),
        );

        return new ToolResult([
            'activities' => array_map(Payloads::activity(...), $activities),
        ]);
    }
}
