<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Repository\JobActivityRepository;

final class JobActivityRepositoryTest extends RepositoryTestCase
{
    public function testFindByUserReturnsOwnedActivitiesNewestFirst(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com', 'Other');
        $older = $this->createJobActivity($user, 'Older activity', '2026-11-01');
        $newer = $this->createJobActivity($user, 'Newer activity', '2026-11-06');
        $this->createJobActivity($other, 'Someone elses activity', '2026-11-07');

        $result = (new JobActivityRepository($this->registry))->findByUser((int) $user->getId());

        $this->assertCount(2, $result);
        $this->assertSame($newer->getId(), $result[0]->getId());
        $this->assertSame($older->getId(), $result[1]->getId());
    }

    public function testFindOneForUserReturnsAnOwnedActivity(): void
    {
        $user = $this->createUser();
        $activity = $this->createJobActivity($user);

        $result = (new JobActivityRepository($this->registry))->findOneForUser((int) $user->getId(), (int) $activity->getId());

        $this->assertSame($activity->getId(), $result?->getId());
    }

    public function testFindOneForUserReturnsNullForAnotherUsersActivity(): void
    {
        $owner = $this->createUser('owner@example.com', 'Owner');
        $other = $this->createUser('other@example.com', 'Other');
        $activity = $this->createJobActivity($owner);

        $result = (new JobActivityRepository($this->registry))->findOneForUser((int) $other->getId(), (int) $activity->getId());

        $this->assertNull($result);
    }

    public function testSearchForUserFiltersByDateRange(): void
    {
        $user = $this->createUser();
        $this->createJobActivity($user, 'Early activity', '2026-10-01');
        $this->createJobActivity($user, 'Middle activity', '2026-11-01');
        $this->createJobActivity($user, 'Late activity', '2026-12-01');

        $repository = new JobActivityRepository($this->registry);

        $all = $repository->searchForUser((int) $user->getId(), null, null, 10);
        $this->assertCount(3, $all);

        $from = $repository->searchForUser(
            (int) $user->getId(),
            new \DateTimeImmutable('2026-11-01'),
            null,
            10,
        );
        $this->assertCount(2, $from);

        $to = $repository->searchForUser(
            (int) $user->getId(),
            null,
            new \DateTimeImmutable('2026-11-01'),
            10,
        );
        $this->assertCount(2, $to);

        $range = $repository->searchForUser(
            (int) $user->getId(),
            new \DateTimeImmutable('2026-11-01'),
            new \DateTimeImmutable('2026-11-30'),
            10,
        );
        $this->assertCount(1, $range);
        $this->assertSame('Middle activity', $range[0]->getDescription());

        $limited = $repository->searchForUser((int) $user->getId(), null, null, 2);
        $this->assertCount(2, $limited);
    }
}
