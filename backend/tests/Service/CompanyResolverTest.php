<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Company;
use App\Entity\User;
use App\Repository\CompanyRepository;
use App\Service\CompanyResolver;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class CompanyResolverTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        $this->user = $this->createUser(1);
    }

    public function testResolveReturnsAnOwnedCompanyById(): void
    {
        $company = $this->createCompany(3, $this->user);

        $repository = $this->createMock(CompanyRepository::class);
        $repository->method('find')->with(3)->willReturn($company);

        $resolver = new CompanyResolver($repository, $this->createMock(EntityManagerInterface::class));

        $resolution = $resolver->resolve(['companyId' => 3], $this->user);

        $this->assertSame($company, $resolution->company);
        $this->assertNull($resolution->error);
    }

    public function testResolveRejectsACompanyOwnedByAnotherUser(): void
    {
        $other = $this->createUser(2);
        $company = $this->createCompany(3, $other);

        $repository = $this->createMock(CompanyRepository::class);
        $repository->method('find')->with(3)->willReturn($company);

        $resolver = new CompanyResolver($repository, $this->createMock(EntityManagerInterface::class));

        $resolution = $resolver->resolve(['companyId' => 3], $this->user);

        $this->assertNull($resolution->company);
        $this->assertSame('Company not found.', $resolution->error);
    }

    public function testResolveReturnsAnExistingCompanyByName(): void
    {
        $company = $this->createCompany(3, $this->user, 'Acme Inc');

        $repository = $this->createMock(CompanyRepository::class);
        $repository->method('findByNameForUser')->with('Acme Inc', 1)->willReturn($company);

        $resolver = new CompanyResolver($repository, $this->createMock(EntityManagerInterface::class));

        $resolution = $resolver->resolve(['companyName' => '  Acme Inc  '], $this->user);

        $this->assertSame($company, $resolution->company);
        $this->assertNull($resolution->error);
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
        $this->assertSame($persisted, $resolution->company);
    }

    public function testResolveReturnsNullWhenNoCompanyIsSupplied(): void
    {
        $repository = $this->createMock(CompanyRepository::class);
        $repository->expects($this->never())->method('find');
        $repository->expects($this->never())->method('findByNameForUser');

        $resolver = new CompanyResolver($repository, $this->createMock(EntityManagerInterface::class));

        $resolution = $resolver->resolve([], $this->user);

        $this->assertNull($resolution->company);
        $this->assertNull($resolution->error);
    }

    public function testFindOrCreateReusesAnExistingCompany(): void
    {
        $company = $this->createCompany(3, $this->user, 'Acme Inc');

        $repository = $this->createMock(CompanyRepository::class);
        $repository->method('findByNameForUser')->with('Acme Inc', 1)->willReturn($company);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $resolver = new CompanyResolver($repository, $entityManager);

        $this->assertSame($company, $resolver->findOrCreate($this->user, 'Acme Inc'));
    }

    private function createUser(int $id): User
    {
        $user = new User();
        $this->setId($user, $id);
        $user->setEmail('user' . $id . '@example.com')->setName('User ' . $id);

        return $user;
    }

    private function createCompany(int $id, User $user, string $name = 'Acme Inc'): Company
    {
        $company = new Company();
        $this->setId($company, $id);
        $company->setUser($user);
        $company->setName($name);

        return $company;
    }

    private function setId(object $entity, int $id): void
    {
        $property = new ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
