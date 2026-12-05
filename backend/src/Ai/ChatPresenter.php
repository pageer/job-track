<?php

declare(strict_types=1);

namespace App\Ai;

use App\Entity\AiAction;
use App\Entity\AiConversation;
use App\Entity\AiMessage;
use App\Enum\AiMessageRole;

/**
 * Builds the chat API wire format.
 *
 * The response arrays are deliberately hand-written: this is a stable public
 * contract and must not drift when entity serialization groups change.
 */
final class ChatPresenter
{
    /**
     * @return array{id: int|null, title: string, createdAt: string, updatedAt: string}
     */
    public static function conversation(AiConversation $conversation): array
    {
        return [
            'id' => $conversation->getId(),
            'title' => $conversation->getTitle(),
            'createdAt' => $conversation->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updatedAt' => $conversation->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array{id: int|null, turnId: string, role: string, content: string|null, model: string|null, createdAt: string}
     */
    public static function message(AiMessage $message): array
    {
        return [
            'id' => $message->getId(),
            'turnId' => $message->getTurnId(),
            'role' => $message->getRole()->value,
            'content' => $message->getContent(),
            'model' => $message->getModel(),
            'createdAt' => $message->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * Messages that belong in the visible thread: tool results are internal and
     * tool-call-only assistant messages carry no text.
     *
     * @param iterable<AiMessage> $messages
     *
     * @return list<array<string, mixed>>
     */
    public static function messages(iterable $messages): array
    {
        $visible = [];
        foreach ($messages as $message) {
            if (AiMessageRole::Tool === $message->getRole()) {
                continue;
            }
            if (null === $message->getContent() || '' === trim($message->getContent())) {
                continue;
            }

            $visible[] = self::message($message);
        }

        return $visible;
    }

    /**
     * @return array{id: int|null, turnId: string, toolName: string, operation: string, entityType: string, entityId: int|null, targetId: int|null, summary: string, changes: list<array{field: string, before: mixed, after: mixed}>, createdAt: string}
     */
    public static function action(AiAction $action): array
    {
        return [
            'id' => $action->getId(),
            'turnId' => $action->getTurnId(),
            'toolName' => $action->getToolName(),
            'operation' => $action->getOperation()->value,
            'entityType' => $action->getEntityType(),
            'entityId' => $action->getEntityId(),
            'targetId' => $action->getTargetId(),
            'summary' => $action->getSummary(),
            'changes' => $action->getChanges(),
            'createdAt' => $action->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param iterable<AiAction> $actions
     *
     * @return list<array<string, mixed>>
     */
    public static function actions(iterable $actions): array
    {
        $presented = [];
        foreach ($actions as $action) {
            $presented[] = self::action($action);
        }

        return $presented;
    }

    /**
     * @param iterable<AiMessage> $messages
     * @param iterable<AiAction>  $actions
     *
     * @return array<string, mixed>
     */
    public static function turn(AiConversation $conversation, iterable $messages, iterable $actions): array
    {
        return [
            'conversation' => self::conversation($conversation),
            'messages' => self::messages($messages),
            'actions' => self::actions($actions),
        ];
    }
}
