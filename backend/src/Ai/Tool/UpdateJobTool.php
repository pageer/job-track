<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Enum\JobStatus;
use App\Repository\JobRepository;
use App\Service\JobService;
use Doctrine\ORM\EntityManagerInterface;

final class UpdateJobTool implements Tool
{
    public function __construct(
        private JobService $jobService,
        private JobRepository $jobRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'update_job';
    }

    public function description(): string
    {
        return 'Update an existing job. Only supplied fields change; use this for job status changes such as marking a rejection.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'jobId' => ['type' => 'integer', 'minimum' => 1],
                'title' => ['type' => 'string'],
                'company' => ['type' => 'string'],
                'status' => ['type' => 'string', 'enum' => JobStatus::values()],
                'descriptionUrl' => ['type' => 'string'],
            ],
            'required' => ['jobId'],
            'additionalProperties' => false,
        ];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        $job = $this->jobRepository->findOneForUser(
            (int) $user->getId(),
            Arguments::requiredInt($args, 'jobId'),
        );
        if (null === $job) {
            throw new \InvalidArgumentException('Job not found.');
        }

        $updates = Arguments::allowlist($args, ['title', 'company', 'status', 'descriptionUrl']);
        if ([] === $updates) {
            throw new \InvalidArgumentException('At least one field must be supplied.');
        }

        $changes = [];
        foreach (['title', 'descriptionUrl'] as $field) {
            if (array_key_exists($field, $updates)) {
                $before = 'title' === $field ? $job->getTitle() : $job->getDescriptionUrl();
                $after = Arguments::optionalString($updates, $field);
                if ($before !== $after) {
                    $changes[] = ['field' => $field, 'before' => $before, 'after' => $after];
                }
            }
        }

        if (array_key_exists('company', $updates)) {
            $before = $job->getCompany();
            $after = Arguments::optionalString($updates, 'company');
            if ($before !== $after) {
                $changes[] = ['field' => 'company', 'before' => $before, 'after' => $after];
            }
        }

        if (array_key_exists('status', $updates)) {
            $before = $job->getStatus()?->value;
            $after = Arguments::optionalString($updates, 'status');
            if ($before !== $after) {
                $changes[] = ['field' => 'status', 'before' => $before, 'after' => $after];
            }
        }

        $this->jobService->update($job, $user, $updates);
        $this->entityManager->flush();

        return new ToolResult(
            ['job' => Payloads::job($job)],
            [new ActionDraft($this->name(), AiActionOperation::Update, 'job', $job->getId(), \sprintf('Updated job %s at %s', $job->getTitle(), $job->getCompany()), $changes)],
        );
    }
}
