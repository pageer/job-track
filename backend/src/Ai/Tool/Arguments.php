<?php

declare(strict_types=1);

namespace App\Ai\Tool;

/**
 * Small, strict readers for tool arguments.
 *
 * Models occasionally send numbers as strings or omit optional keys; these
 * helpers normalise that while rejecting values that cannot be interpreted.
 */
final class Arguments
{
    /**
     * @param array<string, mixed> $args
     */
    public static function requiredString(array $args, string $key): string
    {
        $value = $args[$key] ?? null;
        if (!is_string($value) && !is_numeric($value)) {
            throw new \InvalidArgumentException(sprintf('The "%s" argument is required.', $key));
        }

        $value = trim((string) $value);
        if ('' === $value) {
            throw new \InvalidArgumentException(sprintf('The "%s" argument is required.', $key));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function optionalString(array $args, string $key): ?string
    {
        if (!array_key_exists($key, $args) || null === $args[$key]) {
            return null;
        }
        if (!is_string($args[$key]) && !is_numeric($args[$key])) {
            throw new \InvalidArgumentException(sprintf('The "%s" argument must be a string.', $key));
        }

        $value = trim((string) $args[$key]);

        return '' === $value ? null : $value;
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function requiredInt(array $args, string $key): int
    {
        $value = $args[$key] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        throw new \InvalidArgumentException(sprintf('The "%s" argument must be an integer.', $key));
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function optionalInt(array $args, string $key): ?int
    {
        if (!array_key_exists($key, $args) || null === $args[$key]) {
            return null;
        }
        if (is_int($args[$key])) {
            return $args[$key];
        }
        if (is_string($args[$key]) && ctype_digit($args[$key])) {
            return (int) $args[$key];
        }

        throw new \InvalidArgumentException(sprintf('The "%s" argument must be an integer.', $key));
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function optionalBool(array $args, string $key): ?bool
    {
        if (!array_key_exists($key, $args) || null === $args[$key]) {
            return null;
        }
        if (!is_bool($args[$key])) {
            throw new \InvalidArgumentException(sprintf('The "%s" argument must be a boolean.', $key));
        }

        return $args[$key];
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function requiredDate(array $args, string $key): \DateTimeImmutable
    {
        $date = self::optionalDate($args, $key);
        if (null === $date) {
            throw new \InvalidArgumentException(sprintf('The "%s" argument must be a date in YYYY-MM-DD format.', $key));
        }

        return $date;
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function optionalDate(array $args, string $key): ?\DateTimeImmutable
    {
        if (!array_key_exists($key, $args) || null === $args[$key] || '' === $args[$key]) {
            return null;
        }
        if (!is_string($args[$key])) {
            throw new \InvalidArgumentException(sprintf('The "%s" argument must be a date in YYYY-MM-DD format.', $key));
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $args[$key]);
        if (false === $date) {
            throw new \InvalidArgumentException(sprintf('The "%s" argument must be a date in YYYY-MM-DD format.', $key));
        }

        return $date;
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function limit(array $args, int $default = 20): int
    {
        $value = $args['limit'] ?? null;
        if (null === $value) {
            return $default;
        }
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new \InvalidArgumentException('The "limit" argument must be an integer.');
        }

        $limit = (int) $value;
        if ($limit < 1 || $limit > 50) {
            throw new \InvalidArgumentException('The "limit" argument must be between 1 and 50.');
        }

        return $limit;
    }

    /**
     * @param array<string, mixed> $args
     * @param list<string>         $keys
     *
     * @return array<string, mixed>
     */
    public static function allowlist(array $args, array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $args)) {
                $result[$key] = $args[$key];
            }
        }

        return $result;
    }
}
