<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Strict YYYY-MM-DD parsing shared by the HTTP API and the AI/MCP tools.
 *
 * DateTimeImmutable::createFromFormat() normalises impossible dates instead of
 * rejecting them (2027-02-31 becomes March 3rd), so a parse only counts when
 * the value round-trips to exactly the same calendar date.
 */
final class IsoDate
{
    /**
     * Returns the parsed date, or null when the value is not exactly a valid
     * YYYY-MM-DD calendar date. Mixed input is deliberately tolerated because
     * request payloads and tool arguments are both untyped at this boundary.
     */
    public static function parse(mixed $value): ?\DateTimeImmutable
    {
        if (null === $value || '' === $value || !is_string($value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (false === $date) {
            return null;
        }

        return $date->format('Y-m-d') === $value ? $date : null;
    }
}
