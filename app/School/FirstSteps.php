<?php

namespace App\School;

use App\Services\StopList;
use App\Trains\TrainStore;

/**
 * Whether a household still has everything to set up.
 */
final class FirstSteps
{
    public function __construct(private SchoolStore $school, private StopList $stops, private TrainStore $trains) {}

    public function needed(): bool
    {
        return $this->school->rawSettings() === null && $this->stops->all() === [] && $this->trains->journeys() === [];
    }
}
