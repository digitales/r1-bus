<?php

return [

    // Journeys are personal, so they are typed into the admin page and kept in
    // trains.json on the private disk, not here.

    // Departures are asked for at most this often per journey.
    'cache_seconds' => 45,

    // Longest the last good answer is used while National Rail is not answering.
    'stale_minutes' => 15,

    // How far ahead to look, in minutes. National Rail allows up to 120.
    'look_ahead_minutes' => 120,

    // National Rail sends at most 10 trains with their calling points.
    'max_trains' => 10,

    // How many the lock screen reader has room for.
    'max_on_reader' => 6,

    // Seconds between the reader's wakes while trains are showing, unless the
    // block says otherwise. It shows clock times, so nothing counts down.
    'reader_refresh_seconds' => 300,

];
