<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PfmCalculation;
use App\Models\Tool;
use App\Models\User;
use App\Services\Pfm\PfmCalculator;
use App\Services\Pfm\PfmRecorder;
use App\Support\Pfm\PfmCatalog;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Mobile PFM tools (all eight) — same PfmCalculator maths as the website.
 * Guests may calculate; save / history / delete require Sanctum auth.
 *
 * Route segment → tool_key mapping matches web.php PFM foreach keys.
 * Debt-EMI also remains available via DebtEmiController for backward compatibility.
 */
class PfmToolApiController extends Controller
{
    /** @var array<string, string> */
    public const ROUTE_TO_TOOL = [
        'money-planner' => 'monthly-money-planner',
        'net-worth' => 'net-worth-calculator',
        'emergency-fund' => 'emergency-fund-calculator',
        'financial-goal' => 'financial-goal-calculator',
        'debt-emi' => 'debt-emi-calculator',
        'retirement' => 'retirement-calculator',
        'inflation' => 'inflation-calculator',
        'savings-investment' => 'savings-investment-calculator',
    ];

    public function options(string $slug): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $meta = PfmCatalog::tool($toolKey) ?? [];

        $payload = [
            'status' => 'success',
            'open' => $this->toolIsOpen($toolKey),
            'login_required_to_save' => true,
            'tool_key' => $toolKey,
            'route_slug' => $slug,
            'name' => $meta['name'] ?? $toolKey,
            'description' => $meta['description'] ?? '',
            'content_version' => PfmCatalog::CONTENT_VERSION,
            'currency' => 'INR',
            'currency_symbol' => '₹',
            'disclaimer' => 'Educational estimate only. Not financial advice. Actual outcomes depend on your lender, market and personal situation.',
            'fields' => $this->fieldHints($toolKey),
        ];

        if ($toolKey === 'financial-goal-calculator') {
            $payload['goal_types'] = PfmCatalog::GOAL_TYPES;
        }

        if ($toolKey === 'savings-investment-calculator') {
            $payload['investment_frequencies'] = [
                'monthly' => 'Monthly',
                'quarterly' => 'Quarterly',
                'half_yearly' => 'Half-yearly',
                'yearly' => 'Yearly',
            ];
        }

        if ($toolKey === 'emergency-fund-calculator') {
            $payload['coverage_months_min'] = 1;
            $payload['coverage_months_max'] = 36;
        }

