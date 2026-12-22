<?php

namespace App\Enums;

/**
 * What the lock screen reader can show during a part of the school day.
 */
enum ReaderView: string
{
    case Buses = 'buses';
    case Trains = 'trains';
    case Week = 'week';
    case Today = 'today';
    case Tomorrow = 'tomorrow';

    public function label(): string
    {
        return match ($this) {
            self::Buses => 'Buses',
            self::Trains => 'Trains',
            self::Week => 'School week',
            self::Today => 'What today needs',
            self::Tomorrow => 'What is next',
        };
    }

    /**
     * Whether it is a trip someone makes, which the rest of the day fits around.
     */
    public function isTravel(): bool
    {
        return $this === self::Buses || $this === self::Trains;
    }
}
