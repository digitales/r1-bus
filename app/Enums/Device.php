<?php

namespace App\Enums;

/**
 * The gadgets a household can have. Everyone has the dashboard without one.
 */
enum Device: string
{
    case Reader = 'x4-pro';
    case R1 = 'r1';

    public function label(): string
    {
        return match ($this) {
            self::Reader => 'Xteink X4 Pro',
            self::R1 => 'Rabbit R1',
        };
    }

    public function about(): string
    {
        return match ($this) {
            self::Reader => 'An e-paper reader that shows buses, trains and the school week on its lock screen.',
            self::R1 => 'A pocket-sized gadget that shows live buses.',
        };
    }

    /**
     * Where it is set up in the admin.
     */
    public function route(): string
    {
        return match ($this) {
            self::Reader => 'reader.setup',
            self::R1 => 'r1',
        };
    }
}
