<?php

declare(strict_types=1);

namespace App\Tests\Ai\Tool;

use App\Ai\Tool\CreateJobNoteTool;
use App\Ai\Tool\UpdateJobNoteTool;
use App\Entity\Job;
use App\Entity\JobNote;
use App\Entity\JobSearch;
use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Repository\JobNoteRepository;
use App\Repository\JobRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class JobNoteToolsTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        $this->user = new User();
        $this->setId($this->user, 1);
        $this->user->setEmail('user@example.com')->setName('User');
    }

    public function testCreateJobNoteAddsANoteToAnOwnedJob(): void
    {
        $job = $this->job(9, 'Backend Developer', 'FooCorp');
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->with(1, 9)->willReturn($job);

        $persisted = null;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (mixed $entity) use (&$persisted): void {
            $persisted = $entity;
        });
        $entityManager->expects($this->once())->method('flush');

        $tool = new CreateJobNoteTool($jobRepository, $entityManager);
        $result = $tool($this->user, ['jobId' => 9, 'content' => 'Got a rejection letter from FooCorp.']);

        $this->assertInstanceOf(JobNote::class, $persisted);
        $this->assertSame($job, $persisted->getJob());
        $this->assertSame('Got a rejection letter from FooCorp.', $persisted->getContent());
        $this->assertSame($persisted->getId(), $result->data['note']['id']);
        $this->assertSame(9, $result->data['note']['jobId']);

        $this->assertCount(1, $result->actions);
        $action = $result->actions[0];
        $this->assertSame('create_job_note', $action->toolName);
        $this->assertSame(AiActionOperation::Create, $action->operation);
        $this->assertSame('job_note', $action->entityType);
        $this->assertSame(9, $action->targetId, 'The audit link target must be the job, not the note.');
        $this->assertSame('content', $action->changes[0]['field']);
        $this->assertNull($action->changes[0]['before']);
    }

    public function testCreateJobNoteRejectsAnUnknownJob(): void
    {
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn(null);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $tool = new CreateJobNoteTool($jobRepository, $entityManager);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Job not found.');

        $tool($this->user, ['jobId' => 9, 'content' => 'x']);
    }

    public function testCreateJobNoteRejectsABlankNote(): void
    {
        $job = $this->job(9, 'Backend Developer', 'FooCorp');
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn($job);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $tool = new CreateJobNoteTool($jobRepository, $entityManager);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "content" argument is required.');

        $tool($this->user, ['jobId' => 9, 'content' => '   ']);
    }

    public function testUpdateJobNoteReplacesTheContent(): void
    {
        $job = $this->job(9, 'Backend Developer', 'FooCorp');
        $note = new JobNote();
        $this->setId($note, 4);
        $note->setJob($job)->setContent('Old text');

        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->with(1, 9)->willReturn($job);

        $noteRepository = $this->createMock(JobNoteRepository::class);
        $noteRepository->method('find')->with(4)->willReturn($note);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $tool = new UpdateJobNoteTool($jobRepository, $noteRepository, $entityManager);
        $result = $tool($this->user, ['jobId' => 9, 'noteId' => 4, 'content' => 'Rejection received today.']);

        $this->assertSame('Rejection received today.', $note->getContent());
        $this->assertSame(4, $result->data['note']['id']);

        $this->assertCount(1, $result->actions);
        $action = $result->actions[0];
        $this->assertSame('update_job_note', $action->toolName);
        $this->assertSame(AiActionOperation::Update, $action->operation);
        $this->assertSame('job_note', $action->entityType);
        $this->assertSame(9, $action->targetId);
        $this->assertSame('Old text', $action->changes[0]['before']);
        $this->assertSame('Rejection received today.', $action->changes[0]['after']);
    }

    public function testUpdateJobNoteRejectsANoteOnAnotherJob(): void
    {
        $job = $this->job(9, 'Backend Developer', 'FooCorp');
        $otherJob = $this->job(10, 'Other Role', 'BarCorp');
        $note = new JobNote();
        $this->setId($note, 4);
        $note->setJob($otherJob)->setContent('Old text');

        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn($job);

        $noteRepository = $this->createMock(JobNoteRepository::class);
        $noteRepository->method('find')->willReturn($note);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $tool = new UpdateJobNoteTool($jobRepository, $noteRepository, $entityManager);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Note not found.');

        $tool($this->user, ['jobId' => 9, 'noteId' => 4, 'content' => 'x']);
    }

    public function testUpdateJobNoteRejectsAnUnknownNote(): void
    {
        $job = $this->job(9, 'Backend Developer', 'FooCorp');
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn($job);

        $noteRepository = $this->createMock(JobNoteRepository::class);
        $noteRepository->method('find')->willReturn(null);

        $tool = new UpdateJobNoteTool($jobRepository, $noteRepository, $this->createMock(EntityManagerInterface::class));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Note not found.');

        $tool($this->user, ['jobId' => 9, 'noteId' => 4, 'content' => 'x']);
    }

    private function job(int $id, string $title, string $company): Job
    {
        $search = new JobSearch();
        $search->setUser($this->user)->setName('Search');

        $job = new Job();
        $this->setId($job, $id);
        $job->setJobSearch($search)
            ->setTitle($title)
            ->setCompany($company);

        return $job;
    }

    private function setId(object $entity, int $id): void
    {
        $property = new ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
