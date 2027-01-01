<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Meeting-link provider
    |--------------------------------------------------------------------------
    | Default jitsi keeps Google Meet off until Workspace credentials exist.
    | Set MEETING_PROVIDER=google only after the central YuktiOne calendar is ready.
    | If Google is unavailable, Jitsi/manual links remain the fallback.
    */
    'provider' => strtolower((string) env('MEETING_PROVIDER', 'jitsi')),

    /*
    |--------------------------------------------------------------------------
    | Free meeting-link generator (Jitsi Meet)
    |--------------------------------------------------------------------------
    | Jitsi Meet is open-source and needs no paid API key. Do not invent
    | Google Meet URLs — those require Workspace credentials.
    */
    'link_base' => rtrim((string) env('MEETING_LINK_BASE', 'https://meet.jit.si'), '/'),

    /*
    | Session timezone used for reminder scheduling, Calendar events, and email display.
    */
    'timezone' => env('MEETING_TIMEZONE', 'Asia/Kolkata'),

    /*
    | Reminder offsets in minutes before the session start (email + dashboard).
    */
    'reminder_offsets_minutes' => [24 * 60, 60],

    'google' => [
        'calendar_id' => env('GOOGLE_CALENDAR_ID', ''),
        'credentials_path' => env('GOOGLE_CALENDAR_CREDENTIALS_PATH', ''),
        'impersonate' => env('GOOGLE_CALENDAR_IMPERSONATE', ''),
        // Local QA only. Ignored unless APP_ENV=local.
        'mock' => filter_var(env('MEETING_GOOGLE_MOCK', false), FILTER_VALIDATE_BOOLEAN),
    ],
];
