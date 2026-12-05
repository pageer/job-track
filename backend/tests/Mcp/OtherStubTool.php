<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Ai\Tool\Tool as ToolContract;
use App\Ai\Tool\ToolResult;
use App\Entity\User;

final class OtherStubTool implements ToolContract
{
    public function name(): string
    {
        return 'other_stub_tool';
    }

    public function description(): string
    {
        return 'Another stub tool.';
    }

    public function schema(): array
    {
        return ['type' => 'object'];
    }

    public function __invoke(User $user, array $args): ToolResult
    {
        return new ToolResult(['stub' => true]);
    }
}
