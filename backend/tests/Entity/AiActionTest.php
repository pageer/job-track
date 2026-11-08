<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\AiAction;
use App\Entity\AiConversation;
use App\Entity\User;
use App\Enum\AiActionOperation;
use PHPUnit\Framework\TestCase;

final class AiActionTest extends TestCase
{
    public function testDefaultsAreInitialized(): void
    {
        $action = new AiAction();

        $this->assertSame(AiActionOperation::Create, $action->getOperation());
        $this->assertSame([], $action->getChanges());
        $this->assertSame('', $action->getTurnId());
        $this->assertSame('', $action->getToolName());
        $this->assertSame('', $action->getEntityType());
        $this->assertNull($action->getEntityId());
    }

    public function testSettersRoundTrip(): void
    {
        $action = new AiAction();
        $conversation = new AiConversation();
        $user = new User();
        $changes = [['field' => 'description', 'before' => null, 'after' => 'Intro call']];

        $action
            ->setConversation($conversation)
            ->setUser($user)
            ->setTurnId('turn-1')
            ->setToolName('create_contact')
            ->setOperation(AiActionOperation::Update)
            ->setEntityType('contact')
            ->setEntityId(9)
            ->setSummary('Added a contact')
            ->setChanges($changes);

        $this->assertSame($conversation, $action->getConversation());
        $this->assertSame($user, $action->getUser());
        $this->assertSame('turn-1', $action->getTurnId());
        $this->assertSame('create_contact', $action->getToolName());
        $this->assertSame(AiActionOperation::Update, $action->getOperation());
        $this->assertSame('contact', $action->getEntityType());
        $this->assertSame(9, $action->getEntityId());
        $this->assertSame('Added a contact', $action->getSummary());
        $this->assertSame($changes, $action->getChanges());
    }
}
