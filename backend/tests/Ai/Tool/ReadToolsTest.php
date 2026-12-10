<?php

declare(strict_types=1);

namespace App\Tests\Ai\Tool;

use App\Ai\Tool\GetJobActivityTool;
use App\Ai\Tool\GetJobTool;
use App\Ai\Tool\GetPersonTool;
use App\Ai\Tool\ListJobActivitiesTool;
use App\Ai\Tool\SearchCompaniesTool;
use App\Ai\Tool\SearchJobsTool;
use App\Ai\Tool\SearchPeopleTool;
use App\Entity\User;
use App\Enum\JobStatus;
use App\Repository\CompanyRepository;
use App\Repository\JobActivityRepository;
use App\Repository\JobRepository;
use App\Repository\PersonRepository;
use App\Tests\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;

final class ReadToolsTest extends TestCase
{
    use EntityFactoryTrait;

    private User $user;

    protected function setUp(): void
    {
        $this->user = $this->makeUser(1);
    }

    public function testSearchPeopleReturnsSummaries(): void
    {
        $company = $this->makeCompany(3, 'Acme Inc');
        $person = $this->makePerson(5, 'Jane Doe', $company);
        $person->addContact($this->makeContact(8, $person, '2026-09-10', needsFollowUp: true));

        $repository = $this->createMock(PersonRepository::class);
        $repository->expects($this->once())
            ->method('searchForUser')
            ->with(1, 'jane', 20)
            ->willReturn([$person]);

        $result = (new SearchPeopleTool($repository))($this->user, ['query' => 'jane']);

        $this->assertSame([[
            'id' => 5,
            'name' => 'Jane Doe',
            'email' => null,
            'companyName' => 'Acme Inc',
            'lastContactDate' => '2026-09-10',
            'needsFollowUp' => true,
        ]], $result->data['people']);
        $this->assertSame([], $result->actions);
    }

    public function testGetPersonReturnsContactsNewestFirst(): void
    {
        $person = $this->makePerson(5, 'Jane Doe');
        $person->addContact($this->makeContact(8, $person, '2026-09-01'));
        $person->addContact($this->makeContact(9, $person, '2026-10-01'));

        $repository = $this->createMock(PersonRepository::class);
        $repository->method('findOneForUser')->with(1, 5)->willReturn($person);

        $result = (new GetPersonTool($repository))($this->user, ['personId' => 5, 'contactLimit' => 1]);

        $this->assertSame(5, $result->data['person']['id']);
        $this->assertCount(1, $result->data['contacts']);
        $this->assertSame('2026-10-01', $result->data['contacts'][0]['date']);
    }

    public function testGetPersonThrowsWhenNotFound(): void
    {
        $repository = $this->createMock(PersonRepository::class);
        $repository->method('findOneForUser')->willReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Person not found.');

        (new GetPersonTool($repository))($this->user, ['personId' => 5]);
    }

    public function testSearchCompaniesReturnsCounts(): void
    {
        $company = $this->makeCompany(3, 'Acme Inc');
        $job = $this->makeJob(9, 'Engineer', 'Acme Inc', $this->makeJobSearch(4));
        $company->getJobs()->add($job);
        $company->getPeople()->add($this->makePerson(5, 'Jane Doe', $company));

        $repository = $this->createMock(CompanyRepository::class);
        $repository->method('searchForUser')->with(1, null, 20)->willReturn([$company]);

        $result = (new SearchCompaniesTool($repository))($this->user, []);

        $this->assertSame([[
            'id' => 3,
            'name' => 'Acme Inc',
            'jobCount' => 1,
            'personCount' => 1,
        ]], $result->data['companies']);
    }

