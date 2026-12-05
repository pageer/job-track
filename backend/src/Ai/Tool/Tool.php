<?php

declare(strict_types=1);

namespace App\Ai\Tool;

use App\Entity\User;

/**
 * A single capability exposed to the chat model (and, in Phase 2, to MCP).
 *
 * Implementations must build their own result arrays: never return Doctrine
 * entities, so internal fields (user, file paths) cannot leak to the model.
 */
interface Tool
{
    public function name(): string;

    public function description(): string;

    /**
     * JSON Schema for the tool arguments (a `type: object` schema).
     *
     * @return array<string, mixed>
     */
    public function schema(): array;

    /**
     * @param array<string, mixed> $args
     *
     * @throws \InvalidArgumentException      when the arguments are malformed
     * @throws \App\Exception\DomainValidationException when a domain rule is broken
     */
    public function __invoke(User $user, array $args): ToolResult;
}
