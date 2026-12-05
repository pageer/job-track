<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\Job;
use App\Entity\User;
use App\Enum\JobStatus;
use App\Repository\JobRepository;

final class SearchJobsTool implements Tool
{
    public function __construct(
        private JobRepository $jobRepository,
    ) {
    }

    public function name(): string
    {
        return 'search_jobs';
    }

    public function description(): string
    {
        return 'Search the signed-in user\'s jobs by title, company and/or status.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'description' => 'Optional text to match against the job title.'],
                'company' => ['type' => 'string', 'description' => 'Optional text to match against the company name.'],
                'status' => ['type' => 'string', 'enum' => JobStatus::values()],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
            ],
            'additionalProperties' => false,
        ];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        $status = null;
        $statusValue = Arguments::optionalString($args, 'status');
        if (null !== $statusValue) {
            $status = JobStatus::tryFrom($statusValue);
            if (null === $status) {
                throw new \InvalidArgumentException(sprintf('Invalid status. Allowed values: %s.', implode(', ', JobStatus::values())));
            }
        }

        $jobs = $this->jobRepository->searchForUser(
            (int) $user->getId(),
            Arguments::optionalString($args, 'query'),
            Arguments::optionalString($args, 'company'),
            $status,
            Arguments::limit($args),
        );

        return new ToolResult([
            'jobs' => array_map(static fn (Job $job): array => [
                'id' => $job->getId(),
                'title' => $job->getTitle(),
                'company' => $job->getCompany(),
                'status' => $job->getStatus()?->value,
                'jobSearchId' => $job->getJobSearchId(),
                'actionDate' => Dates::date($job->getActionDate()),
            ], $jobs),
        ]);
    }
}
