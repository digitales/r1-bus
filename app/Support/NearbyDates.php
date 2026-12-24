<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The dates the site deals with: a few years either side of today. The screens
 * search day by day, so a mistyped year would keep them busy for a long time.
 */
final class NearbyDates
{
    private const YEARS = 5;

    public static function first(): string
    {
        return self::today()->subYears(self::YEARS)->format('Y-m-d');
    }

    public static function last(): string
    {
        return self::today()->addYears(self::YEARS)->format('Y-m-d');
    }

    public static function include(string $date): bool
    {
        return $date >= self::first() && $date <= self::last();
    }

    /**
     * Validation rules for a date, or a date and time, in this format.
     *
     * @return list<string>
     */
    public static function rules(string $format = 'Y-m-d'): array
    {
        return ["date_format:{$format}", 'after_or_equal:'.self::first(), 'before:'.self::today()->addYears(self::YEARS)->addDay()->format('Y-m-d')];
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('bus.timezone'))->startOfDay();
    }
}
