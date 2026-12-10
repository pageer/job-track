<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Mcp\McpToolLoader;
use Mcp\Capability\RegistryInterface;
use Mcp\Schema\Tool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Proves the real service catalog, not a hand-built duplicate of
 * config/services.yaml, is what the MCP endpoint exposes.
 */
final class McpCatalogTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    public function testTheContainerCatalogExposesAllSixteenTools(): void
    {
        self::bootKernel();

        $registered = [];
        $registry = $this->createMock(RegistryInterface::class);
        $registry->method('registerTool')->willReturnCallback(
            function (Tool $tool, $handler) use (&$registered) {
                $registered[$tool->name] = [$tool, $handler];

                return $this->createMock(\Mcp\Capability\Registry\ToolReference::class);
            },
        );

        $loader = self::getContainer()->get(McpToolLoader::class);
        $loader->load($registry);

        $this->assertSame([
            'search_people',
            'get_person',
            'search_companies',
            'search_jobs',
            'get_job',
            'update_job',
            'create_job_note',
            'update_job_note',
            'list_job_activities',
            'get_job_activity',
            'create_person',
            'update_person',
            'create_contact',
            'update_contact',
            'create_job_activity',
            'update_job_activity',
        ], array_keys($registered));

        foreach ($registered as [$tool]) {
            $this->assertNotSame('', $tool->description);
            $this->assertSame('object', $tool->inputSchema['type'] ?? null);
            $this->assertFalse($tool->inputSchema['additionalProperties'] ?? null);
            foreach ($tool->inputSchema['required'] ?? [] as $required) {
                $this->assertArrayHasKey($required, $tool->inputSchema['properties'] ?? []);
            }
        }
    }
}
