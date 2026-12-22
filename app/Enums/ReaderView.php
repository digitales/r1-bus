<?php

namespace App\Enums;

/**
 * What the lock screen reader can show during a part of the school day.
 */
enum ReaderView: string
{
    case Buses = 'buses';
    case Week = 'week';
    case Today = 'today';
    case Tomorrow = 'tomorrow';

    public function label(): string
    {
        return match ($this) {
            self::Buses => 'Buses',
            self::Week => 'School week',
            self::Today => 'What today needs',
            self::Tomorrow => 'What is next',
        };
    }
}
