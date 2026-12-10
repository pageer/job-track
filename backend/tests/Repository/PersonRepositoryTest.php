<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Repository\PersonRepository;

final class PersonRepositoryTest extends RepositoryTestCase
{
    public function testFindByUserReturnsOwnedPeopleOrderedByName(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com', 'Other');
        $this->createPerson($user, 'Zoe Zimmerman');
        $this->createPerson($user, 'Alice Anderson');
        $this->createPerson($other, 'Bob Brown');

        $result = (new PersonRepository($this->registry))->findByUser((int) $user->getId());

        $this->assertCount(2, $result);
        $this->assertSame('Alice Anderson', $result[0]->getName());
        $this->assertSame('Zoe Zimmerman', $result[1]->getName());
    }

    public function testFindOneForUserReturnsAnOwnedPerson(): void
    {
        $user = $this->createUser();
        $person = $this->createPerson($user, 'Jane Doe');

        $result = (new PersonRepository($this->registry))->findOneForUser((int) $user->getId(), (int) $person->getId());

        $this->assertSame($person->getId(), $result?->getId());
    }

    public function testFindOneForUserReturnsNullForAnotherUsersPerson(): void
    {
        $owner = $this->createUser('owner@example.com', 'Owner');
        $other = $this->createUser('other@example.com', 'Other');
        $person = $this->createPerson($owner, 'Jane Doe');

        $result = (new PersonRepository($this->registry))->findOneForUser((int) $other->getId(), (int) $person->getId());

        $this->assertNull($result);
    }

    public function testSearchForUserMatchesNameEmailAndCompany(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany($user, 'Acme Corp');
        $jane = $this->createPerson($user, 'Jane Doe', $company, 'jane@acme.example');
        $this->createPerson($user, 'Bob Brown', null, 'bob@other.example');

        $repository = new PersonRepository($this->registry);

        $byName = $repository->searchForUser((int) $user->getId(), 'jane', 10);
        $this->assertCount(1, $byName);
        $this->assertSame($jane->getId(), $byName[0]->getId());

        $byEmail = $repository->searchForUser((int) $user->getId(), 'BOB@OTHER', 10);
        $this->assertCount(1, $byEmail);
        $this->assertSame('Bob Brown', $byEmail[0]->getName());

        $byCompany = $repository->searchForUser((int) $user->getId(), 'acme corp', 10);
        $this->assertCount(1, $byCompany);
        $this->assertSame($jane->getId(), $byCompany[0]->getId());

        $noQuery = $repository->searchForUser((int) $user->getId(), null, 10);
        $this->assertCount(2, $noQuery);

        $blankQuery = $repository->searchForUser((int) $user->getId(), '   ', 10);
        $this->assertCount(2, $blankQuery);

        $limited = $repository->searchForUser((int) $user->getId(), null, 1);
        $this->assertCount(1, $limited);
    }

    public function testFindByNameAndCompanyWithoutACompany(): void
    {
        $user = $this->createUser();
        $person = $this->createPerson($user, 'Jane Doe', null);
        $company = $this->createCompany($user, 'Acme Corp');
        $this->createPerson($user, 'Jane Doe', $company, 'jane@acme.example');

        $repository = new PersonRepository($this->registry);

        $result = $repository->findByNameAndCompany((int) $user->getId(), 'Jane Doe', null);

        $this->assertSame($person->getId(), $result?->getId());
    }

    public function testFindByNameAndCompanyWithACompany(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany($user, 'Acme Corp');
        $person = $this->createPerson($user, 'Jane Doe', $company);

        $repository = new PersonRepository($this->registry);

        $result = $repository->findByNameAndCompany((int) $user->getId(), 'Jane Doe', (int) $company->getId());

        $this->assertSame($person->getId(), $result?->getId());
        $this->assertNull($repository->findByNameAndCompany((int) $user->getId(), 'Nobody', (int) $company->getId()));
    }
}
