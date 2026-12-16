<?php

return [
    // The controller and navigation also require APP_ENV=local.
    'preview_enabled' => env('REFER_AND_EARN_PREVIEW_ENABLED', true),
    'invitation_preview_enabled' => env('REFER_AND_EARN_INVITATION_PREVIEW_ENABLED', false),
    // Deliberately hard-disabled until financial policy and launch approval.
    'financial_settlement_enabled' => false,
];
