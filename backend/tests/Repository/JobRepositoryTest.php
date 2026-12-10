<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Enum\JobStatus;
use App\Repository\JobRepository;

final class JobRepositoryTest extends RepositoryTestCase
{
    public function testFindByJobSearchReturnsOnlyJobsOfThatSearch(): void
    {
        $user = $this->createUser();
        $search = $this->createJobSearch($user, 'First search');
        $otherSearch = $this->createJobSearch($user, 'Second search');
        $job = $this->createJob($search, 'Engineer');
        $this->createJob($otherSearch, 'Designer');
        $this->setDateTime($job, 'createdAt', '2026-11-06 10:00:00');

        $result = (new JobRepository($this->registry))->findByJobSearch((int) $search->getId());

        $this->assertCount(1, $result);
        $this->assertSame($job->getId(), $result[0]->getId());
    }

    public function testFindAllWithSearchReturnsEveryJob(): void
    {
        $user = $this->createUser();
        $search = $this->createJobSearch($user);
        $this->createJob($search, 'Engineer');
        $this->createJob($search, 'Designer');

        $result = (new JobRepository($this->registry))->findAllWithSearch();

        $this->assertCount(2, $result);
    }

    public function testFindOneForUserReturnsAnOwnedJob(): void
    {
        $user = $this->createUser();
        $search = $this->createJobSearch($user);
        $job = $this->createJob($search, 'Engineer');

        $result = (new JobRepository($this->registry))->findOneForUser((int) $user->getId(), (int) $job->getId());

        $this->assertSame($job->getId(), $result?->getId());
    }

    public function testFindOneForUserReturnsNullForAnotherUsersJob(): void
    {
        $owner = $this->createUser('owner@example.com', 'Owner');
        $other = $this->createUser('other@example.com', 'Other');
        $search = $this->createJobSearch($owner);
        $job = $this->createJob($search, 'Engineer');

        $result = (new JobRepository($this->registry))->findOneForUser((int) $other->getId(), (int) $job->getId());

        $this->assertNull($result);
    }

    public function testSearchForUserWithoutFiltersReturnsOwnedJobsNewestFirst(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com', 'Other');
        $search = $this->createJobSearch($user);
        $otherSearch = $this->createJobSearch($other);
        $older = $this->createJob($search, 'Older role');
        $this->setDateTime($older, 'createdAt', '2026-11-01 10:00:00');
        $newer = $this->createJob($search, 'Newer role');
        $this->setDateTime($newer, 'createdAt', '2026-11-06 10:00:00');
        $this->createJob($otherSearch, 'Someone elses role');

        $result = (new JobRepository($this->registry))->searchForUser(
            (int) $user->getId(),
            null,
            null,
            null,
            10,
        );

        $this->assertCount(2, $result);
        $this->assertSame($newer->getId(), $result[0]->getId());
        $this->assertSame($older->getId(), $result[1]->getId());
    }

    public function testSearchForUserMatchesTitleCompanyAndStatus(): void
    {
        $user = $this->createUser();
        $search = $this->createJobSearch($user);
        $matching = $this->createJob($search, 'Backend Engineer', 'Acme Corp', JobStatus::Applied);
        $this->createJob($search, 'Frontend Engineer', 'Acme Corp', JobStatus::Investigating);
        $this->createJob($search, 'Backend Engineer', 'Other Inc', JobStatus::Applied);

        $repository = new JobRepository($this->registry);

        $byTitle = $repository->searchForUser((int) $user->getId(), 'backend', null, null, 10);
        $this->assertCount(2, $byTitle);

        $byCompany = $repository->searchForUser((int) $user->getId(), null, 'ACME', null, 10);
        $this->assertCount(2, $byCompany);

        $byStatus = $repository->searchForUser((int) $user->getId(), null, null, JobStatus::Investigating, 10);
        $this->assertCount(1, $byStatus);
        $this->assertSame('Frontend Engineer', $byStatus[0]->getTitle());

        $combined = $repository->searchForUser(
            (int) $user->getId(),
            'backend',
            'acme',
            JobStatus::Applied,
            10,
        );
        $this->assertCount(1, $combined);
        $this->assertSame($matching->getId(), $combined[0]->getId());
    }

    public function testSearchForUserTreatsBlankFiltersAsAbsentAndClampsTheLimit(): void
    {
        $user = $this->createUser();
        $search = $this->createJobSearch($user);
        $this->createJob($search, 'Engineer');
        $this->createJob($search, 'Designer');

        $repository = new JobRepository($this->registry);

        $blank = $repository->searchForUser((int) $user->getId(), '   ', '', null, 10);
        $this->assertCount(2, $blank);

        $limited = $repository->searchForUser((int) $user->getId(), null, null, null, 1);
        $this->assertCount(1, $limited);

        $clampedLow = $repository->searchForUser((int) $user->getId(), null, null, null, 0);
        $this->assertCount(1, $clampedLow);
    }
}
