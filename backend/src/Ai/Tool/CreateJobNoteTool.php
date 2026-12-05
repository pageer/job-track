<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\JobNote;
use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Repository\JobRepository;
use Doctrine\ORM\EntityManagerInterface;

final class CreateJobNoteTool implements Tool
{
    public function __construct(
        private JobRepository $jobRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'create_job_note';
    }

    public function description(): string
    {
        return 'Add a note to one specific job, e.g. a rejection letter or a recruiter conversation.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'jobId' => ['type' => 'integer', 'minimum' => 1],
                'content' => ['type' => 'string', 'description' => 'The note text.'],
            ],
            'required' => ['jobId', 'content'],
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

        $content = Arguments::requiredString($args, 'content');

        $note = new JobNote();
        $note->setJob($job);
        $note->setContent($content);
        $this->entityManager->persist($note);
        $this->entityManager->flush();

        return new ToolResult(
            ['note' => Payloads::jobNote($note)],
            [new ActionDraft(
                $this->name(),
                AiActionOperation::Create,
                'job_note',
                $note->getId(),
                sprintf('Added a note to job %s at %s', $job->getTitle(), $job->getCompany()),
                [['field' => 'content', 'before' => null, 'after' => $content]],
                $job->getId(),
            )],
        );
    }
}
