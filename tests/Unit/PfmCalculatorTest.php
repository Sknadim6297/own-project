<?php

namespace Tests\Unit;

use App\Services\Pfm\PfmCalculator;
use InvalidArgumentException;
use Tests\TestCase;

class PfmCalculatorTest extends TestCase
{
    private PfmCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new PfmCalculator;
    }

    public function test_mp_rejects_infinite_and_absurd_amounts(): void
    {
        foreach (['1e400', '1e30', 100_000_000_001] as $bad) {
            try {
                $this->calculator->calculate('monthly-money-planner', ['monthly_income' => $bad]);
                $this->fail('Expected rejection for '.$bad);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('too large', $e->getMessage());
            }
        }

        $ok = $this->calculator->calculate('monthly-money-planner', ['monthly_income' => 100_000_000_000]);
        $this->assertSame(100_000_000_000.0, $ok['result']['free_cash']);
    }

    public function test_mp_summary_signs_negative_free_cash_consistently(): void
    {
        $payload = $this->calculator->calculate('monthly-money-planner', [
            'monthly_income' => 10000,
            'essential_expenses' => 9000,
            'lifestyle_expenses' => 4000,
        ]);

        $this->assertStringStartsWith('Free cash −₹3,000.00', $payload['result']['summary']);
    }

    public function test_mp01_free_cash_and_savings_rate(): void
    {
        $payload = $this->calculator->calculate('monthly-money-planner', [
            'monthly_income' => 80000,
            'essential_expenses' => 50000,
            'lifestyle_expenses' => 0,
            'emis' => 0,
            'other_recurring' => 0,
            'investments' => 15000,
        ]);

        $this->assertSame(15000.0, $payload['result']['free_cash']);
        $this->assertSame(37.5, $payload['result']['savings_rate_percent']);
        $this->assertContains('savings_advisable', array_column($payload['result']['guidances'], 'code'));
        $this->assertSame('good', $payload['result']['metric_tones']['savings_rate']);
    }

    public function test_mp_blank_optional_fields_stay_null_and_cautions_fire(): void
    {
        $payload = $this->calculator->calculate('monthly-money-planner', [
            'monthly_income' => 100000,
            'essential_expenses' => 50000,
            'lifestyle_expenses' => 20000,
            'emis' => '',
            'other_recurring' => null,
            'investments' => 5000,
        ]);

        $this->assertNull($payload['normalized']['emis']);
        $this->assertNull($payload['normalized']['other_recurring']);
        $this->assertSame(70000.0, $payload['result']['total_expenses']);
        $this->assertContains('expense_caution', array_column($payload['result']['guidances'], 'code'));

        $highEmi = $this->calculator->calculate('monthly-money-planner', [
            'monthly_income' => 100000,
            'essential_expenses' => 20000,
            'lifestyle_expenses' => 10000,
            'emis' => 45000,
            'other_recurring' => '',
            'investments' => 5000,
        ]);
        $this->assertSame(45000.0, $highEmi['normalized']['emis']);
        $this->assertContains('emi_caution', array_column($highEmi['result']['guidances'], 'code'));
    }

    public function test_mp02_income_zero_is_blocked(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calculator->calculate('monthly-money-planner', [
            'monthly_income' => 0,
            'essential_expenses' => 1000,
            'lifestyle_expenses' => 0,
            'investments' => 0,
        ]);
    }

    public function test_nw01_net_worth(): void
    {
        $payload = $this->calculator->calculate('net-worth-calculator', [
            'cash' => 1000000,
            'loans' => 400000,
        ]);

        $this->assertSame(600000.0, $payload['result']['net_worth']);
        $this->assertSame(0.4, $payload['result']['debt_asset_ratio']);
    }

    public function test_nw02_zero_assets_skips_ratio(): void
    {
        $payload = $this->calculator->calculate('net-worth-calculator', [
            'cash' => 0,
            'loans' => 1000,
        ]);

        $this->assertNull($payload['result']['debt_asset_ratio']);
        $this->assertSame(-1000.0, $payload['result']['net_worth']);
    }

    public function test_nw03_blank_fields_normalize_to_zero(): void
    {
        $payload = $this->calculator->calculate('net-worth-calculator', [
            'cash' => '',
            'bank' => null,
            'mf' => 100.5,
            'loans' => '',
        ]);

        $this->assertSame(0.0, $payload['normalized']['cash']);
        $this->assertSame(0.0, $payload['normalized']['bank']);
        $this->assertSame(100.5, $payload['normalized']['mf']);
        $this->assertSame(0.0, $payload['normalized']['loans']);
        $this->assertSame(100.5, $payload['result']['net_worth']);
    }

    public function test_nw04_rejects_invalid_and_negative_amounts(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cash must be a number.');
        $this->calculator->calculate('net-worth-calculator', ['cash' => 'not-a-number']);
    }

    public function test_nw05_rejects_negative_liability(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Loans cannot be negative.');
        $this->calculator->calculate('net-worth-calculator', ['loans' => -50]);
    }

    public function test_ef01_and_ef02_target_and_shortfall(): void
    {
        $payload = $this->calculator->calculate('emergency-fund-calculator', [
            'monthly_expenses' => 45000,
            'coverage_months' => 6,
            'current_savings' => 150000,
            'monthly_saving_capacity' => 10000,
        ]);

        $this->assertSame(270000.0, $payload['result']['target_amount']);
        $this->assertSame(120000.0, $payload['result']['shortfall']);
        $this->assertSame(12.0, $payload['result']['months_to_target']);
    }

    public function test_fg01_zero_inflation_keeps_current_cost(): void
    {
        $payload = $this->calculator->calculate('financial-goal-calculator', [
            'goal_type' => 'custom',
            'current_cost' => 500000,
            'years' => 5,
            'inflation_percent' => 0,
            'expected_return_percent' => 10,
            'existing_savings' => 0,
        ]);

        $this->assertSame(500000.0, $payload['result']['required_corpus']);
    }

    public function test_fg02_zero_return_uses_corpus_over_months(): void
    {
        $payload = $this->calculator->calculate('financial-goal-calculator', [
            'goal_type' => 'home',
            'current_cost' => 120000,
            'years' => 1,
            'inflation_percent' => 0,
            'expected_return_percent' => 0,
            'existing_savings' => 0,
        ]);

        $this->assertSame(10000.0, $payload['result']['monthly_investment']);
    }

    public function test_de01_zero_rate_emi(): void
    {
        $payload = $this->calculator->calculate('debt-emi-calculator', [
            'principal' => 120000,
            'annual_rate_percent' => 0,
            'tenure_years' => 1,
            'extra_payment' => 0,
        ]);

        $this->assertSame(10000.0, $payload['result']['emi']);
    }

    public function test_de02_extra_payment_saves_interest(): void
    {
        $payload = $this->calculator->calculate('debt-emi-calculator', [
            'principal' => 500000,
            'annual_rate_percent' => 12,
            'tenure_years' => 5,
            'extra_payment' => 5000,
        ]);

        $this->assertGreaterThan(0, $payload['result']['interest_saved']);
        $this->assertGreaterThan(0, $payload['result']['months_saved']);
    }

    public function test_rt01_invalid_retirement_age(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calculator->calculate('retirement-calculator', [
            'current_age' => 40,
            'retirement_age' => 40,
            'life_expectancy' => 85,
            'current_monthly_expenses' => 50000,
            'inflation_percent' => 6,
            'pre_retirement_return_percent' => 10,
            'post_retirement_return_percent' => 6,
            'current_assets' => 0,
        ]);
    }

    public function test_in01_zero_inflation(): void
    {
        $payload = $this->calculator->calculate('inflation-calculator', [
            'current_amount' => 10000,
            'inflation_percent' => 0,
            'years' => 10,
        ]);

        $this->assertSame(10000.0, $payload['result']['future_cost']);
    }

    public function test_si01_zero_return_corpus(): void
    {
        $payload = $this->calculator->calculate('savings-investment-calculator', [
            'initial_amount' => 10000,
            'monthly_contribution' => 1000,
            'expected_return_percent' => 0,
            'years' => 1,
        ]);

        $this->assertSame(22000.0, $payload['result']['corpus']);
    }

    public function test_si02_monthly_zero_grows_initial_only(): void
    {
        $payload = $this->calculator->calculate('savings-investment-calculator', [
            'initial_amount' => 10000,
            'monthly_contribution' => 0,
            'expected_return_percent' => 12,
            'years' => 1,
        ]);

        $this->assertSame(0.0, $payload['result']['fv_contributions']);
        $this->assertGreaterThan(10000.0, $payload['result']['corpus']);
    }
}
