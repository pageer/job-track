<?php

declare(strict_types=1);

namespace App\Ai\Tool;

/**
 * Explicit catalog of tools. The same registry feeds OpenRouter's `tools`
 * array today and can be bridged to MCP capabilities in Phase 2.
 */
final class ToolRegistry
{
    /**
     * @var array<string, Tool>
     */
    private array $tools = [];

    /**
     * @param list<Tool> $tools
     */
    public function __construct(array $tools)
    {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    public function get(string $name): ?Tool
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * @return list<Tool>
     */
    public function all(): array
    {
        return array_values($this->tools);
    }

    /**
     * OpenAI/OpenRouter function-tool definitions.
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(): array
    {
        return array_map(static fn (Tool $tool): array => [
            'type' => 'function',
            'function' => [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => $tool->schema(),
            ],
        ], array_values($this->tools));
    }
}
