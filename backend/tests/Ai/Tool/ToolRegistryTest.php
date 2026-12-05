<?php

declare(strict_types=1);

namespace App\Tests\Ai\Tool;

use App\Ai\Tool\Tool;
use App\Ai\Tool\ToolRegistry;
use PHPUnit\Framework\TestCase;

final class ToolRegistryTest extends TestCase
{
    public function testDefinitionsExposeNameDescriptionAndSchema(): void
    {
        $registry = new ToolRegistry([
            $this->tool('first_tool', 'First description', ['type' => 'object', 'properties' => []]),
            $this->tool('second_tool', 'Second description', ['type' => 'object', 'properties' => []]),
        ]);

        $definitions = $registry->definitions();

        $this->assertCount(2, $definitions);
        $this->assertSame('function', $definitions[0]['type']);
        $this->assertSame('first_tool', $definitions[0]['function']['name']);
        $this->assertSame('First description', $definitions[0]['function']['description']);
        $this->assertSame(['type' => 'object', 'properties' => []], $definitions[0]['function']['parameters']);
        $this->assertSame('second_tool', $definitions[1]['function']['name']);
    }

    public function testGetReturnsAKnownToolAndNullOtherwise(): void
    {
        $tool = $this->tool('known', 'Known', ['type' => 'object']);
        $registry = new ToolRegistry([$tool]);

        $this->assertSame($tool, $registry->get('known'));
        $this->assertNull($registry->get('unknown'));
    }

    public function testAllReturnsEveryTool(): void
    {
        $first = $this->tool('first', 'First', ['type' => 'object']);
        $second = $this->tool('second', 'Second', ['type' => 'object']);
        $registry = new ToolRegistry([$first, $second]);

        $this->assertSame([$first, $second], $registry->all());
    }

    /**
     * @param array<string, mixed> $schema
     */
    private function tool(string $name, string $description, array $schema): Tool
    {
        return new class ($name, $description, $schema) implements Tool {
            /**
             * @param array<string, mixed> $schema
             */
            public function __construct(
                private string $toolName,
                private string $toolDescription,
                private array $schema,
            ) {
            }

            public function name(): string
            {
                return $this->toolName;
            }

            public function description(): string
            {
                return $this->toolDescription;
            }

            public function schema(): array
            {
                return $this->schema;
            }

            public function __invoke(\App\Entity\User $user, array $args): \App\Ai\Tool\ToolResult
            {
                return new \App\Ai\Tool\ToolResult([]);
            }
        };
    }
}
