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
        $retryAfter = null;

        foreach ([$this->hourLimiter, $this->dayLimiter] as $factory) {
            $limit = $factory->create('user-' . $userId)->consume();
            if ($limit->isAccepted()) {
                continue;
            }

            $seconds = max(0, $limit->getRetryAfter()->getTimestamp() - time());
            $retryAfter = null === $retryAfter ? $seconds : min($retryAfter, $seconds);
        }

        if (null !== $retryAfter) {
            throw ChatException::rateLimited(
                'Too many assistant requests. Please try again later.',
                $retryAfter,
            );
        }
    }
}
