<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Repository\AiConversationRepository;

final class AiConversationRepositoryTest extends RepositoryTestCase
{
    public function testFindByUserReturnsOwnedConversationsNewestFirst(): void
    {
        $user = $this->createUser();
        $other = $this->createUser('other@example.com', 'Other');
        $older = $this->createAiConversation($user, 'Older chat');
        $this->setDateTime($older, 'updatedAt', '2026-11-01 10:00:00');
        $newer = $this->createAiConversation($user, 'Newer chat');
        $this->setDateTime($newer, 'updatedAt', '2026-11-06 10:00:00');
        $this->createAiConversation($other, 'Someone elses chat');

        $result = (new AiConversationRepository($this->registry))->findByUser((int) $user->getId());

        $this->assertCount(2, $result);
        $this->assertSame($newer->getId(), $result[0]->getId());
        $this->assertSame($older->getId(), $result[1]->getId());
    }

    public function testFindByUserHonoursTheLimit(): void
    {
        $user = $this->createUser();
        $this->createAiConversation($user, 'First chat');
        $this->createAiConversation($user, 'Second chat');

        $repository = new AiConversationRepository($this->registry);

        $this->assertCount(1, $repository->findByUser((int) $user->getId(), 1));
        $this->assertCount(1, $repository->findByUser((int) $user->getId(), 0));
    }

    public function testFindOneForUserReturnsAnOwnedConversation(): void
    {
        $user = $this->createUser();
        $conversation = $this->createAiConversation($user);

        $result = (new AiConversationRepository($this->registry))->findOneForUser(
            (int) $user->getId(),
            (int) $conversation->getId(),
        );

        $this->assertSame($conversation->getId(), $result?->getId());
    }

    public function testFindOneForUserReturnsNullForAnotherUsersConversation(): void
    {
        $owner = $this->createUser('owner@example.com', 'Owner');
        $other = $this->createUser('other@example.com', 'Other');
        $conversation = $this->createAiConversation($owner);

        $result = (new AiConversationRepository($this->registry))->findOneForUser(
            (int) $other->getId(),
            (int) $conversation->getId(),
        );

        $this->assertNull($result);
    }
}
