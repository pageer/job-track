<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Enum\AiActionOperation;

final class ActionDraft
{
    /**
     * @param list<array{field: string, before: mixed, after: mixed}> $changes
     */
    public function __construct(
        public readonly string $toolName,
        public readonly AiActionOperation $operation,
        public readonly string $entityType,
        public readonly ?int $entityId,
        public readonly string $summary,
        public readonly array $changes = [],
        public readonly ?int $targetId = null,
    ) {
    }
}
