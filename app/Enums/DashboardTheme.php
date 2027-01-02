<?php

namespace App\Enums;

/**
 * How a person's own dashboard looks. The looks themselves are in app.css,
 * under the same names.
 */
enum DashboardTheme: string
{
    case Classic = 'classic';
    case Lace = 'lace';
    case Large = 'large';
    case Board = 'board';
    case Picture = 'picture';

    /**
     * What someone who never chose gets.
     */
    public const DEFAULT = self::Classic;

    public function label(): string
    {
        return match ($this) {
            self::Classic => 'White and red',
            self::Lace => 'Loose Lace',
            self::Large => 'Big and clear',
            self::Board => 'Departure board',
            self::Picture => 'Picture',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Classic => 'Plain and compact',
            self::Lace => 'Our own colours, on cards',
            self::Large => 'Large, dark text in one column',
            self::Board => 'Bright on black, to read from across the room',
            self::Picture => 'Buses drive up to the stop, with a drawing for each thing to remember',
        };
    }

    /**
     * For the bar a phone draws around the page.
     */
    public function colour(): string
    {
        return match ($this) {
            self::Classic, self::Large => '#ffffff',
            self::Lace => '#2a1a5e',
            self::Board => '#0c0c0d',
            self::Picture => '#dff1fb',
        };
    }
}
