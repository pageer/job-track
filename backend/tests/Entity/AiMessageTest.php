<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\AiConversation;
use App\Entity\AiMessage;
use App\Enum\AiMessageRole;
use PHPUnit\Framework\TestCase;

final class AiMessageTest extends TestCase
{
    public function testDefaultsAreInitialized(): void
    {
        $message = new AiMessage();

        $this->assertSame(AiMessageRole::User, $message->getRole());
        $this->assertSame('', $message->getTurnId());
        $this->assertNull($message->getContent());
        $this->assertNull($message->getToolCalls());
    }

    public function testSettersRoundTrip(): void
    {
        $message = new AiMessage();
        $conversation = new AiConversation();
        $toolCalls = [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'search_people', 'arguments' => '{}']]];

        $message
            ->setConversation($conversation)
            ->setRole(AiMessageRole::Assistant)
            ->setContent('Working on it')
            ->setToolCalls($toolCalls)
            ->setToolCallId('call_1')
            ->setModel('openrouter/free')
            ->setTurnId('turn-1');

        $this->assertSame($conversation, $message->getConversation());
        $this->assertSame(AiMessageRole::Assistant, $message->getRole());
        $this->assertSame('Working on it', $message->getContent());
        $this->assertSame($toolCalls, $message->getToolCalls());
        $this->assertSame('call_1', $message->getToolCallId());
        $this->assertSame('openrouter/free', $message->getModel());
        $this->assertSame('turn-1', $message->getTurnId());
    }
}
