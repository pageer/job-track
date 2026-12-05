<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Company;
use App\Entity\Person;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Service\CompanyResolution;
use App\Service\CompanyResolver;
use App\Service\PersonService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class PersonServiceTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        $this->user = $this->createUser(1);
    }

    public function testCreatePersistsAValidPerson(): void
    {
        $company = $this->createCompany(3);

        $persisted = null;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())
            ->method('persist')
            ->willReturnCallback(function (mixed $entity) use (&$persisted): void {
                $persisted = $entity;
            });

        $service = new PersonService($this->resolverReturning(new CompanyResolution($company)), $entityManager);

        $person = $service->create($this->user, [
            'name' => '  Jane Doe  ',
            'email' => 'jane@example.com',
            'linkedInUrl' => 'https://linkedin.com/in/jane',
            'notes' => 'Met at a conference.',
        ]);

        $this->assertSame($person, $persisted);
        $this->assertSame('Jane Doe', $person->getName());
        $this->assertSame('jane@example.com', $person->getEmail());
        $this->assertSame('https://linkedin.com/in/jane', $person->getLinkedInUrl());
        $this->assertSame('Met at a conference.', $person->getNotes());
        $this->assertSame($company, $person->getCompany());
        $this->assertSame($this->user, $person->getUser());
    }

    public function testCreateRejectsABlankName(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $service = new PersonService($this->createMock(CompanyResolver::class), $entityManager);

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('A name is required.');

        $service->create($this->user, ['name' => '  ']);
    }

    public function testCreateRejectsAnInvalidEmail(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $service = new PersonService($this->createMock(CompanyResolver::class), $entityManager);

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('Please provide a valid email address.');

        $service->create($this->user, ['name' => 'Jane Doe', 'email' => 'not-an-email']);
    }

    public function testCreateRejectsACompanyResolutionError(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $service = new PersonService(
            $this->resolverReturning(new CompanyResolution(null, 'Company not found.')),
            $entityManager,
        );

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('Company not found.');

        $service->create($this->user, ['name' => 'Jane Doe', 'companyId' => 9]);
    }

    public function testCreateTreatsEmptyStringsAsNull(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('persist');

        $service = new PersonService($this->resolverReturning(new CompanyResolution(null)), $entityManager);

        $person = $service->create($this->user, [
            'name' => 'Jane Doe',
            'email' => '',
            'linkedInUrl' => '',
            'notes' => '',
        ]);

        $this->assertNull($person->getEmail());
        $this->assertNull($person->getLinkedInUrl());
        $this->assertNull($person->getNotes());
        $this->assertNull($person->getCompany());
    }

    public function testUpdateOnlyTouchesSuppliedFields(): void
    {
        $person = $this->createPerson(5);
        $person->setEmail('old@example.com')->setNotes('Old notes');

        $service = new PersonService($this->resolverReturning(new CompanyResolution(null)), $this->createMock(EntityManagerInterface::class));

        $updated = $service->update($person, $this->user, ['name' => '  Jane Smith  ']);

        $this->assertSame($person, $updated);
        $this->assertSame('Jane Smith', $person->getName());
        $this->assertSame('old@example.com', $person->getEmail());
        $this->assertSame('Old notes', $person->getNotes());
    }

    public function testUpdateClearsACompanyWhenAnEmptyNameIsSupplied(): void
    {
        $person = $this->createPerson(5);
        $person->setCompany($this->createCompany(3));

        $service = new PersonService($this->resolverReturning(new CompanyResolution(null)), $this->createMock(EntityManagerInterface::class));

        $service->update($person, $this->user, ['companyName' => '']);

        $this->assertNull($person->getCompany());
    }

    public function testUpdateRejectsABlankName(): void
    {
        $service = new PersonService($this->createMock(CompanyResolver::class), $this->createMock(EntityManagerInterface::class));

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('A name is required.');

        $service->update($this->createPerson(5), $this->user, ['name' => '']);
    }

    public function testUpdateRejectsAnInvalidEmail(): void
    {
        $service = new PersonService($this->createMock(CompanyResolver::class), $this->createMock(EntityManagerInterface::class));

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('Please provide a valid email address.');

        $service->update($this->createPerson(5), $this->user, ['email' => 'nope']);
    }

    public function testUpdateRejectsACompanyResolutionError(): void
    {
        $service = new PersonService(
            $this->resolverReturning(new CompanyResolution(null, 'Company not found.')),
            $this->createMock(EntityManagerInterface::class),
        );

        $this->expectException(DomainValidationException::class);
        $this->expectExceptionMessage('Company not found.');

        $service->update($this->createPerson(5), $this->user, ['companyId' => 9]);
    }

    private function resolverReturning(CompanyResolution $resolution): CompanyResolver
    {
        $resolver = $this->createMock(CompanyResolver::class);
        $resolver->method('resolve')->willReturn($resolution);

        return $resolver;
    }

    private function createUser(int $id): User
    {
        $user = new User();
        $this->setId($user, $id);
        $user->setEmail('user' . $id . '@example.com')->setName('User ' . $id);

        return $user;
    }

    private function createCompany(int $id): Company
    {
        $company = new Company();
        $this->setId($company, $id);
        $company->setUser($this->user);
        $company->setName('Acme Inc');

        return $company;
    }

    private function createPerson(int $id): Person
    {
        $person = new Person();
        $this->setId($person, $id);
        $person->setUser($this->user);
        $person->setName('Jane Doe');

        return $person;
    }

    private function setId(object $entity, int $id): void
    {
        $property = new ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
