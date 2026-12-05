<?php

declare(strict_types=1);

namespace App\Tests\Mcp;

use App\Mcp\McpToolRateLimiter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class McpToolRateLimiterTest extends TestCase
{
    public function testAllowsCallsBelowTheLimit(): void
    {
        $limiter = $this->limiter(2);

        $this->assertNull($limiter->consume(1));
        $this->assertNull($limiter->consume(1));
    }

    public function testReportsTheRetrySecondsOnceTheLimitIsExhausted(): void
    {
        $limiter = $this->limiter(2);

        $limiter->consume(1);
        $limiter->consume(1);

        $retryAfter = $limiter->consume(1);
        $this->assertNotNull($retryAfter);
        $this->assertGreaterThan(0, $retryAfter);
        $this->assertLessThanOrEqual(3600, $retryAfter);
    }

    public function testTheWindowIsPerUser(): void
    {
        $limiter = $this->limiter(1);

        $limiter->consume(1);
        $this->assertNull($limiter->consume(2));
    }

    private function limiter(int $limit): McpToolRateLimiter
    {
        return new McpToolRateLimiter(
            new RateLimiterFactory(
                [
                    'id' => 'mcp_tool_hour',
                    'policy' => 'sliding_window',
                    'limit' => $limit,
                    'interval' => '1 hour',
                ],
                new InMemoryStorage(),
            ),
        );
    }
}
