<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Ai\Tool\Tool as ToolContract;
use App\Ai\Tool\ToolExecutor;
use App\Ai\Tool\ToolRegistry;
use App\Ai\Tool\ToolResult;
use App\Entity\User;
use App\Mcp\McpToolLoader;
use App\Mcp\McpToolRateLimiter;
use Mcp\Capability\RegistryInterface;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Tool;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class McpToolLoaderTest extends TestCase
{
    public function testLoadRegistersEveryCatalogToolWithItsSchema(): void
    {
        $registered = [];
        $registry = $this->createMock(RegistryInterface::class);
        $registry->method('registerTool')->willReturnCallback(
            function (Tool $tool, $handler) use (&$registered) {
                $registered[$tool->name] = [$tool, $handler];

                return $this->createMock(\Mcp\Capability\Registry\ToolReference::class);
            },
        );

        $this->loader([new StubTool(), new OtherStubTool()], null, null, $registry)->load($registry);

        $this->assertCount(2, $registered);
        $this->assertArrayHasKey('stub_tool', $registered);
        [$tool] = $registered['stub_tool'];
        $this->assertSame('A stub tool.', $tool->description);
        $this->assertSame(['type' => 'object', 'properties' => ['jobId' => ['type' => 'integer']]], $tool->inputSchema);
        $this->assertArrayHasKey('other_stub_tool', $registered);
    }

    public function testTheHandlerDelegatesToTheToolExecutorAndDecodesTheResult(): void
    {
        $executor = $this->createMock(ToolExecutor::class);
        $executor->expects($this->once())
            ->method('execute')
            ->with(
                $this->callback(fn (ToolContract $tool): bool => 'stub_tool' === $tool->name()),
                $this->callback(fn (User $user): bool => 1 === $user->getId()),
                null,
                $this->callback(fn (string $turnId): bool => 1 === preg_match('/^[0-9a-f-]{36}$/', $turnId)),
                $this->callback(fn (array $args): bool => ['jobId' => 9] === $args),
            )
            ->willReturn([
                'content' => '{"job":{"id":9,"status":"rejected"}}',
                'actions' => [],
            ]);

        $handler = $this->registeredHandler(new StubTool(), $executor);

        $result = $handler(['jobId' => 9, '_session' => 'session', '_request' => 'request']);

        $this->assertSame(['job' => ['id' => 9, 'status' => 'rejected']], $result);
    }

    public function testTheHandlerRequiresAnAuthenticatedUser(): void
    {
        $loader = new McpToolLoader(
            new ToolRegistry([new StubTool()]),
            $this->createMock(ToolExecutor::class),
            $this->nullLimiter(),
            new TokenStorage(),
        );

        $captured = null;
        $registry = $this->createMock(RegistryInterface::class);
        $registry->method('registerTool')->willReturnCallback(function (Tool $definition, $handler) use (&$captured) {
            $captured = $handler;

            return $this->createMock(\Mcp\Capability\Registry\ToolReference::class);
        });
        $loader->load($registry);

        $this->assertInstanceOf(\Closure::class, $captured);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Authentication required.');

        $captured([]);
    }

    public function testTheHandlerRejectsACallWhenTheRateLimitIsExhausted(): void
    {
        $limiter = $this->createMock(McpToolRateLimiter::class);
        $limiter->method('consume')->willReturn(90);

        $handler = $this->registeredHandler(
            new StubTool(),
            $this->createMock(ToolExecutor::class),
            $limiter,
        );

        try {
            $handler([]);
            $this->fail('Expected a ToolCallException.');
        } catch (ToolCallException $exception) {
            $this->assertStringContainsString('Try again in 90 seconds', $exception->getMessage());
        }
    }

    public function testTheHandlerSendsTruncatedExecutorOutputAsText(): void
    {
        $executor = $this->createMock(ToolExecutor::class);
        $executor->method('execute')->willReturn([
            'content' => '{"error": "truncat',
            'actions' => [],
        ]);

        $handler = $this->registeredHandler(new StubTool(), $executor);

        $this->assertSame('{"error": "truncat', $handler([]));
    }

    public function testTheHandlerSurfacesExecutorErrorsAsToolCallErrors(): void
    {
        $executor = $this->createMock(ToolExecutor::class);
        $executor->method('execute')->willReturn([
            'content' => '{"error":"Job not found."}',
            'actions' => [],
        ]);

        $handler = $this->registeredHandler(new StubTool(), $executor);

        try {
            $handler([]);
            $this->fail('Expected a ToolCallException.');
        } catch (ToolCallException $exception) {
            $this->assertSame('Job not found.', $exception->getMessage());
        }
    }

    public function testAnErrorKeyAmongOtherDataIsNotTreatedAsAFailure(): void
    {
        $executor = $this->createMock(ToolExecutor::class);
        $executor->method('execute')->willReturn([
            'content' => '{"job":{"id":9},"error":null}',
            'actions' => [],
        ]);

        $handler = $this->registeredHandler(new StubTool(), $executor);

        $this->assertSame(['job' => ['id' => 9], 'error' => null], $handler([]));
    }

    private function registeredHandler(
        ToolContract $tool,
        ToolExecutor $executor,
        ?McpToolRateLimiter $limiter = null,
    ): \Closure {
        $captured = null;
        $registry = $this->createMock(RegistryInterface::class);
        $registry->method('registerTool')->willReturnCallback(function (Tool $definition, $handler) use (&$captured) {
            $captured = $handler;

            return $this->createMock(\Mcp\Capability\Registry\ToolReference::class);
        });

        $this->loader(
            [$tool],
            $executor,
            $limiter ?? $this->nullLimiter(),
            $registry,
        )->load($registry);

        $this->assertInstanceOf(\Closure::class, $captured);

        return $captured;
    }

    /**
     * @param list<ToolContract> $tools
     */
    private function loader(
        array $tools,
        ?ToolExecutor $executor = null,
        ?McpToolRateLimiter $limiter = null,
        ?RegistryInterface $registry = null,
    ): McpToolLoader {
        return new McpToolLoader(
            new ToolRegistry($tools),
            $executor ?? $this->createMock(ToolExecutor::class),
            $limiter ?? $this->nullLimiter(),
            $this->tokenStorageWithUser(),
        );
    }

    private function nullLimiter(): McpToolRateLimiter
    {
        $limiter = $this->createMock(McpToolRateLimiter::class);
        $limiter->method('consume')->willReturn(null);

        return $limiter;
    }

    private function tokenStorageWithUser(): TokenStorage
    {
        $user = new User();
        $property = new ReflectionProperty($user, 'id');
        $property->setValue($user, 1);
        $user->setEmail('user@example.com')->setName('User');

        $storage = new TokenStorage();
        $storage->setToken(new UsernamePasswordToken($user, 'main', []));

        return $storage;
    }
}
