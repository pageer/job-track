<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Repository\JobActivityRepository;
use App\Service\JobActivityService;
use Doctrine\ORM\EntityManagerInterface;

final class UpdateJobActivityTool implements Tool
{
    public function __construct(
        private JobActivityService $jobActivityService,
        private JobActivityRepository $jobActivityRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'update_job_activity';
    }

    public function description(): string
    {
        return 'Update an existing job activity. Only supplied fields change.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'activityId' => ['type' => 'integer', 'minimum' => 1],
                'description' => ['type' => 'string'],
                'date' => ['type' => 'string', 'description' => 'New date (YYYY-MM-DD).'],
                'hoursSpent' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 24],
                'details' => ['type' => 'string'],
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

        $updates = Arguments::allowlist($args, ['description', 'date', 'hoursSpent', 'details']);
        if ([] === $updates) {
            throw new \InvalidArgumentException('At least one field must be supplied.');
        }

        $changes = [];
        if (array_key_exists('description', $updates)) {
            $before = $activity->getDescription();
            $after = Arguments::requiredString($updates, 'description');
            if ($before !== $after) {
                $changes[] = ['field' => 'description', 'before' => $before, 'after' => $after];
            }
        }
        if (array_key_exists('date', $updates)) {
            $before = Dates::date($activity->getDate());
            $after = Arguments::requiredDate($updates, 'date')->format('Y-m-d');
            if ($before !== $after) {
                $changes[] = ['field' => 'date', 'before' => $before, 'after' => $after];
            }
        }
        if (array_key_exists('hoursSpent', $updates)) {
            $before = $activity->getHoursSpent();
            $after = $updates['hoursSpent'];
            if ($before !== $after) {
                $changes[] = ['field' => 'hoursSpent', 'before' => $before, 'after' => $after];
            }
        }
        if (array_key_exists('details', $updates)) {
            $before = $activity->getDetails();
            $after = Arguments::optionalString($updates, 'details');
            if ($before !== $after) {
                $changes[] = ['field' => 'details', 'before' => $before, 'after' => $after];
            }
        }

        $this->jobActivityService->update($activity, $updates);
        $this->entityManager->flush();

        return new ToolResult(
            ['activity' => Payloads::activity($activity)],
            [new ActionDraft($this->name(), AiActionOperation::Update, 'job_activity', $activity->getId(), 'Updated a job activity on ' . Dates::date($activity->getDate()), $changes)],
        );
    }
}
