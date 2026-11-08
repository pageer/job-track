<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Repository\JobActivityRepository;

final class GetJobActivityTool implements Tool
{
    public function __construct(
        private JobActivityRepository $jobActivityRepository,
    ) {
    }

    public function name(): string
    {
        return 'get_job_activity';
    }

    public function description(): string
    {
        return 'Load one job activity.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'activityId' => ['type' => 'integer', 'minimum' => 1],
            ],
            'required' => ['activityId'],
            'additionalProperties' => false,
        ];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        $activity = $this->jobActivityRepository->findOneForUser(
            (int) $user->getId(),
            Arguments::requiredInt($args, 'activityId'),
        );
        if (null === $activity) {
            throw new \InvalidArgumentException('Job activity not found.');
        }

        return new ToolResult([
            'activity' => Payloads::activity($activity),
        ]);
    }
}
