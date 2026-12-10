<?php

declare(strict_types=1);

namespace App\Tests\Ai\Tool;

use App\Ai\Tool\UpdateJobTool;
use App\Entity\Job;
use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Enum\JobStatus;
use App\Repository\CompanyRepository;
use App\Repository\JobRepository;
use App\Service\CompanyResolver;
use App\Service\JobService;
use App\Tests\EntityFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class UpdateJobToolTest extends TestCase
{
    use EntityFactoryTrait;

    private User $user;

    protected function setUp(): void
    {
        $this->user = $this->makeUser(1);
    }

    public function testUpdateJobChangesStatusAndAudits(): void
    {
        $job = $this->makeJob(9, 'Backend Developer', 'FooCorp');
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->with(1, 9)->willReturn($job);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $tool = new UpdateJobTool(
            $this->jobService($this->createMock(CompanyRepository::class), $entityManager),
            $jobRepository,
            $entityManager,
        );

        $result = $tool($this->user, ['jobId' => 9, 'status' => 'rejected']);

        $this->assertSame(JobStatus::Rejected, $job->getStatus());
        $this->assertSame('rejected', $result->data['job']['status']);
        $this->assertCount(1, $result->actions);
        $action = $result->actions[0];
        $this->assertSame('update_job', $action->toolName);
        $this->assertSame(AiActionOperation::Update, $action->operation);
        $this->assertSame('job', $action->entityType);
        $this->assertSame(9, $action->entityId);
        $this->assertSame('status', $action->changes[0]['field']);
        $this->assertSame('investigating', $action->changes[0]['before']);
        $this->assertSame('rejected', $action->changes[0]['after']);
    }

    public function testUpdateJobKeepsUnsuppliedFieldsUntouched(): void
    {
        $job = $this->makeJob(9, 'Backend Developer', 'FooCorp');
        $job->setDescriptionUrl('https://example.com/job');
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn($job);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $tool = new UpdateJobTool(
            $this->jobService($this->createMock(CompanyRepository::class), $entityManager),
            $jobRepository,
            $entityManager,
        );

        $result = $tool($this->user, ['jobId' => 9, 'status' => 'rejected']);

        $this->assertSame('Backend Developer', $job->getTitle());
        $this->assertSame('FooCorp', $job->getCompany());
        $this->assertSame('https://example.com/job', $job->getDescriptionUrl());
        $this->assertSame(9, $result->data['job']['id']);
        $this->assertCount(1, $result->actions);
    }

    public function testUpdateJobRejectsAnUnknownJob(): void
    {
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn(null);

        $tool = new UpdateJobTool(
            $this->jobService($this->createMock(CompanyRepository::class), $this->createMock(EntityManagerInterface::class)),
            $jobRepository,
            $this->createMock(EntityManagerInterface::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Job not found.');

        $tool($this->user, ['jobId' => 9, 'status' => 'rejected']);
    }

    public function testUpdateJobRejectsAnInvalidStatus(): void
    {
        $job = $this->makeJob(9, 'Backend Developer', 'FooCorp');
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn($job);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $tool = new UpdateJobTool(
            $this->jobService($this->createMock(CompanyRepository::class), $entityManager),
            $jobRepository,
            $entityManager,
        );

        $this->expectException(\App\Exception\DomainValidationException::class);
        $this->expectExceptionMessage('Invalid status.');

        $tool($this->user, ['jobId' => 9, 'status' => 'gone']);
    }

    public function testUpdateJobRelinksTheCompanyWhenChanged(): void
    {
        $job = $this->makeJob(9, 'Backend Developer', 'FooCorp');
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn($job);

        $company = $this->makeCompany(7, 'BarCorp', $this->user);

        $companyRepository = $this->createMock(CompanyRepository::class);
        $companyRepository->method('findByNameForUser')->willReturn($company);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $tool = new UpdateJobTool(
            $this->jobService($companyRepository, $entityManager),
            $jobRepository,
            $entityManager,
        );

        $result = $tool($this->user, ['jobId' => 9, 'company' => 'BarCorp']);

        $this->assertSame('BarCorp', $job->getCompany());
        $this->assertSame($company, $job->getCompanyRef());
        $this->assertCount(1, $result->actions);
        $this->assertSame('company', $result->actions[0]->changes[0]['field']);
    }

    public function testUpdateJobRejectsADangerousUrl(): void
    {
        $job = $this->makeJob(9, 'Backend Developer', 'FooCorp');
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn($job);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $tool = new UpdateJobTool(
            $this->jobService($this->createMock(CompanyRepository::class), $entityManager),
            $jobRepository,
            $entityManager,
        );

        $this->expectException(\App\Exception\DomainValidationException::class);
        $this->expectExceptionMessage('The URL must start with http:// or https://.');

        $tool($this->user, ['jobId' => 9, 'descriptionUrl' => 'javascript:alert(1)']);
    }

    public function testUpdateJobRejectsABlankCompany(): void
    {
        $job = $this->makeJob(9, 'Backend Developer', 'FooCorp');
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn($job);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $tool = new UpdateJobTool(
            $this->jobService($this->createMock(CompanyRepository::class), $entityManager),
            $jobRepository,
            $entityManager,
        );

        $this->expectException(\App\Exception\DomainValidationException::class);
        $this->expectExceptionMessage('A company is required.');

        $tool($this->user, ['jobId' => 9, 'company' => '   ']);
    }

    public function testUpdateJobRequiresAtLeastOneField(): void
    {
        $job = $this->makeJob(9, 'Backend Developer', 'FooCorp');
        $jobRepository = $this->createMock(JobRepository::class);
        $jobRepository->method('findOneForUser')->willReturn($job);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $tool = new UpdateJobTool(
            $this->jobService($this->createMock(CompanyRepository::class), $entityManager),
            $jobRepository,
            $entityManager,
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('At least one field must be supplied.');

        $tool($this->user, ['jobId' => 9]);
    }

    private function jobService(CompanyRepository $companyRepository, EntityManagerInterface $entityManager): JobService
    {
        return new JobService(new CompanyResolver($companyRepository, $entityManager));
    }
}
