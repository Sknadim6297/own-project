<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Free meeting-link generator (Jitsi Meet)
    |--------------------------------------------------------------------------
    | Excel Row 17: meeting link generator from free software.
    | Jitsi Meet is open-source and needs no paid API key. Do not invent
    | Google Meet URLs — those require Workspace credentials.
    */
    'link_base' => rtrim((string) env('MEETING_LINK_BASE', 'https://meet.jit.si'), '/'),

    /*
    | Session timezone used for reminder scheduling and email display.
    */
    'timezone' => env('MEETING_TIMEZONE', 'Asia/Kolkata'),

    /*
    | Reminder offsets in minutes before the session start (email + dashboard).
    | Excel Row 18: badge / email before scheduled meetings.
    */
    'reminder_offsets_minutes' => [24 * 60, 60],
];