    public function testSearchJobsFiltersByStatusAndReturnsApplicationDate(): void
    {
        $job = $this->makeJob(9, 'Engineer', 'Acme Inc', $this->makeJobSearch(4));
        $job->setStatus(JobStatus::Applied);
        $application = $this->makeApplication(11, $job, '2026-09-15');
        $job->setApplication($application);

        $repository = $this->createMock(JobRepository::class);
        $repository->expects($this->once())
            ->method('searchForUser')
            ->with(1, 'eng', 'Acme', JobStatus::Applied, 10)
            ->willReturn([$job]);

        $result = (new SearchJobsTool($repository))($this->user, [
            'query' => 'eng',
            'company' => 'Acme',
            'status' => 'applied',
            'limit' => 10,
        ]);

        $this->assertSame(9, $result->data['jobs'][0]['id']);
        $this->assertSame('applied', $result->data['jobs'][0]['status']);
        $this->assertSame('2026-09-15', $result->data['jobs'][0]['actionDate']);
        $this->assertSame(4, $result->data['jobs'][0]['jobSearchId']);
    }

    public function testSearchJobsRejectsAnUnknownStatus(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid status.');

        (new SearchJobsTool($this->createMock(JobRepository::class)))($this->user, ['status' => 'unsure']);
    }

    public function testGetJobReturnsApplicationAndNotes(): void
    {
        $job = $this->makeJob(9, 'Engineer', 'Acme Inc', $this->makeJobSearch(4));
        $job->setApplication($this->makeApplication(11, $job, '2026-09-15'));
        $job->addNote($this->makeJobNote(12, $job, 'Follow up Friday'));

        $repository = $this->createMock(JobRepository::class);
        $repository->method('findOneForUser')->with(1, 9)->willReturn($job);

        $result = (new GetJobTool($repository))($this->user, ['jobId' => 9]);

        $this->assertSame('Engineer', $result->data['job']['title']);
        $this->assertSame(11, $result->data['job']['application']['id']);
        $this->assertSame('2026-09-15', $result->data['job']['application']['actionDate']);
        $this->assertCount(1, $result->data['notes']);
        $this->assertSame('Follow up Friday', $result->data['notes'][0]['content']);
    }

    public function testGetJobThrowsWhenNotFound(): void
    {
        $repository = $this->createMock(JobRepository::class);
        $repository->method('findOneForUser')->willReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Job not found.');

        (new GetJobTool($repository))($this->user, ['jobId' => 9]);
    }

    public function testListJobActivitiesPassesTheDateRange(): void
    {
        $activity = $this->makeActivity(3, 'Networking', '2026-09-20');

        $repository = $this->createMock(JobActivityRepository::class);
        $repository->expects($this->once())
            ->method('searchForUser')
            ->with(
                1,
                new \DateTimeImmutable('2026-09-01'),
                new \DateTimeImmutable('2026-09-30'),
                20,
            )
            ->willReturn([$activity]);

        $result = (new ListJobActivitiesTool($repository))($this->user, [
            'from' => '2026-09-01',
            'to' => '2026-09-30',
        ]);

        $this->assertSame('Networking', $result->data['activities'][0]['description']);
        $this->assertSame('2026-09-20', $result->data['activities'][0]['date']);
    }

    public function testListJobActivitiesRejectsAnInvalidDate(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The "from" argument must be a date in YYYY-MM-DD format.');

        (new ListJobActivitiesTool($this->createMock(JobActivityRepository::class)))($this->user, ['from' => 'yesterday']);
    }

    public function testGetJobActivityReturnsTheActivity(): void
    {
        $repository = $this->createMock(JobActivityRepository::class);
        $repository->method('findOneForUser')->with(1, 3)->willReturn($this->makeActivity(3, 'Networking', '2026-09-20'));

        $result = (new GetJobActivityTool($repository))($this->user, ['activityId' => 3]);

        $this->assertSame('Networking', $result->data['activity']['description']);
    }

    public function testGetJobActivityThrowsWhenNotFound(): void
    {
        $repository = $this->createMock(JobActivityRepository::class);
        $repository->method('findOneForUser')->willReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Job activity not found.');

        (new GetJobActivityTool($repository))($this->user, ['activityId' => 3]);
    }
}
