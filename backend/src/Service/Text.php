<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Shared input normalization for domain services.
 */
final class Text
{
    public static function nullableString(mixed $value): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return (string) $value;
    }
}
