<?php

namespace App\Trains;

final readonly class Station
{
    /**
     * @param  string  $crs  the three letter code National Rail knows it by
     */
    public function __construct(public string $crs, public string $name) {}

    public function label(): string
    {
        return "{$this->name} ({$this->crs})";
    }
}
