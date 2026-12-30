<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Services\Booking\PrepaidSessionEntitlementService;
use App\Support\Booking\PrepaidEntitlementPolicy;
use Tests\TestCase;

class PrepaidPhase5bLifecycleTest extends TestCase
{
    public function test_prepaid_child_skips_completion_rewards(): void
    {
        $booking = new Booking([
            'session_plan_purchase_id' => 1,
            'is_prepaid_session' => true,
            'payment_status' => 'paid',
        ]);

        $this->assertTrue(app(PrepaidSessionEntitlementService::class)->shouldSkipCompletionRewards($booking));
    }

    public function test_pro_admin_flag_defaults_false(): void
    {
        $this->assertFalse(PrepaidEntitlementPolicy::proAdminEnabled());
    }
}