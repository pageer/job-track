<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\AiAction;
use App\Entity\AiConversation;
use App\Entity\User;
use App\Exception\DomainValidationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Runs one tool call in its own transaction, records the resulting audit rows
 * and converts expected failures into tool-result errors for the model.
 */
class ToolExecutor
{
    private const MAX_RESULT_LENGTH = 20000;

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Runs one tool call inside its own transaction and records audit rows.
     *
     * @param array<string, mixed> $args
     * @param ?AiConversation      $conversation null for MCP calls, which run without a chat conversation
     *
     * @return array{content: string, actions: list<AiAction>}
     */
    public function execute(Tool $tool, User $user, ?AiConversation $conversation, string $turnId, array $args): array
    {
        // Expected failures (validation, unknown ids) must be caught INSIDE the
        // transactional callback: an exception escaping wrapInTransaction()
        // makes Doctrine roll back AND close the EntityManager, which would
        // crash the caller's next flush instead of returning an error result.
        try {
            return $this->entityManager->wrapInTransaction(function () use ($tool, $user, $conversation, $turnId, $args): array {
                try {
                    $result = $tool($user, $args);

                    $actions = [];
                    foreach ($result->actions as $draft) {
                        $action = new AiAction();
                        $action->setConversation($conversation)
                            ->setUser($user)
                            ->setTurnId($turnId)
                            ->setToolName($draft->toolName)
                            ->setOperation($draft->operation)
                            ->setEntityType($draft->entityType)
                            ->setEntityId($draft->entityId)
                            ->setTargetId($draft->targetId)
                            ->setSummary($draft->summary)
                            ->setChanges($draft->changes);

                        $this->entityManager->persist($action);
                        $actions[] = $action;
                    }

                    return [
                        'content' => $this->encode($result->data),
                        'actions' => $actions,
                    ];
                } catch (DomainValidationException | \InvalidArgumentException $exception) {
                    return [
                        'content' => $this->encode(['error' => $exception->getMessage()]),
                        'actions' => [],
                    ];
                }
            });
        } catch (DomainValidationException | \InvalidArgumentException $exception) {
            // Reached only if the callback itself failed before the tool ran;
            // kept so the contract (error-as-result) still holds.
            return [
                'content' => $this->encode(['error' => $exception->getMessage()]),
                'actions' => [],
            ];
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encode(array $data): string
    {
        try {
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException) {
            return '{"error":"Could not encode the tool result."}';
        }

        if (mb_strlen($json) > self::MAX_RESULT_LENGTH) {
            return mb_substr($json, 0, self::MAX_RESULT_LENGTH) . '…[truncated]';
        }

        return $json;
    }
}
