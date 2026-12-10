<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;
use App\Exception\DomainValidationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Runs one tool call in its own transaction and converts expected failures
 * into tool-result errors. Write-tool actions are logged via Monolog rather
 * than stored in a database audit table.
 */
class ToolExecutor
{
    private const MAX_RESULT_LENGTH = 20000;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Runs one tool call inside its own transaction and logs audit entries.
     *
     * @param array<string, mixed> $args
     */
    public function execute(Tool $tool, User $user, string $turnId, array $args): string
    {
        // Expected failures (validation, unknown ids) must be caught INSIDE the
        // transactional callback: an exception escaping wrapInTransaction()
        // makes Doctrine roll back AND close the EntityManager, which would
        // crash the caller's next flush instead of returning an error result.
        try {
            return $this->entityManager->wrapInTransaction(function () use ($tool, $user, $turnId, $args): string {
                try {
                    $result = $tool($user, $args);

                    foreach ($result->actions as $draft) {
                        $this->logger->info('MCP tool write', [
                            'turnId' => $turnId,
                            'userId' => $user->getId(),
                            'tool' => $draft->toolName,
                            'operation' => $draft->operation->value,
                            'entityType' => $draft->entityType,
                            'entityId' => $draft->entityId,
                            'targetId' => $draft->targetId,
                            'summary' => $draft->summary,
                            'fields' => array_column($draft->changes, 'field'),
                        ]);
                    }

                    return $this->encode($result->data);
                } catch (DomainValidationException | \InvalidArgumentException $exception) {
                    return $this->encode(['error' => $exception->getMessage()]);
                }
            });
        } catch (DomainValidationException | \InvalidArgumentException $exception) {
            // Reached only if the callback itself failed before the tool ran;
            // kept so the contract (error-as-result) still holds.
            return $this->encode(['error' => $exception->getMessage()]);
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
