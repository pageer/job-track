<?php

declare(strict_types=1);

namespace App\Ai\Tool;

final class Dates
{
    public static function date(?\DateTimeImmutable $date): ?string
    {
        return $date?->format('Y-m-d');
    }

    public static function dateTime(?\DateTimeImmutable $date): ?string
    {
        return $date?->format('Y-m-d\TH:i:s');
    }
}
