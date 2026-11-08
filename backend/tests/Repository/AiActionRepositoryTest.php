<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Repository\AiActionRepository;

final class AiActionRepositoryTest extends RepositoryTestCase
{
    public function testFindForConversationReturnsActionsInOrder(): void
    {
        $user = $this->createUser();
        $conversation = $this->createAiConversation($user);
        $otherConversation = $this->createAiConversation($user, 'Other chat');
        $first = $this->createAiAction($conversation, $user, 'turn-1', 'person', 3);
        $second = $this->createAiAction($conversation, $user, 'turn-1', 'contact', 9);
        $this->createAiAction($otherConversation, $user, 'turn-2', 'person', 4);

        $result = (new AiActionRepository($this->registry))->findForConversation((int) $conversation->getId());

        $this->assertCount(2, $result);
        $this->assertSame($first->getId(), $result[0]->getId());
        $this->assertSame($second->getId(), $result[1]->getId());
    }

    public function testFindForTurnReturnsActionsOfThatTurn(): void
    {
        $user = $this->createUser();
        $conversation = $this->createAiConversation($user);
        $first = $this->createAiAction($conversation, $user, 'turn-1', 'person', 3);
        $second = $this->createAiAction($conversation, $user, 'turn-1', 'contact', 9);
        $this->createAiAction($conversation, $user, 'turn-2', 'person', 4);

        $repository = new AiActionRepository($this->registry);

        $result = $repository->findForTurn('turn-1');

        $this->assertCount(2, $result);
        $this->assertSame($first->getId(), $result[0]->getId());
        $this->assertSame($second->getId(), $result[1]->getId());
        $this->assertSame([], $repository->findForTurn('turn-missing'));
    }
}
