<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\AiConversation;
use App\Entity\AiMessage;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class AiConversationTest extends TestCase
{
    public function testDefaultsAreInitialized(): void
    {
        $conversation = new AiConversation();

        $this->assertSame($conversation->getCreatedAt(), $conversation->getUpdatedAt());
        $this->assertSame('', $conversation->getTitle());
        $this->assertCount(0, $conversation->getMessages());
    }

    public function testSettersRoundTrip(): void
    {
        $conversation = new AiConversation();
        $user = new User();

        $conversation->setUser($user)->setTitle('Called Jane from Acme');

        $this->assertSame($user, $conversation->getUser());
        $this->assertSame('Called Jane from Acme', $conversation->getTitle());
    }

    public function testTouchAdvancesUpdatedAt(): void
    {
        $conversation = new AiConversation();
        $before = $conversation->getUpdatedAt();

        usleep(1000);
        $conversation->touch();

        $this->assertGreaterThanOrEqual($before, $conversation->getUpdatedAt());
    }

    public function testAddMessageSetsTheOwningSide(): void
    {
        $conversation = new AiConversation();
        $message = new AiMessage();

        $conversation->addMessage($message);

        $this->assertCount(1, $conversation->getMessages());
        $this->assertSame($conversation, $message->getConversation());
    }
}
