<?php

namespace App\Enums;

/**
 * How large the lock screen reader's text is, picked on the website.
 */
enum TextSize: string
{
    case Standard = 'standard';
    case Large = 'large';
    case Largest = 'largest';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Times the standard size.
     */
    public function scale(): float
    {
        return match ($this) {
            self::Standard => 1.0,
            self::Large => 1.2,
            self::Largest => 1.4,
        };
    }
}