        return response()->json($payload);
    }

    public function calculate(Request $request, string $slug, PfmCalculator $calculator): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $this->assertOpen($toolKey);

        $data = $request->validate($this->validationRules($toolKey, false));
        $input = $this->extractInput($toolKey, $data);

        try {
            $payload = $calculator->calculate($toolKey, $input);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['calculate' => $e->getMessage()]);
        }

        $completionKey = isset($data['completion_key']) && is_string($data['completion_key'])
            ? strtolower($data['completion_key'])
            : (string) Str::uuid();

        return response()->json([
            'status' => 'success',
            'completion_key' => $completionKey,
            'tool_key' => $toolKey,
            'inputs' => $payload['normalized'],
            'result' => $payload['result'],
        ]);
    }

    public function save(Request $request, string $slug, PfmCalculator $calculator, PfmRecorder $recorder): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $user = $this->customer($request);
        $this->assertOpen($toolKey);
        Auth::guard('user')->setUser($user);

        $data = $request->validate($this->validationRules($toolKey, true));
        $input = $this->extractInput($toolKey, $data);

        try {
            $payload = $calculator->calculate($toolKey, $input);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['calculate' => $e->getMessage()]);
        }

        $record = $recorder->storePayload(
            (int) $user->id,
            $toolKey,
            strtolower($data['completion_key']),
            $payload['result'],
            $payload['normalized'],
            $request->boolean('as_draft')
        );

        return response()->json([
            'status' => 'success',
            'created' => $record->wasRecentlyCreated,
            'calculation' => $this->presentRecord($record),
        ], $record->wasRecentlyCreated ? 201 : 200);
    }

    public function history(Request $request, string $slug): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $user = $this->customer($request);

        $paginator = PfmCalculation::query()
            ->where('user_id', $user->id)
            ->where('tool_key', $toolKey)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(10);

        $items = collect($paginator->items())
            ->map(fn (PfmCalculation $row) => $this->presentHistoryItem($row))
            ->values();

        return response()->json([
            'status' => 'success',
            'tool_key' => $toolKey,
            'calculations' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, string $slug, int $id): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $user = $this->customer($request);
        $record = PfmCalculation::query()
            ->where('user_id', $user->id)
            ->where('tool_key', $toolKey)
            ->find($id);

        if ($record === null) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'Calculation not found.',
            ], 404));
        }

        return response()->json([
            'status' => 'success',
            'calculation' => $this->presentRecord($record),
        ]);
    }

    public function destroy(Request $request, string $slug, int $id): JsonResponse
    {
        $toolKey = $this->toolKey($slug);
        $user = $this->customer($request);
        $record = PfmCalculation::query()
            ->where('user_id', $user->id)
            ->where('tool_key', $toolKey)
            ->find($id);

        if ($record === null) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'Calculation not found.',
            ], 404));
        }

        $record->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Saved calculation deleted.',
        ]);
    }

    private function toolKey(string $slug): string
    {
        if (! isset(self::ROUTE_TO_TOOL[$slug])) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'Unknown PFM tool.',
            ], 404));
        }

        return self::ROUTE_TO_TOOL[$slug];
    }

    /**
     * @return array<string, mixed>
     */
    private function validationRules(string $toolKey, bool $forSave): array
    {
        $rules = match ($toolKey) {
            'monthly-money-planner' => [
                'monthly_income' => ['required', 'numeric'],
                'essential_expenses' => ['sometimes', 'nullable', 'numeric'],
                'lifestyle_expenses' => ['sometimes', 'nullable', 'numeric'],
                'emis' => ['sometimes', 'nullable', 'numeric'],
                'other_recurring' => ['sometimes', 'nullable', 'numeric'],
                'investments' => ['sometimes', 'nullable', 'numeric'],
            ],
            'net-worth-calculator' => [
                'cash' => ['sometimes', 'nullable', 'numeric'],
                'bank' => ['sometimes', 'nullable', 'numeric'],
                'fd' => ['sometimes', 'nullable', 'numeric'],
                'mf' => ['sometimes', 'nullable', 'numeric'],
                'stocks' => ['sometimes', 'nullable', 'numeric'],
                'gold' => ['sometimes', 'nullable', 'numeric'],
                'property' => ['sometimes', 'nullable', 'numeric'],
                'epf_nps' => ['sometimes', 'nullable', 'numeric'],
                'loans' => ['sometimes', 'nullable', 'numeric'],
                'credit_cards' => ['sometimes', 'nullable', 'numeric'],
                'other_debt' => ['sometimes', 'nullable', 'numeric'],
            ],
            'emergency-fund-calculator' => [
                'monthly_expenses' => ['required', 'numeric'],
                'coverage_months' => ['required', 'numeric'],
                'current_savings' => ['sometimes', 'nullable', 'numeric'],
                'monthly_saving_capacity' => ['sometimes', 'nullable', 'numeric'],
            ],
            'financial-goal-calculator' => [
                'goal_type' => ['sometimes', 'nullable', 'string'],
                'goal_name' => ['sometimes', 'nullable', 'string', 'max:120'],
                'current_cost' => ['required', 'numeric'],
                'years' => ['required', 'numeric'],
                'inflation_percent' => ['sometimes', 'nullable', 'numeric'],
                'expected_return_percent' => ['sometimes', 'nullable', 'numeric'],
                'existing_savings' => ['sometimes', 'nullable', 'numeric'],
            ],
            'debt-emi-calculator' => [
                'principal' => ['required', 'numeric'],
                'down_payment' => ['sometimes', 'nullable', 'numeric'],
                'annual_rate_percent' => ['required', 'numeric'],
                'tenure_years' => ['required', 'numeric'],
                'extra_payment' => ['sometimes', 'nullable', 'numeric'],
            ],
            'retirement-calculator' => [
                'current_age' => ['required', 'numeric'],
                'retirement_age' => ['required', 'numeric'],
                'life_expectancy' => ['required', 'numeric'],
                'current_monthly_expenses' => ['required', 'numeric'],
                'current_assets' => ['sometimes', 'nullable', 'numeric'],
                'inflation_percent' => ['sometimes', 'nullable', 'numeric'],
                'pre_retirement_return_percent' => ['sometimes', 'nullable', 'numeric'],
                'post_retirement_return_percent' => ['sometimes', 'nullable', 'numeric'],
                'planned_monthly_investment' => ['sometimes', 'nullable', 'numeric'],
            ],
            'inflation-calculator' => [
                'current_amount' => ['sometimes', 'nullable', 'numeric'],
                'inflation_percent' => ['required', 'numeric'],
                'years' => ['required', 'numeric'],
            ],
            'savings-investment-calculator' => [
                'initial_amount' => ['sometimes', 'nullable', 'numeric'],
                'contribution_amount' => ['sometimes', 'nullable', 'numeric'],
                'monthly_contribution' => ['sometimes', 'nullable', 'numeric'],
                'investment_frequency' => ['sometimes', 'nullable', 'string'],
                'expected_return_percent' => ['required', 'numeric'],
                'years' => ['required', 'numeric'],
            ],
            default => [],
        };

        $rules['completion_key'] = $forSave
            ? ['required', 'uuid']
            : ['sometimes', 'nullable', 'uuid'];

        if ($forSave) {
            $rules['as_draft'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function extractInput(string $toolKey, array $data): array
    {
        unset($data['completion_key'], $data['as_draft']);

        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function fieldHints(string $toolKey): array
    {
        return match ($toolKey) {
            'monthly-money-planner' => [
                'monthly_income' => 'Take-home monthly income (₹).',
                'essential_expenses' => 'Rent, groceries, utilities, etc.',
                'lifestyle_expenses' => 'Dining out, entertainment, etc.',
                'emis' => 'Loan EMIs.',
                'other_recurring' => 'Other recurring costs.',
                'investments' => 'Monthly investments / SIPs.',
            ],
            'net-worth-calculator' => [
                'cash' => 'Cash on hand.',
                'bank' => 'Bank balances.',
                'fd' => 'Fixed deposits.',
                'mf' => 'Mutual funds.',
                'stocks' => 'Stocks / equities.',
                'gold' => 'Gold / jewellery.',
                'property' => 'Property value.',
                'epf_nps' => 'EPF / NPS.',
                'loans' => 'Outstanding loans.',
                'credit_cards' => 'Credit card dues.',
                'other_debt' => 'Other liabilities.',
            ],
            'emergency-fund-calculator' => [
                'monthly_expenses' => 'Typical monthly expenses (₹).',
                'coverage_months' => 'Target months of expenses (1–36).',
                'current_savings' => 'Emergency savings already set aside.',
                'monthly_saving_capacity' => 'How much you can add monthly.',
            ],
            'financial-goal-calculator' => [
                'current_cost' => 'Today’s cost of the goal (₹).',
                'years' => 'Years until the goal.',
                'inflation_percent' => 'Expected inflation %.',
                'expected_return_percent' => 'Expected annual return %.',
                'existing_savings' => 'Already saved toward this goal.',
            ],
            'debt-emi-calculator' => [
                'principal' => 'Total purchase amount.',
                'down_payment' => 'Optional upfront payment.',
                'annual_rate_percent' => 'Annual interest rate %.',
                'tenure_years' => 'Loan tenure in years.',
                'extra_payment' => 'Optional extra monthly payment.',
            ],
            'retirement-calculator' => [
                'current_age' => 'Your current age.',
                'retirement_age' => 'Planned retirement age.',
                'life_expectancy' => 'Planning horizon age.',
                'current_monthly_expenses' => 'Current monthly expenses (₹).',
                'current_assets' => 'Retirement-earmarked assets.',
                'planned_monthly_investment' => 'Optional planned monthly investment.',
            ],
            'inflation-calculator' => [
                'current_amount' => 'Amount in today’s rupees.',
                'inflation_percent' => 'Annual inflation %.',
                'years' => 'Number of years.',
            ],
            'savings-investment-calculator' => [
                'initial_amount' => 'Starting corpus (₹).',
                'contribution_amount' => 'Contribution per frequency period.',
                'monthly_contribution' => 'Legacy monthly contribution key.',
                'investment_frequency' => 'monthly | quarterly | half_yearly | yearly.',
                'expected_return_percent' => 'Expected annual return %.',
                'years' => 'Investment horizon in years.',
            ],
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRecord(PfmCalculation $record): array
    {
        $inputs = is_array($record->inputs) ? $record->inputs : [];
        $outputs = is_array($record->outputs) ? $record->outputs : [];

        return [
            'id' => (int) $record->id,
            'tool_key' => $record->tool_key,
            'completion_key' => $record->completion_key,
            'title' => $record->title,
            'is_draft' => (bool) $record->is_draft,
            'summary' => (string) ($record->summary ?? ''),
            'inputs' => $inputs,
            'result' => $outputs,
            'created_at' => optional($record->created_at)?->toIso8601String(),
            'updated_at' => optional($record->updated_at)?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentHistoryItem(PfmCalculation $record): array
    {
        $outputs = is_array($record->outputs) ? $record->outputs : [];

        return [
            'id' => (int) $record->id,
            'tool_key' => $record->tool_key,
            'title' => $record->title,
            'is_draft' => (bool) $record->is_draft,
            'summary' => (string) ($record->summary ?? ($outputs['summary'] ?? '')),
            'updated_at' => optional($record->updated_at)?->toIso8601String(),
        ];
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    private function toolIsOpen(string $toolKey): bool
    {
        try {
            $tool = Tool::query()->where('slug', $toolKey)->first();
        } catch (\Throwable) {
            return true;
        }

        if (! $tool) {
            return true;
        }

        return $tool->canLaunch();
    }

    private function assertOpen(string $toolKey): void
    {
        if (! $this->toolIsOpen($toolKey)) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'This tool is not available right now.',
            ], 403));
        }
    }
}
