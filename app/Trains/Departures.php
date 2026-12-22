<?php

namespace App\Trains;

use Carbon\CarbonImmutable;

final readonly class Departures
{
    /**
     * @param  list<Train>  $trains  soonest first by the timetable, as on the station board
     */
    public function __construct(
        public array $trains,
        public CarbonImmutable $fetchedAt,
        public bool $stale,
    ) {}
}
