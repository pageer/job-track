<?php

declare(strict_types=1);

namespace App\Ai;

use App\Entity\AiConversation;
use App\Entity\AiMessage;
use App\Entity\User;
use App\Enum\AiMessageRole;
use App\Repository\AiConversationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Owns conversation lifecycle and message writes for the chat agent.
 *
 * Persistence is explicit (`persist`) but flushing is left to the caller so a
 * turn can be flushed at meaningful boundaries.
 */
class ConversationManager
{
    private const TITLE_LENGTH = 60;

    public function __construct(
        private AiConversationRepository $conversationRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws ChatException when the conversation does not exist or belongs to another user
     */
    public function load(User $user, int $conversationId): AiConversation
    {
        $conversation = $this->conversationRepository->findOneForUser((int) $user->getId(), $conversationId);
        if (null === $conversation) {
            throw ChatException::notFound('Conversation not found.');
        }

        return $conversation;
    }

    /**
     * Creates and flushes a conversation so its id is available for message writes.
     */
    public function create(User $user, string $firstMessage): AiConversation
    {
        $conversation = new AiConversation();
        $conversation->setUser($user)->setTitle(self::titleFrom($firstMessage));

        $this->entityManager->persist($conversation);
        $this->entityManager->flush();

        return $conversation;
    }

    public static function titleFrom(string $message): string
    {
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $message));
        if ('' === $normalized) {
            return 'New conversation';
        }
        if (mb_strlen($normalized) <= self::TITLE_LENGTH) {
            return $normalized;
        }

        return rtrim(mb_substr($normalized, 0, self::TITLE_LENGTH - 1)) . '…';
    }

    public function newTurnId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * @param list<array<string, mixed>>|null $toolCalls
     */
    public function appendMessage(
        AiConversation $conversation,
        AiMessageRole $role,
        string $turnId,
        ?string $content = null,
        ?array $toolCalls = null,
        ?string $toolCallId = null,
        ?string $model = null,
    ): AiMessage {
        $message = new AiMessage();
        $message
            ->setRole($role)
            ->setTurnId($turnId)
            ->setContent($content)
            ->setToolCalls($toolCalls)
            ->setToolCallId($toolCallId)
            ->setModel($model);

        $conversation->addMessage($message);
        $this->entityManager->persist($message);

        return $message;
    }
}
