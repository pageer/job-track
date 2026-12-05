<?php

declare(strict_types=1);

namespace App\Tests\Ai;

use App\Ai\ChatPresenter;
use App\Entity\AiAction;
use App\Entity\AiConversation;
use App\Entity\AiMessage;
use App\Entity\User;
use App\Enum\AiActionOperation;
use App\Enum\AiMessageRole;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class ChatPresenterTest extends TestCase
{
    public function testConversationShape(): void
    {
        $conversation = new AiConversation();
        $this->setId($conversation, 12);
        $conversation->setUser($this->user())->setTitle('Called Jane');

        $presented = ChatPresenter::conversation($conversation);

        $this->assertSame(12, $presented['id']);
        $this->assertSame('Called Jane', $presented['title']);
        $this->assertSame($conversation->getCreatedAt()->format(\DateTimeInterface::ATOM), $presented['createdAt']);
        $this->assertSame($conversation->getUpdatedAt()->format(\DateTimeInterface::ATOM), $presented['updatedAt']);
    }

    public function testMessageShape(): void
    {
        $message = $this->message(AiMessageRole::Assistant, 'Added the contact.');
        $this->setId($message, 41);
        $message->setModel('test/model');

        $presented = ChatPresenter::message($message);

        $this->assertSame(41, $presented['id']);
        $this->assertSame('turn-1', $presented['turnId']);
        $this->assertSame('assistant', $presented['role']);
        $this->assertSame('Added the contact.', $presented['content']);
        $this->assertSame('test/model', $presented['model']);
        $this->assertSame($message->getCreatedAt()->format(\DateTimeInterface::ATOM), $presented['createdAt']);
    }

    public function testMessagesSkipsToolResultsAndEmptyAssistantMessages(): void
    {
        $presented = ChatPresenter::messages([
            $this->message(AiMessageRole::User, 'Called Jane today'),
            $this->message(AiMessageRole::Assistant, null),
            $this->message(AiMessageRole::Tool, '{"contact":{"id":9}}'),
            $this->message(AiMessageRole::Assistant, '   '),
            $this->message(AiMessageRole::Assistant, 'Added the contact.'),
        ]);

        $this->assertCount(2, $presented);
        $this->assertSame('user', $presented[0]['role']);
        $this->assertSame('assistant', $presented[1]['role']);
        $this->assertSame('Added the contact.', $presented[1]['content']);
    }

    public function testActionShape(): void
    {
        $action = new AiAction();
        $this->setId($action, 7);
        $action
            ->setConversation(new AiConversation())
            ->setUser($this->user())
            ->setTurnId('turn-1')
            ->setToolName('create_contact')
            ->setOperation(AiActionOperation::Create)
            ->setEntityType('contact')
            ->setEntityId(9)
            ->setTargetId(4)
            ->setSummary('Added a contact with Jane Doe')
            ->setChanges([['field' => 'description', 'before' => null, 'after' => 'Intro call']]);

        $presented = ChatPresenter::action($action);

        $this->assertSame(7, $presented['id']);
        $this->assertSame('turn-1', $presented['turnId']);
        $this->assertSame('create_contact', $presented['toolName']);
        $this->assertSame('create', $presented['operation']);
        $this->assertSame('contact', $presented['entityType']);
        $this->assertSame(9, $presented['entityId']);
        $this->assertSame(4, $presented['targetId']);
        $this->assertSame('Added a contact with Jane Doe', $presented['summary']);
        $this->assertSame([['field' => 'description', 'before' => null, 'after' => 'Intro call']], $presented['changes']);
    }

    public function testActionSummaryIsTruncatedToTheColumnLimit(): void
    {
        $action = new AiAction();
        $action->setSummary(str_repeat('あ', 300));

        $this->assertSame(255, mb_strlen($action->getSummary()));
    }

    public function testTurnCombinesConversationMessagesAndActions(): void
    {
        $conversation = new AiConversation();
        $this->setId($conversation, 12);
        $conversation->setUser($this->user())->setTitle('Called Jane');

        $action = new AiAction();
        $action
            ->setConversation($conversation)
            ->setUser($this->user())
            ->setTurnId('turn-1')
            ->setToolName('create_contact')
            ->setOperation(AiActionOperation::Create)
            ->setEntityType('contact');

        $turn = ChatPresenter::turn(
            $conversation,
            [$this->message(AiMessageRole::User, 'Called Jane today')],
            [$action],
        );

        $this->assertSame(12, $turn['conversation']['id']);
        $this->assertCount(1, $turn['messages']);
        $this->assertCount(1, $turn['actions']);
        $this->assertSame('create_contact', $turn['actions'][0]['toolName']);
    }

    private function user(): User
    {
        $user = new User();
        $this->setId($user, 1);
        $user->setEmail('user@example.com')->setName('User');

        return $user;
    }

    private function message(AiMessageRole $role, ?string $content): AiMessage
    {
        $message = new AiMessage();
        $message->setRole($role)->setContent($content)->setTurnId('turn-1');

        return $message;
    }

    private function setId(object $entity, int $id): void
    {
        $property = new ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }
}
