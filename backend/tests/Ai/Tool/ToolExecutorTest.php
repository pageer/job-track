<?php

declare(strict_types=1);

namespace App\Tests\Ai\Tool;

use App\Ai\Tool\ActionDraft;
use App\Ai\Tool\Tool;
use App\Ai\Tool\ToolExecutor;
use App\Ai\Tool\ToolResult;
use App\Entity\AiAction;
use App\Entity\AiConversation;
use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Exception\DomainValidationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ToolExecutorTest extends TestCase
{
    /**
     * Mimics Doctrine's real wrapInTransaction(): an exception escaping the
     * callback rolls back AND closes the manager. Using this (instead of a
     * plain `$callback()` stub) keeps the test honest about the failure mode
     * the executor must avoid.
     */
    /**
     * @param list<bool> $closed
     */
    private function transactionLikeDoctrine(EntityManagerInterface&MockObject $entityManager, array &$closed): void
    {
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
    }

    public function testExecutesTheToolAndRecordsOneActionPerDraft(): void
    {
        $user = new User();
        $conversation = new AiConversation();

        $draft = new ActionDraft(
            'create_contact',
            AiActionOperation::Create,
            'contact',
            9,
            'Added a contact',
            [['field' => 'description', 'before' => null, 'after' => 'Intro call']],
            4,
        );

        $persisted = [];
        $closed = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $this->transactionLikeDoctrine($entityManager, $closed);
        $entityManager->method('persist')->willReturnCallback(function (mixed $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $tool = $this->tool(static fn (): ToolResult => new ToolResult(['contact' => ['id' => 9]], [$draft]));

        $result = (new ToolExecutor($entityManager))->execute($tool, $user, $conversation, 'turn-1', []);

        $this->assertSame('{"contact":{"id":9}}', $result['content']);
        $this->assertCount(1, $result['actions']);
        $this->assertCount(1, $persisted);
        $action = $persisted[0];
        $this->assertInstanceOf(AiAction::class, $action);
        $this->assertSame($conversation, $action->getConversation());
        $this->assertSame($user, $action->getUser());
        $this->assertSame('turn-1', $action->getTurnId());
        $this->assertSame('create_contact', $action->getToolName());
        $this->assertSame(AiActionOperation::Create, $action->getOperation());
        $this->assertSame('contact', $action->getEntityType());
        $this->assertSame(9, $action->getEntityId());
        $this->assertSame(4, $action->getTargetId());
        $this->assertSame('Added a contact', $action->getSummary());
        $this->assertSame($draft->changes, $action->getChanges());
        $this->assertSame([], $closed, 'The EntityManager must not be closed on the happy path.');
    }

    public function testConvertsDomainValidationErrorsIntoAToolResultError(): void
    {
        $closed = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $this->transactionLikeDoctrine($entityManager, $closed);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('close');

        $tool = $this->tool(static function (): ToolResult {
            throw new DomainValidationException('A name is required.');
        });

        $result = (new ToolExecutor($entityManager))->execute($tool, new User(), new AiConversation(), 'turn-1', []);

        $this->assertSame('{"error":"A name is required."}', $result['content']);
        $this->assertSame([], $result['actions']);
        $this->assertSame([], $closed, 'Expected tool errors must not close the EntityManager.');
    }

    public function testConvertsInvalidArgumentsIntoAToolResultError(): void
    {
        $closed = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $this->transactionLikeDoctrine($entityManager, $closed);

        $tool = $this->tool(static function (): ToolResult {
            throw new \InvalidArgumentException('Person not found.');
        });

        $result = (new ToolExecutor($entityManager))->execute($tool, new User(), new AiConversation(), 'turn-1', []);

        $this->assertSame('{"error":"Person not found."}', $result['content']);
        $this->assertSame([], $closed, 'Expected tool errors must not close the EntityManager.');
    }

    public function testUnexpectedExceptionsPropagateSoTheTransactionRollsBack(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $closed = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $this->transactionLikeDoctrine($entityManager, $closed);

        $tool = $this->tool(static function (): ToolResult {
            throw new \RuntimeException('boom');
        });

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('boom');

        (new ToolExecutor($entityManager))->execute($tool, new User(), new AiConversation(), 'turn-1', []);
    }

    public function testLongResultsAreTruncated(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $closed = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $this->transactionLikeDoctrine($entityManager, $closed);

        $tool = $this->tool(static fn (): ToolResult => new ToolResult(['text' => str_repeat('a', 25000)]));

        $result = (new ToolExecutor($entityManager))->execute($tool, new User(), new AiConversation(), 'turn-1', []);

        $this->assertStringEndsWith('…[truncated]', $result['content']);
        $this->assertLessThan(20100, mb_strlen($result['content']));
    }

    public function testSlashesAndUnicodeAreNotEscaped(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $closed = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $this->transactionLikeDoctrine($entityManager, $closed);

        $tool = $this->tool(static fn (): ToolResult => new ToolResult(['url' => 'https://example.com/a', 'name' => 'José']));

        $result = (new ToolExecutor($entityManager))->execute($tool, new User(), new AiConversation(), 'turn-1', []);

        $this->assertSame('{"url":"https://example.com/a","name":"José"}', $result['content']);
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
}
