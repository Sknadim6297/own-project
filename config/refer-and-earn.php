<?php

return [
    // The controller and navigation also require APP_ENV=local.
    'preview_enabled' => env('REFER_AND_EARN_PREVIEW_ENABLED', true),

    // Approved display defaults. These do not authorize discounts or credit.
    'friend_discount_rupees' => 100,
    'inviter_reward_rupees' => 100,
    'max_credit_per_payment_rupees' => 100,
    'credit_validity_months' => 12,
];
