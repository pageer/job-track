<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Company;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Repository\CompanyRepository;
use App\Service\CompanyResolver;
use App\Tests\EntityFactoryTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class CompanyResolverTest extends TestCase
{
    use EntityFactoryTrait;

    private User $user;

    protected function setUp(): void
    {
        $this->user = $this->makeUser(1);
    }

    public function testResolveReturnsAnOwnedCompanyById(): void
    {
        $company = $this->makeCompany(3, user: $this->user);

        $repository = $this->createMock(CompanyRepository::class);
        $repository->method('findOneForUser')->with(1, 3)->willReturn($company);

        $resolver = new CompanyResolver($repository, $this->createMock(EntityManagerInterface::class));

        $this->assertSame($company, $resolver->resolve(['companyId' => 3], $this->user));
    }

    public function testResolveRejectsACompanyOwnedByAnotherUser(): void
    {
        $other = $this->makeUser(2);
        $this->makeCompany(3, user: $other);

        $repository = $this->createMock(CompanyRepository::class);
        $repository->method('findOneForUser')->with(1, 3)->willReturn(null);

        $resolver = new CompanyResolver($repository, $this->createMock(EntityManagerInterface::class));

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('Company not found.');

        $resolver->resolve(['companyId' => 3], $this->user);
    }

    public function testResolveReturnsAnExistingCompanyByName(): void
    {
        $company = $this->makeCompany(3, 'Acme Inc', $this->user);

        $repository = $this->createMock(CompanyRepository::class);
        $repository->method('findByNameForUser')->with('Acme Inc', 1)->willReturn($company);

        $resolver = new CompanyResolver($repository, $this->createMock(EntityManagerInterface::class));

        $resolution = $resolver->resolve(['companyName' => '  Acme Inc  '], $this->user);

        $this->assertSame($company, $resolution);
    }

    public function testResolveCreatesAMissingCompanyByName(): void
    {
        $persisted = null;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())
            ->method('persist')
            ->willReturnCallback(function (mixed $entity) use (&$persisted): void {
                $persisted = $entity;
            });

        $repository = $this->createMock(CompanyRepository::class);
        $repository->method('findByNameForUser')->willReturn(null);

        $resolver = new CompanyResolver($repository, $entityManager);

        $resolution = $resolver->resolve(['companyName' => 'Globex'], $this->user);

        $this->assertInstanceOf(Company::class, $persisted);
        $this->assertSame('Globex', $persisted->getName());
        $this->assertSame($this->user, $persisted->getUser());
        $this->assertSame($persisted, $resolution);
    }

    public function testResolveReturnsNullWhenNoCompanyIsSupplied(): void
    {
        $repository = $this->createMock(CompanyRepository::class);
        $repository->expects($this->never())->method('findOneForUser');
        $repository->expects($this->never())->method('findByNameForUser');

        $resolver = new CompanyResolver($repository, $this->createMock(EntityManagerInterface::class));

        $this->assertNull($resolver->resolve([], $this->user));
    }

    public function testFindOrCreateReusesAnExistingCompany(): void
    {
        $company = $this->makeCompany(3, 'Acme Inc', $this->user);

        $repository = $this->createMock(CompanyRepository::class);
        $repository->method('findByNameForUser')->with('Acme Inc', 1)->willReturn($company);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $resolver = new CompanyResolver($repository, $entityManager);

        $this->assertSame($company, $resolver->findOrCreate($this->user, 'Acme Inc'));
    }
}
