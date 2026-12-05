<?php

declare(strict_types=1);

namespace App\Mcp;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Per-user cap on MCP tool executions. Each tool call is one DB-backed
 * request, far cheaper than an assistant turn, but the endpoint is
 * internet-facing, so a valid stolen token can't be driven hard.
 */
class McpToolRateLimiter
{
    public function __construct(
        #[Autowire(service: 'limiter.mcp_tool_hour')]
        private RateLimiterFactory $hourLimiter,
    ) {
    }

    /**
     * Returns null when the call may proceed, or the number of seconds until
     * the sliding window frees up.
     */
    public function consume(int $userId): ?int
    {
        $limit = $this->hourLimiter->create('user-' . $userId)->consume();
        if ($limit->isAccepted()) {
            return null;
        }

        return max(0, $limit->getRetryAfter()->getTimestamp() - time());
    }
}
