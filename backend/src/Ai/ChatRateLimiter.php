<?php

declare(strict_types=1);

namespace App\Ai;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Per-user throttle for assistant turns.
 *
 * Free OpenRouter models allow roughly 20 requests/minute and 50/day, so the
 * limits also protect the upstream budget.
 */
class ChatRateLimiter
{
    public function __construct(
        #[Autowire(service: 'limiter.ai_chat_hour')]
        private RateLimiterFactory $hourLimiter,
        #[Autowire(service: 'limiter.ai_chat_day')]
        private RateLimiterFactory $dayLimiter,
    ) {
    }

    /**
     * @throws ChatException when either window is exhausted
     */
    public function consume(int $userId): void
    {
        $retryAfter = $this->exhaustedSeconds($this->hourLimiter, $userId, false);
        $dayLimiter = $this->dayLimiter;

        if (null === $retryAfter) {
            // The hourly window accepted, so consume the daily window for real.
            $retryAfter = $this->exhaustedSeconds($dayLimiter, $userId, false);
        } else {
            // The hourly window already rejects this request; only PEEK the
            // daily window so a refused request does not burn a daily token,
            // and wait for whichever window slides open last.
            $dailyWait = $this->exhaustedSeconds($dayLimiter, $userId, true);
            $retryAfter = max($retryAfter, $dailyWait ?? 0);
        }

        if (null !== $retryAfter) {
            throw ChatException::rateLimited(
                'Too many assistant requests. Please try again later.',
                $retryAfter,
            );
        }
    }

    /**
     * @return int|null null when the window accepted, else the seconds until it slides open
     */
    private function exhaustedSeconds(RateLimiterFactory $factory, int $userId, bool $peekOnly): ?int
    {
        $limit = $factory->create('user-' . $userId)->consume($peekOnly ? 0 : 1);

        if ($peekOnly) {
            // A zero-token consume reports isAccepted() even on a full window;
            // the remaining balance is the reliable signal.
            return $limit->getRemainingTokens() <= 0
                ? max(0, $limit->getRetryAfter()->getTimestamp() - time())
                : null;
        }

        if ($limit->isAccepted()) {
            return null;
        }

        return max(0, $limit->getRetryAfter()->getTimestamp() - time());
    }
}
