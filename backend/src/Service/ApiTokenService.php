<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ApiToken;
use App\Entity\User;
use App\Exception\DomainValidationException;
use App\Repository\ApiTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Random\RandomException;

/**
 * Creates, verifies and regenerates MCP bearer tokens.
 *
 * The plaintext secret (a random 256-bit value, base64url-encoded behind a
 * "jtk_" prefix) exists only in the return value of generate()/regenerate()
 * and in whatever the user pastes into their MCP client config. Only the
 * SHA-256 hash is persisted.
 */
class ApiTokenService
{
    public const PREFIX = 'jtk_';

    /**
     * lastUsedAt is refreshed at most this often to avoid a write per request.
     */
    private const LAST_USED_GRANULARITY = 300;

    public function __construct(
        private ApiTokenRepository $tokenRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Returns the plaintext secret exactly once; the caller must show it to
     * the user now and never again.
     *
     * @throws RandomException when the platform CSPRNG is unavailable
     */
    public function generate(User $user, string $label, ?\DateTimeImmutable $expiresAt = null): ApiTokenWithSecret
    {
        $token = new ApiToken();
        $token->setUser($user)
            ->setLabel($label)
            ->setExpiresAt($expiresAt);

        return $this->mint($token);
    }

    /**
     * Replaces the secret of an existing token, keeping its label and user.
     * Returns the new plaintext secret exactly once.
     *
     * @throws RandomException when the platform CSPRNG is unavailable
     */
    public function regenerate(ApiToken $token, ?\DateTimeImmutable $expiresAt = null): ApiTokenWithSecret
    {
        if (null !== $expiresAt) {
            $token->setExpiresAt($expiresAt);
        }

        return $this->mint($token);
    }

    /**
     * Resolves a plaintext bearer credential to its token, or null when the
     * token is unknown, malformed or expired. Every rejection looks the same
     * to the caller — no distinguishing signal is returned.
     */
    public function verify(string $plaintext): ?ApiToken
    {
        if ('' === $plaintext || !str_starts_with($plaintext, self::PREFIX)) {
            return null;
        }

        $token = $this->tokenRepository->findByHash(hash('sha256', $plaintext));
        if (null === $token || $token->isExpired(new \DateTimeImmutable())) {
            return null;
        }

        $this->touchLastUsed($token);

        return $token;
    }

    /**
     * Parses an optional expiry expressed as a YYYY-MM-DD date into an
     * end-of-day timestamp. Null or empty input means no expiry. A value that
     * is not a date, or is already in the past, throws.
     *
     * @throws DomainValidationException
     */
    public static function parseExpiry(mixed $value): ?\DateTimeImmutable
    {
        if (null === $value || '' === $value) {
            return null;
        }

        if (!is_string($value)) {
            throw new DomainValidationException('The expiry must be a date (YYYY-MM-DD) in the future.');
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (false === $date) {
            throw new DomainValidationException('The expiry must be a date (YYYY-MM-DD) in the future.');
        }

        $endOfDay = $date->modify('+1 day -1 second');
        if ($endOfDay < new \DateTimeImmutable()) {
            throw new DomainValidationException('The expiry must be a date (YYYY-MM-DD) in the future.');
        }

        return $endOfDay;
    }

    private function touchLastUsed(ApiToken $token): void
    {
        $lastUsed = $token->getLastUsedAt();
        $now = new \DateTimeImmutable();
        if (null !== $lastUsed && $now->getTimestamp() - $lastUsed->getTimestamp() < self::LAST_USED_GRANULARITY) {
            return;
        }

        $token->setLastUsedAt($now);
        $this->entityManager->flush();
    }

    /**
     * @throws RandomException when the platform CSPRNG is unavailable
     */
    private function mint(ApiToken $token): ApiTokenWithSecret
    {
        $plaintext = self::PREFIX . $this->randomSecret();

        $token->setTokenHash(hash('sha256', $plaintext))
            ->setTokenPrefix(mb_substr($plaintext, 0, ApiToken::PREFIX_LENGTH));

        $this->entityManager->persist($token);
        $this->entityManager->flush();

        return new ApiTokenWithSecret($token, $plaintext);
    }

    /**
     * 32 random bytes, base64url-encoded (43 characters).
     *
     * @throws RandomException when the platform CSPRNG is unavailable
     */
    private function randomSecret(): string
    {
        $bytes = random_bytes(32);

        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
