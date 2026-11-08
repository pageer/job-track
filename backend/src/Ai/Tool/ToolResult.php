<?php

declare(strict_types=1);

namespace App\Ai\Tool;

final class ToolResult
{
    /**
     * @param array<string, mixed> $data    hand-built payload returned to the model
     * @param list<ActionDraft>    $actions audit rows describing what changed
     */
    public function __construct(
        public readonly array $data,
        public readonly array $actions = [],
    ) {
    }
}
