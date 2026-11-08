<?php

declare(strict_types=1);

namespace App\Ai;

use App\Entity\AiAction;
use App\Entity\AiConversation;
use App\Entity\AiMessage;

/**
 * Everything produced by one user prompt, including the tool round-trips it
 * triggered.
 */
final readonly class ChatTurnResult
{
    /**
     * @param list<AiMessage> $messages every message written during the turn (user, assistant and tool)
     * @param list<AiAction>  $actions  audit rows written during the turn
     */
    public function __construct(
        public AiConversation $conversation,
        public string $turnId,
        public array $messages,
        public array $actions,
    ) {
    }
}
