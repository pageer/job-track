<?php

declare(strict_types=1);

namespace App\Tests\Ai\Tool;

use App\Ai\Tool\ActionDraft;
use App\Ai\Tool\Tool;
use App\Ai\Tool\ToolExecutor;
use App\Ai\Tool\ToolResult;
use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Exception\DomainValidationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ToolExecutorTest extends TestCase
{
    private User $user;

    private LoggerInterface&MockObject $logger;

    /**
     * @var list<bool>
     */
    private array $closed = [];

    protected function setUp(): void
    {
        $this->user = new User();
        $this->setId($this->user, 1);
        $this->user->setEmail('user@example.com')->setName('User');
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    /**
     * Mimics Doctrine's real wrapInTransaction(): an exception escaping the
     * callback rolls back AND closes the manager. Using this (instead of a
     * plain `$callback()` stub) keeps the test honest about the failure mode
     * the executor must avoid.
     */
    private function entityManager(): EntityManagerInterface&MockObject
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $closed = &$this->closed;
        $entityManager->method('wrapInTransaction')->willReturnCallback(
            static function (callable $callback) use (&$closed) {
                try {
                    return $callback();
                } catch (\Throwable $exception) {
                    $closed[] = true;

                    throw $exception;
                }
            },
        );

        return $entityManager;
    }

    public function testExecutesTheToolAndLogsOneEntryPerDraft(): void
    {
        $draft = new ActionDraft(
            'create_contact',
            AiActionOperation::Create,
            'contact',
            9,
            'Added a contact with Jane Doe',
            [['field' => 'description', 'before' => null, 'after' => 'Intro call']],
            4,
        );

        $this->logger->expects($this->once())
            ->method('info')
            ->with(
                'MCP tool write',
                [
                    'turnId' => 'turn-1',
                    'userId' => 1,
                    'tool' => 'create_contact',
                    'operation' => 'create',
                    'entityType' => 'contact',
                    'entityId' => 9,
                    'targetId' => 4,
                    'summary' => 'Added a contact with Jane Doe',
                    'fields' => ['description'],
                ],
            );

        $tool = $this->tool(static fn (): ToolResult => new ToolResult(['contact' => ['id' => 9]], [$draft]));

        $result = (new ToolExecutor($this->entityManager(), $this->logger))->execute($tool, $this->user, 'turn-1', []);

        $this->assertSame('{"contact":{"id":9}}', $result);
        $this->assertSame([], $this->closed, 'The EntityManager must not be closed on the happy path.');
    }

    public function testConvertsDomainValidationErrorsIntoAToolResultError(): void
    {
        $entityManager = $this->entityManager();
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('close');
        $this->logger->expects($this->never())->method('info');

        $tool = $this->tool(static function (): ToolResult {
            throw new DomainValidationException('A name is required.');
        });

        $result = (new ToolExecutor($entityManager, $this->logger))->execute($tool, $this->user, 'turn-1', []);

        $this->assertSame('{"error":"A name is required."}', $result);
        $this->assertSame([], $this->closed, 'Expected tool errors must not close the EntityManager.');
    }

    public function testConvertsInvalidArgumentsIntoAToolResultError(): void
    {
        $entityManager = $this->entityManager();

        $tool = $this->tool(static function (): ToolResult {
            throw new \InvalidArgumentException('Person not found.');
        });

        $result = (new ToolExecutor($entityManager, $this->logger))->execute($tool, $this->user, 'turn-1', []);

        $this->assertSame('{"error":"Person not found."}', $result);
        $this->assertSame([], $this->closed, 'Expected tool errors must not close the EntityManager.');
    }

    public function testUnexpectedExceptionsPropagateSoTheTransactionRollsBack(): void
    {
        $entityManager = $this->entityManager();

        $tool = $this->tool(static function (): ToolResult {
            throw new \RuntimeException('boom');
        });

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('boom');

        (new ToolExecutor($entityManager, $this->logger))->execute($tool, $this->user, 'turn-1', []);
    }

    public function testLongResultsAreTruncated(): void
    {
        $entityManager = $this->entityManager();

        $tool = $this->tool(static fn (): ToolResult => new ToolResult(['text' => str_repeat('a', 25000)]));

        $result = (new ToolExecutor($entityManager, $this->logger))->execute($tool, $this->user, 'turn-1', []);

        $this->assertStringEndsWith('…[truncated]', $result);
        $this->assertLessThan(20100, mb_strlen($result));
    }

    public function testSlashesAndUnicodeAreNotEscaped(): void
    {
        $entityManager = $this->entityManager();

        $tool = $this->tool(static fn (): ToolResult => new ToolResult(['url' => 'https://example.com/a', 'name' => 'José']));

        $result = (new ToolExecutor($entityManager, $this->logger))->execute($tool, $this->user, 'turn-1', []);

        $this->assertSame('{"url":"https://example.com/a","name":"José"}', $result);
    }

    private function tool(\Closure $callback): Tool
    {
        return new class ($callback) implements Tool {
            public function __construct(private \Closure $callback)
            {
            }

            public function name(): string
            {
                return 'fake_tool';
            }

            public function description(): string
            {
                return 'Fake tool';
            }

            public function schema(): array
            {
                return ['type' => 'object'];
            }

            public function __invoke(User $user, array $args): ToolResult
            {
                return ($this->callback)($user, $args);
            }
        };
    }

    private function setId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
