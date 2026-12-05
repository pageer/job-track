<?php

declare(strict_types=1);

namespace App\Tests\Ai;

use App\Ai\ChatException;
use App\Ai\ConversationManager;
use App\Entity\AiConversation;
use App\Entity\AiMessage;
use App\Entity\User;
use App\Enum\AiMessageRole;
use App\Repository\AiConversationRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class ConversationManagerTest extends TestCase
{
    public function testTitleFromCollapsesWhitespaceAndTruncates(): void
    {
        $this->assertSame('Called Jane at Acme', ConversationManager::titleFrom("  Called   Jane\nat Acme  "));
        $this->assertSame('New conversation', ConversationManager::titleFrom("   \n\t "));
        $this->assertSame('Short', ConversationManager::titleFrom('Short'));
    }

    public function testTitleFromAddsAnEllipsisWhenTooLong(): void
    {
        $title = ConversationManager::titleFrom(str_repeat('a', 100));

        $this->assertSame(60, mb_strlen($title));
        $this->assertStringEndsWith('…', $title);
        $this->assertSame(59, mb_strlen(rtrim($title, '…')));
    }

    public function testCreatePersistsAndFlushesWithADerivedTitle(): void
    {
        $user = $this->user(1);
        $persisted = [];

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');
        $entityManager->method('persist')->willReturnCallback(function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $manager = new ConversationManager($this->createMock(AiConversationRepository::class), $entityManager);

        $conversation = $manager->create($user, 'Called Jane at Acme');

        $this->assertSame($conversation, $persisted[0]);
        $this->assertSame($user, $conversation->getUser());
        $this->assertSame('Called Jane at Acme', $conversation->getTitle());
    }

    public function testLoadReturnsAnOwnedConversation(): void
    {
        $user = $this->user(1);
        $conversation = new AiConversation();
        $conversation->setUser($user);

        $repository = $this->createMock(AiConversationRepository::class);
        $repository->method('findOneForUser')->with(1, 7)->willReturn($conversation);

        $manager = new ConversationManager($repository, $this->createMock(EntityManagerInterface::class));

        $this->assertSame($conversation, $manager->load($user, 7));
    }

    public function testLoadThrowsWhenTheConversationIsNotOwned(): void
    {
        $repository = $this->createMock(AiConversationRepository::class);
        $repository->method('findOneForUser')->willReturn(null);

        $manager = new ConversationManager($repository, $this->createMock(EntityManagerInterface::class));

        try {
            $manager->load($this->user(1), 7);
            $this->fail('Expected a ChatException.');
        } catch (ChatException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
            $this->assertSame('Conversation not found.', $exception->getMessage());
        }
    }

    public function testNewTurnIdLooksLikeAUuid(): void
    {
        $manager = new ConversationManager(
            $this->createMock(AiConversationRepository::class),
            $this->createMock(EntityManagerInterface::class),
        );

        $turnId = $manager->newTurnId();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $turnId);
        $this->assertNotSame($turnId, $manager->newTurnId());
    }

    public function testAppendMessageLinksAndPersistsTheMessage(): void
    {
        $conversation = new AiConversation();
        $persisted = [];

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $manager = new ConversationManager($this->createMock(AiConversationRepository::class), $entityManager);

        $message = $manager->appendMessage(
            $conversation,
            AiMessageRole::Assistant,
            'turn-1',
            'Hello',
            [['id' => 'call_1']],
            null,
            'test/model',
        );

        $this->assertSame($message, $persisted[0]);
        $this->assertSame($conversation, $message->getConversation());
        $this->assertCount(1, $conversation->getMessages());
        $this->assertSame(AiMessageRole::Assistant, $message->getRole());
        $this->assertSame('turn-1', $message->getTurnId());
        $this->assertSame('Hello', $message->getContent());
        $this->assertSame([['id' => 'call_1']], $message->getToolCalls());
        $this->assertSame('test/model', $message->getModel());
    }

    private function user(int $id): User
    {
        $user = new User();
        $property = new ReflectionProperty($user, 'id');
        $property->setValue($user, $id);
        $user->setEmail('user' . $id . '@example.com')->setName('User ' . $id);

        return $user;
    }
}
