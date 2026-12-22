<?php

return [

    // Terms, stops and bus times are personal, so they are typed into the admin
    // page and kept in school.json on the private disk, not here.

    // Shared with the email worker. Inbound email is refused while this is empty.
    'inbound_secret' => env('SCHOOL_INBOUND_SECRET'),

    // Raw emails are deleted after this long.
    'keep_emails_days' => 90,

    // Longest email text sent to the model.
    'max_email_characters' => 20000,

    // How many buses the reader shows. Each warning takes the place of one.
    'max_buses' => 5,

    'max_bus_warnings' => 2,

    // Seconds between the reader's wakes while buses are showing.
    'bus_refresh_seconds' => 60,

    // Longest the reader sleeps on a school day, so an approved change appears.
    'idle_refresh_seconds' => 1800,

];
