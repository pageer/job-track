<?php

declare(strict_types=1);

namespace App\Tests\Ai;

use App\Ai\ChatException;
use App\Ai\ChatRateLimiter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class ChatRateLimiterTest extends TestCase
{
    public function testConsumeAllowsRequestsBelowBothLimits(): void
    {
        $limiter = new ChatRateLimiter(
            $this->factory('hour', 2, '1 hour'),
            $this->factory('day', 5, '1 day'),
        );

        $limiter->consume(1);
        $limiter->consume(1);

        $this->addToAssertionCount(1);
    }

    public function testConsumeThrowsOnceTheHourlyLimitIsExhausted(): void
    {
        $limiter = new ChatRateLimiter(
            $this->factory('hour', 1, '1 hour'),
            $this->factory('day', 5, '1 day'),
        );

        $limiter->consume(1);

        try {
            $limiter->consume(1);
            $this->fail('Expected a ChatException.');
        } catch (ChatException $exception) {
            $this->assertSame(429, $exception->getStatusCode());
            $this->assertTrue($exception->isRetryable());
            $this->assertNotNull($exception->getRetryAfterSeconds());
            $this->assertGreaterThan(0, $exception->getRetryAfterSeconds());
        }
    }

    public function testConsumeThrowsOnceTheDailyLimitIsExhausted(): void
    {
        $limiter = new ChatRateLimiter(
            $this->factory('hour', 5, '1 hour'),
            $this->factory('day', 1, '1 day'),
        );

        $limiter->consume(1);

        $this->expectException(ChatException::class);
        $limiter->consume(1);
    }

    public function testConsumeWaitsForTheLongestExhaustedWindow(): void
    {
        // Hour has 1 request left, day has 1: the first consume burns both, so
        // the next must wait for the window that slides open last.
        $limiter = new ChatRateLimiter(
            $this->factory('hour', 1, '1 hour'),
            $this->factory('day', 1, '1 day'),
        );

        $limiter->consume(1);

        try {
            $limiter->consume(1);
            $this->fail('Expected a ChatException.');
        } catch (ChatException $exception) {
            $this->assertSame(429, $exception->getStatusCode());
            // The daily window outlasts the hourly one; the retry hint must
            // reflect the longer wait.
            $this->assertGreaterThan(
                3600,
                $exception->getRetryAfterSeconds(),
                'Retry-After must cover the daily window, not just the hourly one.',
            );
        }
    }
    public function testConsumeDoesNotBurnADailySlotOnceTheHourlyWindowRejected(): void
    {
        $limiter = new ChatRateLimiter(
            $this->factory('hour', 1, '1 hour'),
            $this->factory('day', 2, '1 day'),
        );

        // Exhausts the hourly window while the daily window still has slots.
        $limiter->consume(1);

        // Rejected on the hourly window; the daily window must keep both slots.
        try {
            $limiter->consume(1);
            $this->fail('Expected a ChatException.');
        } catch (ChatException $exception) {
            $this->assertSame(429, $exception->getStatusCode());
            // Hourly resets within the hour; if the daily window had been
            // burned the retry would point past the next day boundary.
            $this->assertLessThanOrEqual(3600, $exception->getRetryAfterSeconds());
        }
    }

    public function testLimitsAreScopedPerUser(): void
    {
        $limiter = new ChatRateLimiter(
            $this->factory('hour', 1, '1 hour'),
            $this->factory('day', 5, '1 day'),
        );

        $limiter->consume(1);
        $limiter->consume(2);

        $this->addToAssertionCount(1);
    }

    private function factory(string $id, int $limit, string $interval): RateLimiterFactory
    {
        return new RateLimiterFactory(
            [
                'id' => $id,
                'policy' => 'sliding_window',
                'limit' => $limit,
                'interval' => $interval,
            ],
            new InMemoryStorage(),
        );
    }
}
