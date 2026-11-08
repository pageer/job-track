<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Service\JobActivityService;
use Doctrine\ORM\EntityManagerInterface;

final class CreateJobActivityTool implements Tool
{
    public function __construct(
        private JobActivityService $jobActivityService,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'create_job_activity';
    }

    public function description(): string
    {
        return 'Log a job-search activity (research, application, interview prep, etc.) with the time it took.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'description' => ['type' => 'string', 'description' => 'Short description of the activity.'],
                'date' => ['type' => 'string', 'description' => 'Date the activity happened (YYYY-MM-DD).'],
                'hoursSpent' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 24, 'description' => 'Hours spent, greater than 0 and at most 24.'],
                'details' => ['type' => 'string', 'description' => 'Optional longer details.'],
            ],
            'required' => ['description', 'date', 'hoursSpent'],
            'additionalProperties' => false,
        ];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        $activity = $this->jobActivityService->create($user, Arguments::allowlist($args, ['description', 'date', 'hoursSpent', 'details']));
        $this->entityManager->flush();

        $changes = [];
        foreach (['description', 'date', 'hoursSpent', 'details'] as $field) {
            if (array_key_exists($field, $args)) {
                $changes[] = ['field' => $field, 'before' => null, 'after' => $args[$field]];
            }
        }

        $summary = sprintf('Logged a job activity on %s', Dates::date($activity->getDate()));

        return new ToolResult(
            ['activity' => Payloads::activity($activity)],
            [new ActionDraft($this->name(), AiActionOperation::Create, 'job_activity', $activity->getId(), $summary, $changes)],
        );
    }
}
