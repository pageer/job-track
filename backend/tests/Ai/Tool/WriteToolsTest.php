<?php

declare(strict_types=1);

namespace App\Tests\Ai\Tool;

use App\Ai\Tool\CreateContactTool;
use App\Ai\Tool\CreateJobActivityTool;
use App\Ai\Tool\CreatePersonTool;
use App\Ai\Tool\UpdateContactTool;
use App\Ai\Tool\UpdateJobActivityTool;
use App\Ai\Tool\UpdatePersonTool;
use App\Entity\Company;
use App\Entity\Contact;
use App\Entity\JobActivity;
use App\Entity\Person;
use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Repository\CompanyRepository;
use App\Repository\ContactRepository;
use App\Repository\JobActivityRepository;
use App\Repository\PersonRepository;
use App\Service\ContactService;
use App\Service\JobActivityService;
use App\Service\PersonService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class WriteToolsTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        $this->user = new User();
        $this->setId($this->user, 1);
        $this->user->setEmail('user@example.com')->setName('User');
    }

    public function testCreatePersonCreatesAndAudits(): void
    {
        $company = $this->company(3, 'Acme Inc');
        $person = $this->person(5, 'Jane Doe', $company);

        $personService = $this->createMock(PersonService::class);
        $personService->expects($this->once())->method('create')->willReturn($person);

        $personRepository = $this->createMock(PersonRepository::class);
        $personRepository->method('findByNameAndCompany')->willReturn(null);

        $companyRepository = $this->createMock(CompanyRepository::class);
        $companyRepository->method('findByNameForUser')->willReturn(null);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $tool = new CreatePersonTool($personService, $personRepository, $companyRepository, $entityManager);
        $result = $tool($this->user, ['name' => 'Jane Doe', 'email' => 'jane@example.com', 'companyName' => 'Acme Inc']);

        $this->assertSame(5, $result->data['person']['id']);
        $this->assertSame(['id' => 3, 'name' => 'Acme Inc'], $result->data['createdCompany']);
        $this->assertCount(1, $result->actions);
        $action = $result->actions[0];
        $this->assertSame('create_person', $action->toolName);
        $this->assertSame(AiActionOperation::Create, $action->operation);
        $this->assertSame('person', $action->entityType);
        $this->assertSame(5, $action->entityId);
        $this->assertSame('Created person Jane Doe at Acme Inc', $action->summary);
    }

    public function testCreatePersonReturnsAnExistingDuplicateWithoutWriting(): void
    {
        $company = $this->company(3, 'Acme Inc');
        $existing = $this->person(5, 'Jane Doe', $company);

        $personService = $this->createMock(PersonService::class);
        $personService->expects($this->never())->method('create');

        $personRepository = $this->createMock(PersonRepository::class);
        $personRepository->method('findByNameAndCompany')->with(1, 'Jane Doe', 3)->willReturn($existing);

        $companyRepository = $this->createMock(CompanyRepository::class);
        $companyRepository->method('findByNameForUser')->willReturn($company);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $tool = new CreatePersonTool($personService, $personRepository, $companyRepository, $entityManager);
        $result = $tool($this->user, ['name' => 'Jane Doe', 'companyName' => 'Acme Inc']);

        $this->assertTrue($result->data['alreadyExisted']);
        $this->assertSame(5, $result->data['person']['id']);
        $this->assertSame([], $result->actions);
    }

    public function testUpdatePersonAuditsChangedFields(): void
    {
        $person = $this->person(5, 'Jane Doe', $this->company(3, 'Acme Inc'));

        $personRepository = $this->createMock(PersonRepository::class);
        $personRepository->method('findOneForUser')->with(1, 5)->willReturn($person);

        $personService = $this->createMock(PersonService::class);
        $personService->expects($this->once())->method('update')->willReturn($person);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $tool = new UpdatePersonTool($personService, $personRepository, $entityManager);
        $result = $tool($this->user, ['personId' => 5, 'name' => 'Jane Smith', 'companyName' => '']);

        $this->assertSame(AiActionOperation::Update, $result->actions[0]->operation);
        $this->assertSame([
            ['field' => 'name', 'before' => 'Jane Doe', 'after' => 'Jane Smith'],
            ['field' => 'companyName', 'before' => 'Acme Inc', 'after' => null],
        ], $result->actions[0]->changes);
    }

    public function testUpdatePersonRequiresAtLeastOneField(): void
    {
        $personRepository = $this->createMock(PersonRepository::class);
        $personRepository->method('findOneForUser')->willReturn($this->person(5, 'Jane Doe'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('At least one field must be supplied.');

        (new UpdatePersonTool(
            $this->createMock(PersonService::class),
            $personRepository,
            $this->createMock(EntityManagerInterface::class),
        ))($this->user, ['personId' => 5]);
    }

    public function testCreateContactCreatesAndAudits(): void
    {
        $person = $this->person(5, 'Jane Doe');
        $contact = $this->contact(9, $person, '2026-11-06');

        $personRepository = $this->createMock(PersonRepository::class);
        $personRepository->method('findOneForUser')->with(1, 5)->willReturn($person);

        $contactRepository = $this->createMock(ContactRepository::class);
        $contactRepository->method('findForPersonAndDate')->willReturn(null);

        $contactService = $this->createMock(ContactService::class);
        $contactService->expects($this->once())->method('create')->willReturn($contact);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $tool = new CreateContactTool($contactService, $personRepository, $contactRepository, $entityManager);
        $result = $tool($this->user, ['personId' => 5, 'date' => '2026-11-06', 'description' => 'Intro call', 'needsFollowUp' => true]);

        $this->assertSame(9, $result->data['contact']['id']);
        $this->assertSame('Added a contact with Jane Doe on 2026-11-06', $result->actions[0]->summary);
        $this->assertSame([
            ['field' => 'date', 'before' => null, 'after' => '2026-11-06'],
            ['field' => 'description', 'before' => null, 'after' => 'Intro call'],
            ['field' => 'needsFollowUp', 'before' => false, 'after' => true],
        ], $result->actions[0]->changes);
    }

    public function testCreateContactReturnsAnExistingDuplicateWithoutWriting(): void
    {
        $person = $this->person(5, 'Jane Doe');
        $existing = $this->contact(9, $person, '2026-11-06');

        $personRepository = $this->createMock(PersonRepository::class);
        $personRepository->method('findOneForUser')->willReturn($person);

        $contactRepository = $this->createMock(ContactRepository::class);
        $contactRepository->method('findForPersonAndDate')->willReturn($existing);

        $contactService = $this->createMock(ContactService::class);
        $contactService->expects($this->never())->method('create');

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $tool = new CreateContactTool($contactService, $personRepository, $contactRepository, $entityManager);
        $result = $tool($this->user, ['personId' => 5, 'date' => '2026-11-06']);

        $this->assertTrue($result->data['alreadyExisted']);
        $this->assertSame([], $result->actions);
    }

    public function testUpdateContactAuditsChangedFields(): void
    {
        $person = $this->person(5, 'Jane Doe');
        $contact = $this->contact(9, $person, '2026-11-06');

        $personRepository = $this->createMock(PersonRepository::class);
        $personRepository->method('findOneForUser')->willReturn($person);

        $contactRepository = $this->createMock(ContactRepository::class);
        $contactRepository->method('findOneForPerson')->with(5, 9)->willReturn($contact);

        $contactService = $this->createMock(ContactService::class);
        $contactService->expects($this->once())->method('update')->willReturn($contact);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $tool = new UpdateContactTool($contactService, $personRepository, $contactRepository, $entityManager);
        $result = $tool($this->user, ['personId' => 5, 'contactId' => 9, 'date' => '2026-11-07', 'needsFollowUp' => true]);

        $this->assertSame([
            ['field' => 'date', 'before' => '2026-11-06', 'after' => '2026-11-07'],
            ['field' => 'needsFollowUp', 'before' => false, 'after' => true],
        ], $result->actions[0]->changes);
    }

    public function testUpdateContactThrowsWhenTheContactIsMissing(): void
    {
        $personRepository = $this->createMock(PersonRepository::class);
        $personRepository->method('findOneForUser')->willReturn($this->person(5, 'Jane Doe'));

        $contactRepository = $this->createMock(ContactRepository::class);
        $contactRepository->method('findOneForPerson')->willReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Contact not found.');

        (new UpdateContactTool(
            $this->createMock(ContactService::class),
            $personRepository,
            $contactRepository,
            $this->createMock(EntityManagerInterface::class),
        ))($this->user, ['personId' => 5, 'contactId' => 9, 'date' => '2026-11-07']);
    }

    public function testCreateJobActivityCreatesAndAudits(): void
    {
        $activity = $this->activity(3, 'Networking', '2026-11-06');

        $jobActivityService = $this->createMock(JobActivityService::class);
        $jobActivityService->expects($this->once())->method('create')->willReturn($activity);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $tool = new CreateJobActivityTool($jobActivityService, $entityManager);
        $result = $tool($this->user, ['description' => 'Networking', 'date' => '2026-11-06', 'hoursSpent' => 1.5]);

        $this->assertSame(3, $result->data['activity']['id']);
        $this->assertSame('Logged a job activity on 2026-11-06', $result->actions[0]->summary);
        $this->assertSame('job_activity', $result->actions[0]->entityType);
    }

    public function testUpdateJobActivityAuditsChangedFields(): void
    {
        $activity = $this->activity(3, 'Old', '2026-11-06');

        $repository = $this->createMock(JobActivityRepository::class);
        $repository->method('findOneForUser')->with(1, 3)->willReturn($activity);

        $jobActivityService = $this->createMock(JobActivityService::class);
        $jobActivityService->expects($this->once())->method('update')->willReturn($activity);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $tool = new UpdateJobActivityTool($jobActivityService, $repository, $entityManager);
        $result = $tool($this->user, ['activityId' => 3, 'description' => 'New', 'hoursSpent' => 3.0]);

        $this->assertSame([
            ['field' => 'description', 'before' => 'Old', 'after' => 'New'],
            ['field' => 'hoursSpent', 'before' => 1.5, 'after' => 3.0],
        ], $result->actions[0]->changes);
    }

    public function testUpdateJobActivityThrowsWhenMissing(): void
    {
        $repository = $this->createMock(JobActivityRepository::class);
        $repository->method('findOneForUser')->willReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Job activity not found.');

        (new UpdateJobActivityTool(
            $this->createMock(JobActivityService::class),
            $repository,
            $this->createMock(EntityManagerInterface::class),
        ))($this->user, ['activityId' => 3, 'description' => 'New']);
    }

    private function company(int $id, string $name): Company
    {
        $company = new Company();
        $this->setId($company, $id);
        $company->setUser($this->user)->setName($name);

        return $company;
    }

    private function person(int $id, string $name, ?Company $company = null): Person
    {
        $person = new Person();
        $this->setId($person, $id);
        $person->setUser($this->user)->setName($name)->setCompany($company);

        return $person;
    }

    private function contact(int $id, Person $person, string $date): Contact
    {
        $contact = new Contact();
        $this->setId($contact, $id);
        $contact->setPerson($person)->setDate(new \DateTimeImmutable($date));

        return $contact;
    }

    private function activity(int $id, string $description, string $date): JobActivity
    {
        $activity = new JobActivity();
        $this->setId($activity, $id);
        $activity->setUser($this->user)->setDescription($description)->setDate(new \DateTimeImmutable($date))->setHoursSpent(1.5);

        return $activity;
    }

    private function setId(object $entity, int $id): void
    {
        $property = new ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
