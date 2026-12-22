<?php

return [

    // The place is the first bus stop of the day on the timeline, so there is
    // nothing to set and no location here.

    // MET Norway asks for at least 3 hours between requests for a place outside
    // the Nordics, where it updates every 6.
    'cache_seconds' => 3 * 3600,

    // Longest the last good forecast is used while MET Norway is not answering.
    'stale_minutes' => 12 * 60,

    // An hour is wet with this much rain in millimetres.
    'wet_at' => 0.2,

    // What it feels like, in degrees.
    'cold_at' => 4,
    'hot_at' => 25,

];
