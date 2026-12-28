<?php

return [

    // Terms, stops and bus times are personal, so they are typed into the admin
    // page and kept in school.json on the private disk, not here.

    // Shared with the email worker. Inbound email is refused while this is empty.
    'inbound_secret' => env('SCHOOL_INBOUND_SECRET'),

    // The password Postmark sends with each email, when it is the one taking them in.
    'postmark_secret' => env('POSTMARK_INBOUND_SECRET'),

    // The address that Postmark or the worker takes email for. Each household's own address is
    // this one with a random part added, such as school+random@example.com.
    'inbound_address' => env('SCHOOL_INBOUND_ADDRESS'),

    // Raw emails are deleted after this long.
    'keep_emails_days' => 90,

    // Most emails kept at once. The oldest go first.
    'max_emails' => 100,

    // The same for emails that were not read, because anyone can send one.
    'max_ignored_emails' => 20,

    // Longest email text kept and sent to the model.
    'max_email_characters' => 20000,

    // The same for the words in its attachments, all together.
    'max_attachment_characters' => 20000,

    // Longest text kept of an email that was not read.
    'max_ignored_characters' => 5000,

    // Most emails taken in a minute, counted apart for senders on the list and the rest.
    'max_emails_a_minute' => 20,

    // How many buses the reader shows. Each warning takes the place of one.
    'max_buses' => 5,

    'max_bus_warnings' => 2,

    // Seconds between the reader's wakes while buses are showing.
    'bus_refresh_seconds' => 60,

    // Longest the reader sleeps on a school day, so an approved change appears.
    'idle_refresh_seconds' => 1800,

];
