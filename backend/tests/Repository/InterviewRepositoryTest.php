<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Interview;
use App\Repository\InterviewRepository;

final class InterviewRepositoryTest extends RepositoryTestCase
{
    public function testFindAllWithJobJoinsTheApplicationAndJobGraph(): void
    {
        $user = $this->createUser('owner@example.com', 'Owner');
        $search = $this->createJobSearch($user, 'Search');
        $job = $this->createJob($search, 'Engineer');
        $application = $this->createApplication($job);
        $interview = $this->createInterview($application);

        $repository = new InterviewRepository($this->registry);
        $interviews = $repository->findAllWithJob();

        $this->assertSame([$interview], $interviews);
        $this->assertContainsOnlyInstancesOf(Interview::class, $interviews);
        $this->assertSame($application, $interviews[0]->getApplication());
    }
}
