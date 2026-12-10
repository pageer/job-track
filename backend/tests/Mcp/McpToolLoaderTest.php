<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Ai\Tool\Tool as ToolContract;
use App\Ai\Tool\ToolExecutor;
use App\Entity\User;
use App\Mcp\McpToolLoader;
use App\Mcp\McpToolRateLimiter;
use App\Tests\EntityFactoryTrait;
use Mcp\Capability\Registry\ToolReference;
use Mcp\Capability\RegistryInterface;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Tool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class McpToolLoaderTest extends TestCase
{
    use EntityFactoryTrait;

    public function testLoadRegistersEveryCatalogToolWithItsSchema(): void
    {
        $registered = [];
        $registry = $this->registry($registered);
        $this->loader([$this->stubTool(), $this->stubTool('other_stub_tool')])->load($registry);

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
                $this->callback(fn (string $turnId): bool => 1 === preg_match('/^[0-9a-f-]{36}$/', $turnId)),
                $this->callback(fn (array $args): bool => ['jobId' => 9] === $args),
            )
            ->willReturn('{"job":{"id":9,"status":"rejected"}}');

        $handler = $this->registeredHandler($this->loader([$this->stubTool()], $executor));

        $this->assertSame(
            ['job' => ['id' => 9, 'status' => 'rejected']],
            $handler(['jobId' => 9, '_session' => 'session', '_request' => 'request']),
        );
    }

    public function testTheHandlerRequiresAnAuthenticatedUser(): void
    {
        $handler = $this->registeredHandler($this->loader([$this->stubTool()], tokenStorage: new TokenStorage()));

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Authentication required.');

        $handler([]);
    }

    public function testTheHandlerRejectsACallWhenTheRateLimitIsExhausted(): void
    {
        $limiter = $this->createMock(McpToolRateLimiter::class);
        $limiter->method('consume')->willReturn(90);

        $handler = $this->registeredHandler($this->loader([$this->stubTool()], limiter: $limiter));

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Try again in 90 seconds');

        $handler([]);
    }

    public function testTheHandlerSendsTruncatedExecutorOutputAsText(): void
    {
        $executor = $this->createMock(ToolExecutor::class);
        $executor->method('execute')->willReturn('{"error": "truncat');

        $handler = $this->registeredHandler($this->loader([$this->stubTool()], $executor));

        $this->assertSame('{"error": "truncat', $handler([]));
    }

    public function testTheHandlerSurfacesExecutorErrorsAsToolCallErrors(): void
    {
        $executor = $this->createMock(ToolExecutor::class);
        $executor->method('execute')->willReturn('{"error":"Job not found."}');

        $handler = $this->registeredHandler($this->loader([$this->stubTool()], $executor));

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Job not found.');

        $handler([]);
    }

    public function testAnErrorKeyAmongOtherDataIsNotTreatedAsAFailure(): void
    {
        $executor = $this->createMock(ToolExecutor::class);
        $executor->method('execute')->willReturn('{"job":{"id":9},"error":null}');

        $handler = $this->registeredHandler($this->loader([$this->stubTool()], $executor));

        $this->assertSame(['job' => ['id' => 9], 'error' => null], $handler([]));
    }

    /**
     * @param array<string, array{0: Tool, 1: \Closure}> $registered
     */
    private function registry(array &$registered): RegistryInterface
    {
        $registry = $this->createMock(RegistryInterface::class);
        $registry->method('registerTool')->willReturnCallback(
            function (Tool $tool, $handler) use (&$registered) {
                $registered[$tool->name] = [$tool, $handler];

                return $this->createStub(ToolReference::class);
            },
        );

        return $registry;
    }

    private function registeredHandler(McpToolLoader $loader): \Closure
    {
        $registered = [];
        $loader->load($this->registry($registered));

        return $registered[array_key_first($registered)][1];
    }

    private function stubTool(string $name = 'stub_tool'): ToolContract
    {
        $tool = $this->createStub(ToolContract::class);
        $tool->method('name')->willReturn($name);
        $tool->method('description')->willReturn('A stub tool.');
        $tool->method('schema')->willReturn(['type' => 'object', 'properties' => ['jobId' => ['type' => 'integer']]]);

        return $tool;
    }

    /**
     * @param list<ToolContract> $tools
     */
    private function loader(
        array $tools,
        ?ToolExecutor $executor = null,
        ?McpToolRateLimiter $limiter = null,
        ?TokenStorageInterface $tokenStorage = null,
    ): McpToolLoader {
        return new McpToolLoader(
            $tools,
            $executor ?? $this->createMock(ToolExecutor::class),
            $limiter ?? $this->nullLimiter(),
            $tokenStorage ?? $this->tokenStorageWithUser(),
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
        $storage = new TokenStorage();
        $storage->setToken(new UsernamePasswordToken($this->makeUser(1), 'main', []));

        return $storage;
    }
}
