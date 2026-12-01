<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Carries the seconds until an IP's auth-failure window slides open again, so
 * the authenticator can answer 429 with an exact Retry-After header.
 */
final class McpAuthLockedException extends AuthenticationException
{
    public function __construct(
        private readonly int $retryAfter,
    ) {
        parent::__construct('Too many failed authentication attempts.');
    }

    public static function forRetryAfter(int $seconds): static
    {
        return new self(max(1, $seconds));
    }

    public function getRetryAfter(): int
    {
        return $this->retryAfter;
    }
}
