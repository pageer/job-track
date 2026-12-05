<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\AiAction;
use App\Entity\AiConversation;
use App\Entity\AiMessage;
use App\Entity\Application;
use App\Entity\Company;
use App\Entity\Contact;
use App\Entity\Interview;
use App\Entity\Job;
use App\Entity\JobActivity;
use App\Entity\JobSearch;
use App\Entity\Person;
use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Enum\AiMessageRole;
use App\Enum\JobStatus;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Runs repositories against a real (SQLite in-memory) database.
 *
 * The rest of the suite mocks repositories, which leaves the query builders
 * uncovered. These tests exercise the actual DQL so the search and
 * user-scoping logic is verified end to end.
 */
abstract class RepositoryTestCase extends TestCase
{
    protected EntityManager $entityManager;

    protected Connection $connection;

    protected ManagerRegistry $registry;

    protected function setUp(): void
    {
        $config = ORMSetup::createConfiguration(true);
        $config->setMetadataDriverImpl(new AttributeDriver([__DIR__ . '/../../src/Entity']));
        $config->setNamingStrategy(new UnderscoreNamingStrategy());

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->entityManager = new EntityManager($this->connection, $config);

        $schemaTool = new SchemaTool($this->entityManager);
        $schemaTool->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);
        $this->registry = $registry;
    }

    protected function tearDown(): void
    {
        $this->entityManager->close();
        $this->connection->close();

        parent::tearDown();
    }

    protected function createUser(string $email = 'user@example.com', string $name = 'User'): User
    {
        $user = new User();
        $user->setEmail($email)->setName($name)->setPassword('hashed-password');
        $this->persistAndFlush($user);

        return $user;
    }

    protected function createJobSearch(User $user, string $name = 'Search'): JobSearch
    {
        $search = new JobSearch();
        $search->setUser($user)->setName($name)->setStartDate(new \DateTimeImmutable('2026-01-01'));
        $this->persistAndFlush($search);

        return $search;
    }

    protected function createJob(
        JobSearch $search,
        string $title = 'Engineer',
        string $company = 'Acme',
        JobStatus $status = JobStatus::Applied,
    ): Job {
        $job = new Job();
        $job->setJobSearch($search)->setTitle($title)->setCompany($company)->setStatus($status);
        $this->persistAndFlush($job);

        return $job;
    }

    protected function createCompany(User $user, string $name = 'Acme'): Company
    {
        $company = new Company();
        $company->setUser($user)->setName($name);
        $this->persistAndFlush($company);

        return $company;
    }

    protected function createPerson(
        User $user,
        string $name = 'Jane Doe',
        ?Company $company = null,
        ?string $email = 'jane@example.com',
    ): Person {
        $person = new Person();
        $person->setUser($user)->setName($name)->setCompany($company)->setEmail($email);
        $this->persistAndFlush($person);

        return $person;
    }

    protected function createContact(
        Person $person,
        string $date = '2026-11-06',
        ?string $description = 'Intro call',
        ?Interview $interview = null,
    ): Contact {
        $contact = new Contact();
        $contact
            ->setPerson($person)
            ->setDate(new \DateTimeImmutable($date))
            ->setDescription($description)
            ->setInterview($interview);
        $this->persistAndFlush($contact);

        return $contact;
    }

    protected function createJobActivity(
        User $user,
        string $description = 'Applied for a role',
        string $date = '2026-11-06',
        float $hours = 1.0,
    ): JobActivity {
        $activity = new JobActivity();
        $activity
            ->setUser($user)
            ->setDescription($description)
            ->setDate(new \DateTimeImmutable($date))
            ->setHoursSpent($hours);
        $this->persistAndFlush($activity);

        return $activity;
    }

    protected function createApplication(Job $job): Application
    {
        $application = new Application();
        $application->setJob($job);
        $this->persistAndFlush($application);

        return $application;
    }

    protected function createInterview(Application $application, string $date = '2026-11-07 10:00:00'): Interview
    {
        $interview = new Interview();
        $interview
            ->setApplication($application)
            ->setDate(new \DateTimeImmutable($date))
            ->setInterviewers(['Jane Doe']);
        $this->persistAndFlush($interview);

        return $interview;
    }

    protected function createAiConversation(User $user, string $title = 'Chat'): AiConversation
    {
        $conversation = new AiConversation();
        $conversation->setUser($user)->setTitle($title);
        $this->persistAndFlush($conversation);

        return $conversation;
    }

    protected function createAiMessage(
        AiConversation $conversation,
        AiMessageRole $role = AiMessageRole::User,
        string $turnId = 'turn-1',
        ?string $content = 'Hello',
    ): AiMessage {
        $message = new AiMessage();
        $message
            ->setConversation($conversation)
            ->setRole($role)
            ->setTurnId($turnId)
            ->setContent($content);
        $this->persistAndFlush($message);

        return $message;
    }

    protected function createAiAction(
        AiConversation $conversation,
        User $user,
        string $turnId = 'turn-1',
        string $entityType = 'person',
        ?int $entityId = 1,
    ): AiAction {
        $action = new AiAction();
        $action
            ->setConversation($conversation)
            ->setUser($user)
            ->setTurnId($turnId)
            ->setToolName('create_person')
            ->setOperation(AiActionOperation::Create)
            ->setEntityType($entityType)
            ->setEntityId($entityId)
            ->setSummary('Created a person');
        $this->persistAndFlush($action);

        return $action;
    }

    protected function setDateTime(object $entity, string $property, string $value): void
    {
        $reflection = new ReflectionProperty($entity, $property);
        $reflection->setValue($entity, new \DateTimeImmutable($value));
        $this->entityManager->flush();
    }

    protected function persistAndFlush(object $entity): void
    {
        $this->entityManager->persist($entity);
        $this->entityManager->flush();
    }
}
