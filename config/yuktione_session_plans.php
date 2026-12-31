<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Prepaid plan entitlement lifecycle (Phase 5A)
    |--------------------------------------------------------------------------
    |
    | When disabled, customer cancel on plan sessions only releases the calendar
    | slot (legacy). When enabled, eligible cancellations restore one session
    | to the prepaid plan per approved HTML policy (12-hour cutoff).
    |
    */
    'prepaid_entitlement_lifecycle_enabled' => (bool) env('YUKTIONE_PREPAID_ENTITLEMENT_LIFECYCLE', false),

    /** Hours before session start (IST) required to cancel with restoration or reschedule. */
    'prepaid_cutoff_hours' => (int) env('YUKTIONE_PREPAID_CANCEL_CUTOFF_HOURS', 12),

    'timezone' => 'Asia/Kolkata',

    /*
    |--------------------------------------------------------------------------
    | Phase 5B — professional / admin cancel, no-show, settlement review
    |--------------------------------------------------------------------------
    */
    'prepaid_pro_admin_lifecycle_enabled' => (bool) env('YUKTIONE_PREPAID_PRO_ADMIN_LIFECYCLE', false),

];