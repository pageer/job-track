<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Enum\AiMessageRole;
use App\Repository\AiMessageRepository;

final class AiMessageRepositoryTest extends RepositoryTestCase
{
    public function testFindForConversationReturnsMessagesInOrder(): void
    {
        $user = $this->createUser();
        $conversation = $this->createAiConversation($user);
        $otherConversation = $this->createAiConversation($user, 'Other chat');
        $first = $this->createAiMessage($conversation, AiMessageRole::User, 'turn-1', 'First question');
        $second = $this->createAiMessage($conversation, AiMessageRole::Assistant, 'turn-1', 'First answer');
        $this->createAiMessage($otherConversation, AiMessageRole::User, 'turn-2', 'Other question');

        $result = (new AiMessageRepository($this->registry))->findForConversation((int) $conversation->getId());

        $this->assertCount(2, $result);
        $this->assertSame($first->getId(), $result[0]->getId());
        $this->assertSame($second->getId(), $result[1]->getId());
    }

    public function testFindForConversationHonoursTheLimit(): void
    {
        $user = $this->createUser();
        $conversation = $this->createAiConversation($user);
        $this->createAiMessage($conversation, AiMessageRole::User, 'turn-1', 'First question');
        $this->createAiMessage($conversation, AiMessageRole::Assistant, 'turn-1', 'First answer');

        $repository = new AiMessageRepository($this->registry);

        $this->assertCount(1, $repository->findForConversation((int) $conversation->getId(), 1));
        $this->assertCount(1, $repository->findForConversation((int) $conversation->getId(), 0));
    }

    public function testFindForTurnReturnsMessagesOfThatTurn(): void
    {
        $user = $this->createUser();
        $conversation = $this->createAiConversation($user);
        $first = $this->createAiMessage($conversation, AiMessageRole::User, 'turn-1', 'First question');
        $second = $this->createAiMessage($conversation, AiMessageRole::Assistant, 'turn-1', 'First answer');
        $this->createAiMessage($conversation, AiMessageRole::User, 'turn-2', 'Second question');

        $result = (new AiMessageRepository($this->registry))->findForTurn('turn-1');

        $this->assertCount(2, $result);
        $this->assertSame($first->getId(), $result[0]->getId());
        $this->assertSame($second->getId(), $result[1]->getId());
        $this->assertSame([], (new AiMessageRepository($this->registry))->findForTurn('turn-missing'));
    }
}
