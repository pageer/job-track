<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Accomplishment;
use App\Entity\User;
use App\Repository\AccomplishmentRepository;

final class AccomplishmentRepositoryTest extends RepositoryTestCase
{
    public function testFindByUserReturnsOnlyThatUsersAccomplishmentsNewestFirst(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com', 'Other');

        $this->createAccomplishment($user, '2026-01-15', 'Older for user');
        $newest = $this->createAccomplishment($user, '2026-06-01', 'Newest for user');
        $this->createAccomplishment($other, '2026-12-01', 'Someone else');

        $repository = new AccomplishmentRepository($this->registry);

        $found = $repository->findByUser((int) $user->getId());
        $this->assertCount(2, $found);
        $this->assertSame('Newest for user', $found[0]->getDescription());
        $this->assertSame('Older for user', $found[1]->getDescription());
        $this->assertSame($newest->getDate(), $found[0]->getDate());
    }

    private function createAccomplishment(User $user, string $date, string $description): Accomplishment
    {
        $accomplishment = new Accomplishment();
        $accomplishment->setUser($user)
            ->setDate(new \DateTimeImmutable($date))
            ->setCompany('Acme')
            ->setDescription($description);
        $this->persistAndFlush($accomplishment);

        return $accomplishment;
    }
}
