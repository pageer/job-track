<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ApiToken;

/**
 * The one-time pairing of a token entity with its plaintext secret. The
 * plaintext exists only for the lifetime of this object: whatever creates it
 * must show it to the user once and then let it go.
 */
final class ApiTokenWithSecret
{
    public function __construct(
        public readonly ApiToken $token,
        public readonly string $plaintext,
    ) {
    }
}
