<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Repository\ContactRepository;

final class ContactRepositoryTest extends RepositoryTestCase
{
    public function testFindByInterviewReturnsContactsForThatInterview(): void
    {
        $user = $this->createUser();
        $person = $this->createPerson($user, 'Jane Doe');
        $otherPerson = $this->createPerson($user, 'Bob Brown', null, 'bob@example.com');
        $search = $this->createJobSearch($user);
        $job = $this->createJob($search);
        $application = $this->createApplication($job);
        $interview = $this->createInterview($application);
        $otherInterview = $this->createInterview($application, '2026-11-08 10:00:00');
        $contact = $this->createContact($person, '2026-11-07', 'Intro call', $interview);
        $this->createContact($otherPerson, '2026-11-07', 'Other call', $otherInterview);

        $result = (new ContactRepository($this->registry))->findByInterview((int) $interview->getId());

        $this->assertCount(1, $result);
        $this->assertSame($contact->getId(), $result[0]->getId());
    }

    public function testFindOneForPersonReturnsAContactOfThatPerson(): void
    {
        $user = $this->createUser();
        $person = $this->createPerson($user, 'Jane Doe');
        $otherPerson = $this->createPerson($user, 'Bob Brown', null, 'bob@example.com');
        $contact = $this->createContact($person);

        $repository = new ContactRepository($this->registry);

        $result = $repository->findOneForPerson((int) $person->getId(), (int) $contact->getId());
        $this->assertSame($contact->getId(), $result?->getId());

        $this->assertNull($repository->findOneForPerson((int) $otherPerson->getId(), (int) $contact->getId()));
    }

    public function testFindForPersonAndDateMatchesDescription(): void
    {
        $user = $this->createUser();
        $person = $this->createPerson($user, 'Jane Doe');
        $contact = $this->createContact($person, '2026-11-06', 'Intro call');

        $result = (new ContactRepository($this->registry))->findForPersonAndDate(
            (int) $person->getId(),
            new \DateTimeImmutable('2026-11-06'),
            'Intro call',
        );

        $this->assertSame($contact->getId(), $result?->getId());
    }

    public function testFindForPersonAndDateMatchesNullDescription(): void
    {
        $user = $this->createUser();
        $person = $this->createPerson($user, 'Jane Doe');
        $contact = $this->createContact($person, '2026-11-06', null);

        $result = (new ContactRepository($this->registry))->findForPersonAndDate(
            (int) $person->getId(),
            new \DateTimeImmutable('2026-11-06'),
            null,
        );

        $this->assertSame($contact->getId(), $result?->getId());
        $this->assertNull((new ContactRepository($this->registry))->findForPersonAndDate(
            (int) $person->getId(),
            new \DateTimeImmutable('2026-11-07'),
            null,
        ));
    }
}
