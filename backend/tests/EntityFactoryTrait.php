<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\ApiToken;
use App\Entity\Application;
use App\Entity\Company;
use App\Entity\Contact;
use App\Entity\Job;
use App\Entity\JobActivity;
use App\Entity\JobNote;
use App\Entity\JobSearch;
use App\Entity\Person;
use App\Entity\User;
use ReflectionProperty;

/**
 * In-memory test entity factories for pure unit tests. Entities are never
 * persisted; database-backed repository fixtures live in RepositoryTestCase.
 */
trait EntityFactoryTrait
{
    protected function setId(object $entity, int $id): void
    {
        $property = new ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }

    protected function makeUser(int $id = 1, ?string $email = null, ?string $name = null): User
    {
        $user = new User();
        $this->setId($user, $id);
        $user
            ->setEmail($email ?? 'user' . $id . '@example.com')
            ->setName($name ?? 'User ' . $id);

        return $user;
    }

    protected function makeCompany(int $id, string $name = 'Acme Inc', ?User $user = null): Company
    {
        $company = new Company();
        $this->setId($company, $id);
        $company->setUser($user ?? $this->makeUser())->setName($name);

        return $company;
    }

    protected function makePerson(int $id, string $name = 'Jane Doe', ?Company $company = null, ?User $user = null): Person
    {
        $person = new Person();
        $this->setId($person, $id);
        $person->setUser($user ?? $this->makeUser())->setName($name)->setCompany($company);

        return $person;
    }

    protected function makeContact(
        int $id,
        Person $person,
        string $date,
        ?string $description = null,
        bool $needsFollowUp = false,
    ): Contact {
        $contact = new Contact();
        $this->setId($contact, $id);
        $contact
            ->setPerson($person)
            ->setDate(new \DateTimeImmutable($date))
            ->setDescription($description)
            ->setNeedsFollowUp($needsFollowUp);

        return $contact;
    }

    protected function makeJobSearch(int $id = 1, ?User $user = null, string $name = 'Search'): JobSearch
    {
        $search = new JobSearch();
        $this->setId($search, $id);
        $search
            ->setUser($user ?? $this->makeUser())
            ->setName($name)
            ->setStartDate(new \DateTimeImmutable('2026-01-01'));

        return $search;
    }

    protected function makeJob(
        int $id,
        string $title = 'Engineer',
        string $company = 'Acme',
        ?JobSearch $search = null,
    ): Job {
        $job = new Job();
        $this->setId($job, $id);
        $job
            ->setJobSearch($search ?? $this->makeJobSearch())
            ->setTitle($title)
            ->setCompany($company);

        return $job;
    }

    protected function makeApplication(int $id, Job $job, string $actionDate): Application
    {
        $application = new Application();
        $this->setId($application, $id);
        $application
            ->setJob($job)
            ->setActionDate(new \DateTimeImmutable($actionDate))
            ->setNotes('Applied');

        return $application;
    }

    protected function makeJobNote(int $id, Job $job, string $content): JobNote
    {
        $note = new JobNote();
        $this->setId($note, $id);
        $note->setJob($job)->setContent($content);

        return $note;
    }

    protected function makeActivity(
        int $id,
        string $description = 'Networking',
        string $date = '2026-11-06',
        ?User $user = null,
        float $hoursSpent = 1.5,
    ): JobActivity {
        $activity = new JobActivity();
        $this->setId($activity, $id);
        $activity
            ->setUser($user ?? $this->makeUser())
            ->setDescription($description)
            ->setDate(new \DateTimeImmutable($date))
            ->setHoursSpent($hoursSpent);

        return $activity;
    }

    protected function makeApiToken(int $id = 1, ?User $user = null, string $label = 'laptop'): ApiToken
    {
        $token = new ApiToken();
        $this->setId($token, $id);
        $token->setUser($user ?? $this->makeUser())->setLabel($label);

        return $token;
    }
}
