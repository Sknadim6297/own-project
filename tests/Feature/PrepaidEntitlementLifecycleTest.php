<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Services\Booking\PrepaidSessionEntitlementService;
use Tests\TestCase;

class PrepaidEntitlementLifecycleTest extends TestCase
{
    public function test_prepaid_child_completion_skips_referral_rewards_hook(): void
    {
        $booking = new Booking([
            'session_plan_purchase_id' => 10,
            'session_plan_index' => 3,
            'is_prepaid_session' => true,
            'payment_status' => 'paid',
        ]);

        $this->assertTrue(app(PrepaidSessionEntitlementService::class)->shouldSkipCompletionRewards($booking));
    }
}