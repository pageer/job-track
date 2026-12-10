<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Repository\ApplicationRepository;

final class ApplicationRepositoryTest extends RepositoryTestCase
{
    public function testCountForUserCountsOnlyOwnedApplications(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com', 'Other');
        $search = $this->createJobSearch($user);
        $otherSearch = $this->createJobSearch($other);
        $this->createApplication($this->createJob($search, 'Engineer'));
        $this->createApplication($this->createJob($search, 'Designer'));
        $this->createApplication($this->createJob($otherSearch, 'Someone elses role'));

        $repository = new ApplicationRepository($this->registry);

        $this->assertSame(2, $repository->countForUser((int) $user->getId()));
        $this->assertSame(1, $repository->countForUser((int) $other->getId()));
    }

    public function testCountWithInterviewForUserCountsDistinctApplicationsWithInterviews(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com', 'Other');
        $search = $this->createJobSearch($user);
        $withInterviews = $this->createApplication($this->createJob($search, 'Engineer'));
        $withoutInterviews = $this->createApplication($this->createJob($search, 'Designer'));
        $this->createInterview($withInterviews);
        $this->createInterview($withInterviews, '2026-11-08 10:00:00');
        $this->assertNotNull($withoutInterviews->getId());

        $otherSearch = $this->createJobSearch($other);
        $otherApplication = $this->createApplication($this->createJob($otherSearch, 'Someone elses role'));
        $this->createInterview($otherApplication);

        $repository = new ApplicationRepository($this->registry);

        $this->assertSame(1, $repository->countWithInterviewForUser((int) $user->getId()));
        $this->assertSame(1, $repository->countWithInterviewForUser((int) $other->getId()));
    }
}
