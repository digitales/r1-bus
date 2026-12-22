<?php

namespace App\Trains;

final readonly class Journey
{
    public function __construct(public Station $from, public Station $to) {}

    /**
     * What a timeline block keeps to say which journey it shows.
     */
    public function id(): string
    {
        return strtolower($this->from->crs.'-'.$this->to->crs);
    }

    public function heading(): string
    {
        return 'To '.$this->to->name;
    }
}
