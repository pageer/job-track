<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\JobNote;
use App\Entity\User;
use App\Repository\JobNoteRepository;

final class JobNoteRepositoryTest extends RepositoryTestCase
{
    public function testFindReturnsANoteForItsOwningUser(): void
    {
        $user = $this->createUser();
        $search = $this->createJobSearch($user);
        $job = $this->createJob($search);
        $note = new JobNote();
        $note->setJob($job)->setContent('Rejection received.');
        $this->persistAndFlush($note);

        $repository = new JobNoteRepository($this->registry);

        $found = $repository->find((int) $note->getId());
        $this->assertNotNull($found);
        $this->assertSame('Rejection received.', $found->getContent());
        $this->assertSame($user->getId(), $found->getJob()?->getJobSearch()?->getUser()?->getId());
    }
}
