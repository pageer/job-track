<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Repository\JobRepository;

final class GetJobTool implements Tool
{
    public function __construct(
        private JobRepository $jobRepository,
    ) {
    }

    public function name(): string
    {
        return 'get_job';
    }

    public function description(): string
    {
        return 'Load one job with its application summary and latest notes.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'jobId' => ['type' => 'integer', 'minimum' => 1],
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

        $notes = [];
        foreach ($job->getNotes()->slice(0, 10) as $note) {
            $notes[] = [
                'id' => $note->getId(),
                'content' => $note->getContent(),
                'createdAt' => Dates::dateTime($note->getCreatedAt()),
            ];
        }

        return new ToolResult([
            'job' => Payloads::job($job),
            'notes' => $notes,
        ]);
    }
}
