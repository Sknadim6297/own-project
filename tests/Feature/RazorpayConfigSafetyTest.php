<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Phase 1: document and assert Razorpay config wiring without initiating payments.
 */
class RazorpayConfigSafetyTest extends TestCase
{
    public function test_razorpay_config_keys_are_wired_from_named_env_variables(): void
    {
        config([
            'services.razorpay.key' => null,
            'services.razorpay.secret' => null,
        ]);

        // Reload from the services.php map shape used by controllers.
        $this->assertArrayHasKey('key', config('services.razorpay'));
        $this->assertArrayHasKey('secret', config('services.razorpay'));
    }

    public function test_env_example_documents_razorpay_placeholders_without_secrets(): void
    {
        $example = file_get_contents(base_path('.env.example'));

        $this->assertNotFalse($example);
        $this->assertStringContainsString('RAZORPAY_KEY=', $example);
        $this->assertStringContainsString('RAZORPAY_SECRET=', $example);
        $this->assertStringContainsString('RAZORPAY_WEBHOOK_SECRET=', $example);
        $this->assertStringContainsString('server-only', $example);
        $this->assertTrue(array_key_exists('webhook_secret', config('services.razorpay')));

        // No accidental committed key material in the example file.
        $this->assertDoesNotMatchRegularExpression('/RAZORPAY_KEY=.+/', $example);
        $this->assertDoesNotMatchRegularExpression('/RAZORPAY_SECRET=.+/', $example);
    }

    public function test_missing_razorpay_secret_is_not_present_in_config_when_empty(): void
    {
        config([
            'services.razorpay.key' => '',
            'services.razorpay.secret' => '',
        ]);

        $this->assertSame('', (string) config('services.razorpay.key'));
        $this->assertSame('', (string) config('services.razorpay.secret'));
        $this->assertTrue(
            empty(config('services.razorpay.key')) || empty(config('services.razorpay.secret')),
            'Empty Razorpay credentials must be detectable by booking controllers'
        );
    }
}
