<?php

declare(strict_types=1);

namespace App\Tests\Ai\Tool;

use App\Ai\Tool\Tool;
use App\Ai\Tool\ToolRegistry;
use App\Ai\Tool\CreateContactTool;
use App\Ai\Tool\CreateJobActivityTool;
use App\Ai\Tool\CreateJobNoteTool;
use App\Ai\Tool\CreatePersonTool;
use App\Ai\Tool\GetJobActivityTool;
use App\Ai\Tool\GetJobTool;
use App\Ai\Tool\GetPersonTool;
use App\Ai\Tool\ListJobActivitiesTool;
use App\Ai\Tool\SearchCompaniesTool;
use App\Ai\Tool\SearchJobsTool;
use App\Ai\Tool\SearchPeopleTool;
use App\Ai\Tool\UpdateContactTool;
use App\Ai\Tool\UpdateJobActivityTool;
use App\Ai\Tool\UpdateJobNoteTool;
use App\Ai\Tool\UpdateJobTool;
use App\Ai\Tool\UpdatePersonTool;
use App\Repository\CompanyRepository;
use App\Repository\ContactRepository;
use App\Repository\JobActivityRepository;
use App\Repository\JobNoteRepository;
use App\Repository\JobRepository;
use App\Repository\PersonRepository;
use App\Service\ContactService;
use App\Service\JobActivityService;
use App\Service\JobService;
use App\Service\PersonService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class ToolRegistryTest extends TestCase
{
    public function testDefinitionsExposeNameDescriptionAndSchema(): void
    {
        $registry = new ToolRegistry([
            $this->tool('first_tool', 'First description', ['type' => 'object', 'properties' => []]),
            $this->tool('second_tool', 'Second description', ['type' => 'object', 'properties' => []]),
        ]);

        $definitions = $registry->definitions();

        $this->assertCount(2, $definitions);
        $this->assertSame('function', $definitions[0]['type']);
        $this->assertSame('first_tool', $definitions[0]['function']['name']);
        $this->assertSame('First description', $definitions[0]['function']['description']);
        $this->assertSame(['type' => 'object', 'properties' => []], $definitions[0]['function']['parameters']);
        $this->assertSame('second_tool', $definitions[1]['function']['name']);
    }

    public function testGetReturnsAKnownToolAndNullOtherwise(): void
    {
        $tool = $this->tool('known', 'Known', ['type' => 'object']);
        $registry = new ToolRegistry([$tool]);

        $this->assertSame($tool, $registry->get('known'));
        $this->assertNull($registry->get('unknown'));
    }

    public function testAllReturnsEveryTool(): void
    {
        $first = $this->tool('first', 'First', ['type' => 'object']);
        $second = $this->tool('second', 'Second', ['type' => 'object']);
        $registry = new ToolRegistry([$first, $second]);

        $this->assertSame([$first, $second], $registry->all());
    }

    public function testTheRealCatalogExposesAllSixteenTools(): void
    {
        $personRepository = $this->createMock(PersonRepository::class);
        $companyRepository = $this->createMock(CompanyRepository::class);
        $jobRepository = $this->createMock(JobRepository::class);
        $jobNoteRepository = $this->createMock(JobNoteRepository::class);
        $jobActivityRepository = $this->createMock(JobActivityRepository::class);
        $contactRepository = $this->createMock(ContactRepository::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $personService = $this->createMock(PersonService::class);
        $contactService = $this->createMock(ContactService::class);
        $jobActivityService = $this->createMock(JobActivityService::class);

        $registry = new ToolRegistry([
            new SearchPeopleTool($personRepository),
            new GetPersonTool($personRepository),
            new SearchCompaniesTool($companyRepository),
            new SearchJobsTool($jobRepository),
            new GetJobTool($jobRepository),
            new UpdateJobTool($this->createMock(JobService::class), $jobRepository, $entityManager),
            new CreateJobNoteTool($jobRepository, $entityManager),
            new UpdateJobNoteTool($jobRepository, $jobNoteRepository, $entityManager),
            new ListJobActivitiesTool($jobActivityRepository),
            new GetJobActivityTool($jobActivityRepository),
            new CreatePersonTool($personService, $personRepository, $companyRepository, $entityManager),
            new UpdatePersonTool($personService, $personRepository, $entityManager),
            new CreateContactTool($contactService, $personRepository, $contactRepository, $entityManager),
            new UpdateContactTool($contactService, $personRepository, $contactRepository, $entityManager),
            new CreateJobActivityTool($jobActivityService, $entityManager),
            new UpdateJobActivityTool($jobActivityService, $jobActivityRepository, $entityManager),
        ]);

        $definitions = $registry->definitions();
        $names = array_column(array_column($definitions, 'function'), 'name');

        $this->assertSame([
            'search_people',
            'get_person',
            'search_companies',
            'search_jobs',
            'get_job',
            'update_job',
            'create_job_note',
            'update_job_note',
            'list_job_activities',
            'get_job_activity',
            'create_person',
            'update_person',
            'create_contact',
            'update_contact',
            'create_job_activity',
            'update_job_activity',
        ], $names);

        foreach ($definitions as $definition) {
            $this->assertNotSame('', $definition['function']['description']);
            $this->assertSame('object', $definition['function']['parameters']['type'] ?? null);
        }
    }

    /**
     * @param array<string, mixed> $schema
     */
    private function tool(string $name, string $description, array $schema): Tool
    {
        return new class ($name, $description, $schema) implements Tool {
            /**
             * @param array<string, mixed> $schema
             */
            public function __construct(
                private string $toolName,
                private string $toolDescription,
                private array $schema,
            ) {
            }

            public function name(): string
            {
                return $this->toolName;
            }

            public function description(): string
            {
                return $this->toolDescription;
            }

            public function schema(): array
            {
                return $this->schema;
            }

            public function __invoke(\App\Entity\User $user, array $args): \App\Ai\Tool\ToolResult
            {
                return new \App\Ai\Tool\ToolResult([]);
            }
        };
    }
}
