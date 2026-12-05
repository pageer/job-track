<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Ai\Tool\Tool;
use App\Ai\Tool\ToolExecutor;
use App\Ai\Tool\ToolRegistry;
use App\Entity\User;
use Mcp\Capability\Registry\Loader\LoaderInterface;
use Mcp\Capability\Registry\ReferenceHandler;
use Mcp\Capability\RegistryInterface;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\Tool as McpTool;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Bridges the AI tool catalog to MCP.
 *
 * One generic loader instead of one attribute-decorated adapter per tool: for
 * every Tool in the shared ToolRegistry (the same catalog the chat agent
 * uses) it registers an MCP tool whose inputSchema is the tool's own JSON
 * schema and whose handler delegates to ToolExecutor — the same transaction,
 * audit rows and error-as-result handling the chat agent gets.
 *
 * The handler closures are bound to ReferenceHandler's scope, which makes the
 * SDK pass them the raw argument bag instead of mapping it by parameter name.
 */
final class McpToolLoader implements LoaderInterface
{
    public function __construct(
        private ToolRegistry $toolRegistry,
        private ToolExecutor $toolExecutor,
        private McpToolRateLimiter $rateLimiter,
        private TokenStorageInterface $tokenStorage,
    ) {
    }

    public function load(RegistryInterface $registry): void
    {
        foreach ($this->toolRegistry->all() as $tool) {
            $registry->registerTool(
                new McpTool(
                    name: $tool->name(),
                    title: null,
                    inputSchema: $tool->schema(),
                    description: $tool->description(),
                    annotations: null,
                ),
                $this->handler($tool),
            );
        }
    }

    private function handler(Tool $tool): \Closure
    {
        $executor = $this->toolExecutor;
        $limiter = $this->rateLimiter;
        $tokenStorage = $this->tokenStorage;

        $closure = static function (array $arguments) use ($tool, $executor, $limiter, $tokenStorage): mixed {
            unset($arguments['_session'], $arguments['_request']);

            $user = $tokenStorage->getToken()?->getUser();
            if (!$user instanceof User) {
                throw new ToolCallException('Authentication required.');
            }

            $retryAfter = $limiter->consume((int) $user->getId());
            if (null !== $retryAfter) {
                throw new ToolCallException(
                    \sprintf('MCP rate limit exceeded. Try again in %d seconds.', $retryAfter),
                );
            }

            $turnId = McpToolLoader::newTurnId();
            $result = $executor->execute($tool, $user, null, $turnId, $arguments);

            // ToolExecutor encodes to JSON for the chat model; decode back so
            // MCP clients get structured content. A truncated payload fails to
            // decode and is sent as plain text instead.
            $data = json_decode($result['content'], true);

            // Expected domain/validation failures come back as a lone
            // {"error": …} result; surface them as MCP tool errors so clients
            // see isError: true instead of a success payload.
            if (
                \is_array($data)
                && isset($data['error']) && \is_string($data['error'])
                && 1 === \count($data)
            ) {
                throw new ToolCallException($data['error']);
            }

            return \is_array($data) ? $data : $result['content'];
        };

        return \Closure::bind($closure, null, ReferenceHandler::class);
    }

    public static function newTurnId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
