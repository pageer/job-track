<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Repository\CompanyRepository;

final class CompanyRepositoryTest extends RepositoryTestCase
{
    public function testFindByUserReturnsOwnedCompaniesOrderedByName(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com', 'Other');
        $this->createCompany($user, 'Zeta Inc');
        $this->createCompany($user, 'Alpha LLC');
        $this->createCompany($other, 'Other Co');

        $result = (new CompanyRepository($this->registry))->findByUser((int) $user->getId());

        $this->assertCount(2, $result);
        $this->assertSame('Alpha LLC', $result[0]->getName());
        $this->assertSame('Zeta Inc', $result[1]->getName());
    }

    public function testFindOneForUserReturnsAnOwnedCompany(): void
    {
        $user = $this->createUser();
        $company = $this->createCompany($user, 'Acme Corp');

        $result = (new CompanyRepository($this->registry))->findOneForUser((int) $user->getId(), (int) $company->getId());

        $this->assertSame($company->getId(), $result?->getId());
    }

    public function testFindOneForUserReturnsNullForAnotherUsersCompany(): void
    {
        $owner = $this->createUser('owner@example.com', 'Owner');
        $other = $this->createUser('other@example.com', 'Other');
        $company = $this->createCompany($owner, 'Acme Corp');

        $result = (new CompanyRepository($this->registry))->findOneForUser((int) $other->getId(), (int) $company->getId());

        $this->assertNull($result);
    }

    public function testSearchForUserMatchesNameCaseInsensitively(): void
    {
        $user = $this->createUser();
        $this->createCompany($user, 'Acme Corp');
        $this->createCompany($user, 'Other Inc');

        $repository = new CompanyRepository($this->registry);

        $matched = $repository->searchForUser((int) $user->getId(), 'ACME', 10);
        $this->assertCount(1, $matched);
        $this->assertSame('Acme Corp', $matched[0]->getName());

        $all = $repository->searchForUser((int) $user->getId(), null, 10);
        $this->assertCount(2, $all);

        $blank = $repository->searchForUser((int) $user->getId(), '   ', 10);
        $this->assertCount(2, $blank);

        $limited = $repository->searchForUser((int) $user->getId(), null, 1);
        $this->assertCount(1, $limited);
    }

    public function testFindByNameForUserIsCaseInsensitiveAndScoped(): void
    {
        $owner = $this->createUser('owner@example.com', 'Owner');
        $other = $this->createUser('other@example.com', 'Other');
        $company = $this->createCompany($owner, 'Acme Corp');
        $this->createCompany($other, 'Acme Corp');

        $repository = new CompanyRepository($this->registry);

        $result = $repository->findByNameForUser('ACME CORP', (int) $owner->getId());

        $this->assertSame($company->getId(), $result?->getId());
        $this->assertNull($repository->findByNameForUser('Missing Co', (int) $owner->getId()));
    }
}
