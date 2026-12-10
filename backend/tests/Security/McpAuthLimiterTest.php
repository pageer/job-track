<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\McpAuthLimiter;
use App\Security\McpAuthLockedException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class McpAuthLimiterTest extends TestCase
{
    public function testAllowsRequestsBelowTheFailureLimit(): void
    {
        $limiter = $this->limiter(3);

        $limiter->recordFailure('203.0.113.1');
        $limiter->recordFailure('203.0.113.1');
        $limiter->assertAllowed('203.0.113.1');

        $this->addToAssertionCount(1);
    }

    public function testLocksTheIpAfterEnoughFailures(): void
    {
        $limiter = $this->limiter(2);

        $limiter->recordFailure('203.0.113.1');
        $limiter->recordFailure('203.0.113.1');

        try {
            $limiter->assertAllowed('203.0.113.1');
            $this->fail('Expected a McpAuthLockedException.');
        } catch (McpAuthLockedException $exception) {
            $this->assertGreaterThan(0, $exception->getRetryAfter());
        }
    }

    public function testLockoutIsPerIp(): void
    {
        $limiter = $this->limiter(2);

        $limiter->recordFailure('203.0.113.1');
        $limiter->recordFailure('203.0.113.1');
        $limiter->assertAllowed('203.0.113.2');

        $this->addToAssertionCount(1);
    }

    public function testSuccessfulRequestsDoNotConsumeTheWindow(): void
    {
        $limiter = $this->limiter(3);

        // One failure leaves two slots; any number of successful checks must
        // leave them intact for two more genuine failures.
        $limiter->recordFailure('203.0.113.1');
        $limiter->assertAllowed('203.0.113.1');
        $limiter->assertAllowed('203.0.113.1');
        $limiter->recordFailure('203.0.113.1');
        $limiter->recordFailure('203.0.113.1');

        $this->addToAssertionCount(1);
    }

    private function limiter(int $limit): McpAuthLimiter
    {
        return new McpAuthLimiter(
            new RateLimiterFactory(
                [
                    'id' => 'mcp_auth_fail',
                    'policy' => 'fixed_window',
                    'limit' => $limit,
                    'interval' => '15 minutes',
                ],
                new InMemoryStorage(),
            ),
        );
    }
}
