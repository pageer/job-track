<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Ai\Tool\Tool as ToolContract;
use App\Ai\Tool\ToolResult;
use App\Entity\User;

final class StubTool implements ToolContract
{
    public function name(): string
    {
        return 'stub_tool';
    }

    public function description(): string
    {
        return 'A stub tool.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => ['jobId' => ['type' => 'integer']]];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        return new ToolResult(['stub' => true]);
    }
}
