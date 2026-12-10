<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\JobSearch;
use App\Repository\JobSearchRepository;

final class JobSearchRepositoryTest extends RepositoryTestCase
{
    public function testFindByUserScopesToTheOwnerAndOrdersByStartDate(): void
    {
        $user = $this->createUser('owner@example.com', 'Owner');
        $other = $this->createUser('other@example.com', 'Other');

        $older = $this->createJobSearch($user, 'Older search');
        $this->setDateTime($older, 'startDate', '2026-01-01');

        $newer = $this->createJobSearch($user, 'Newer search');
        $this->setDateTime($newer, 'startDate', '2026-03-01');

        $this->createJobSearch($other, 'Someone elses search');

        $repository = new JobSearchRepository($this->registry);
        $searches = $repository->findByUser((int) $user->getId());

        $this->assertSame([$newer, $older], $searches);
        $this->assertContainsOnlyInstancesOf(JobSearch::class, $searches);
    }
}
