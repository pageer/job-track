<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Repository\JobNoteRepository;
use App\Repository\JobRepository;
use Doctrine\ORM\EntityManagerInterface;

final class UpdateJobNoteTool implements Tool
{
    public function __construct(
        private JobRepository $jobRepository,
        private JobNoteRepository $jobNoteRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function name(): string
    {
        return 'update_job_note';
    }

    public function description(): string
    {
        return 'Replace the text of an existing note on a specific job.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'jobId' => ['type' => 'integer', 'minimum' => 1],
                'noteId' => ['type' => 'integer', 'minimum' => 1],
                'content' => ['type' => 'string', 'description' => 'The new note text.'],
            ],
            'required' => ['jobId', 'noteId', 'content'],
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

        $note = $this->jobNoteRepository->find(Arguments::requiredInt($args, 'noteId'));
        if (null === $note || $note->getJob()?->getId() !== $job->getId()) {
            throw new \InvalidArgumentException('Note not found.');
        }

        $before = $note->getContent();
        $after = Arguments::requiredString($args, 'content');

        $note->setContent($after);
        $this->entityManager->flush();

        return new ToolResult(
            ['note' => Payloads::jobNote($note)],
            [new ActionDraft(
                $this->name(),
                AiActionOperation::Update,
                'job_note',
                $note->getId(),
                sprintf('Updated a note on job %s at %s', $job->getTitle(), $job->getCompany()),
                [['field' => 'content', 'before' => $before, 'after' => $after]],
                $job->getId(),
            )],
        );
    }
}
