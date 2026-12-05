<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\DomainValidationException;

/**
 * Strict http(s) URL validation shared by the HTTP API, the AI extractor and
 * the AI/MCP tools.
 *
 * filter_var(FILTER_VALIDATE_URL) alone accepts "javascript://…" URLs, so the
 * scheme is checked explicitly: values are only usable as links if they are
 * http(s). Anything else parses to null, or throws when the caller wants to
 * reject bad input instead of dropping it.
 */
final class WebUrl
{
    /**
     * @return array{scheme: string, host: string}|null
     */
    private static function parse(string $value): ?array
    {
        if (false === filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($value, PHP_URL_HOST));
        if (!in_array($scheme, ['http', 'https'], true) || '' === $host) {
            return null;
        }

        return ['scheme' => $scheme, 'host' => $host];
    }

    /**
     * Returns the trimmed URL when it is a usable http(s) link, else null.
     */
    public static function sanitize(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ('' === $value) {
            return null;
        }

        return null === self::parse($value) ? null : $value;
    }

    /**
     * Like sanitize(), but an explicit null means the caller may clear the
     * field; a non-empty value that is not a usable http(s) URL throws.
     *
     * @throws DomainValidationException
     */
    public static function requireValid(mixed $value): ?string
    {
        $url = self::sanitize($value);
        if (null === $url && self::nonEmpty($value)) {
            throw new DomainValidationException('The URL must start with http:// or https://.');
        }

        return $url;
    }

    private static function nonEmpty(mixed $value): bool
    {
        return is_string($value) && '' !== trim($value)
            || is_numeric($value);
    }
}
