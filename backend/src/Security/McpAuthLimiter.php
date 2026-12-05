<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Brute-force defense for MCP bearer-token auth.
 *
 * The tokens themselves are 256-bit random, so guessing is infeasible; this
 * limiter exists to blunt credential stuffing and to stop an attacker from
 * flooding the auth path (and the log) with junk. It is keyed by client IP:
 * failed authentications consume the window, and once it is exhausted every
 * request from that IP answers 429 until the window slides. Successful
 * requests never consume, so a legitimate user is never throttled — unless
 * their IP is shared with an attacker, which a hard lockout design would
 * punish far worse.
 */
class McpAuthLimiter
{
    public function __construct(
        #[Autowire(service: 'limiter.mcp_auth_fail')]
        private RateLimiterFactory $failLimiter,
    ) {
    }

    /**
     * @throws McpAuthLockedException when this IP has burned its failure window
     */
    public function assertAllowed(string $clientIp): void
    {
        // consume(0) is a peek: it never consumes, and reports how much room
        // is left in the failure window. A zero balance means the IP must wait
        // for the window to slide open.
        $limit = $this->failLimiter->create($clientIp)->consume(0);
        if ($limit->getRemainingTokens() <= 0) {
            $seconds = max(0, $limit->getRetryAfter()->getTimestamp() - time());

            throw McpAuthLockedException::forRetryAfter($seconds);
        }
    }

    /**
     * Records one failed authentication attempt against the client's IP.
     */
    public function recordFailure(string $clientIp): void
    {
        $this->failLimiter->create($clientIp)->consume();
    }
}
