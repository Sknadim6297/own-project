<?php

namespace App\Services\Professional;

use App\Models\Admin;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\ProfessionalPlanPurchase;
use App\Notifications\PlanPurchaseNotification;
use App\Services\Payments\RazorpayPaymentGuard;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Razorpay\Api\Errors\SignatureVerificationError;

/**
 * Professional subscription catalogue, purchase and activation.
 * Eligibility and Razorpay amounts follow Professional\PlanController.
 */
class ProfessionalPlanManager
{
    public function __construct(private readonly RazorpayPaymentGuard $payments)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function cataloguePayload(Professional $professional): array
    {
        $state = $this->eligibilityState($professional);

        return [
            'plans' => $state['plans']->map(fn (Plan $plan) => $this->presentPlan($plan, $state))->values(),
            'current_plan' => $state['current'] ? $this->presentPurchase($state['current']) : null,
            'has_expired_plan' => $state['has_expired_plan'],
            'pending_requests' => $this->pending($professional)->map(fn (ProfessionalPlanPurchase $row) => $this->presentPurchase($row))->values(),
            'subscription_history' => $this->history($professional)->map(fn (ProfessionalPlanPurchase $row) => $this->presentPurchase($row))->values(),
            'payment_methods' => $this->paymentMethods(),
            'tax' => [
                'gst_applied' => false,
                'note' => 'Website plan checkout charges the configured plan price. No separate GST line is calculated.',
            ],
            'flags' => $this->flags(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function currentPayload(Professional $professional): array
    {
        $current = ProfessionalPlanPurchase::with('plan')
            ->where('professional_id', $professional->id)
            ->whereRaw('LOWER(payment_status) = ?', ['success'])
            ->where(function ($query) {
                $query->whereNull('end_date')->orWhere('end_date', '>', Carbon::now());
            })
            ->orderByDesc('created_at')
            ->first();

        return [
            'current_plan' => $current ? $this->presentPurchase($current) : null,
            'pending_requests' => $this->pending($professional)->map(fn (ProfessionalPlanPurchase $row) => $this->presentPurchase($row))->values(),
            'subscription_history' => $this->history($professional)->map(fn (ProfessionalPlanPurchase $row) => $this->presentPurchase($row))->values(),
            'flags' => $this->flags(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboardSnapshot(Professional $professional): array
    {
        $current = ProfessionalPlanPurchase::getActivePlanForProfessional($professional->id);

        return [
            'has_active_plan' => (bool) $current,
            'plan_name' => $current?->plan_name,
            'status' => $current ? 'active' : 'none',
            'start_date' => optional($current?->start_date)?->format('d M Y'),
            'end_date' => optional($current?->end_date)?->format('d M Y'),
        ];
    }

    public function findEligiblePlan(Professional $professional, int $planId): Plan
    {
        $plan = $this->eligibilityState($professional)['plans']->firstWhere('id', $planId);
        if (! $plan) {
            throw new ProfessionalModuleException('This plan is not available for your account.', 404);
        }

        return $plan;
    }

    /**
     * @return array<string, mixed>
     */
    public function presentPlanDetails(Professional $professional, int $planId): array
    {
        $state = $this->eligibilityState($professional);
        $plan = $state['plans']->firstWhere('id', $planId);
        if (! $plan) {
            throw new ProfessionalModuleException('This plan is not available for your account.', 404);
        }

        return [
            'plan' => $this->presentPlan($plan, $state),
            'payable' => $this->payable($plan),
            'payment_methods' => $this->paymentMethods(),
            'current_plan' => $state['current'] ? $this->presentPurchase($state['current']) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function createRazorpayOrder(Professional $professional, int $planId): array
    {
        $plan = $this->findEligiblePlan($professional, $planId);
        if (! $this->payments->configured()) {
            throw new ProfessionalModuleException('Payment gateway configuration error. Please contact support.', 503);
        }

        $purchase = ProfessionalPlanPurchase::query()
            ->where('professional_id', $professional->id)
            ->where('plan_id', $plan->id)
            ->where('payment_method', 'razorpay')
            ->where('payment_status', 'pending')
            ->latest('id')
            ->first();

        if (! $purchase) {
            $purchase = $this->createPurchase($professional, $plan, 'razorpay', null);
        }

        $payable = $this->payable($plan);
        $api = $this->payments->api();
        $order = $api->order->create([
            'receipt' => 'plan_'.$purchase->id.'_'.time(),
            'amount' => $payable['paise'],
            'currency' => 'INR',
            'notes' => [
                'purchase_id' => $purchase->id,
                'plan_name' => $purchase->plan_name,
                'professional_id' => $purchase->professional_id,
            ],
        ]);

        $this->payments->rememberOrder($order['id'], [
            'source' => 'professional_plan',
            'user_id' => null,
            'professional_id' => $purchase->professional_id,
            'purchase_id' => $purchase->id,
            'paise' => $payable['paise'],
        ]);

        return [
            'purchase' => $this->presentPurchase($purchase->fresh('plan')),
            'payable' => $payable,
            'order' => [
                'id' => $order['id'],
                'amount' => (int) $order['amount'],
                'currency' => $order['currency'] ?? 'INR',
                'key' => config('services.razorpay.key'),
                'name' => 'YuktiOne',
                'description' => $plan->name,
                'prefill' => [
                    'name' => (string) $professional->name,
                    'email' => (string) $professional->email,
                    'contact' => (string) ($professional->phone ?? ''),
                ],
            ],
        ];
    }

    /**
     * @param  array{razorpay_payment_id: string, razorpay_order_id: string, razorpay_signature: string, purchase_id: int}  $payload
     * @return array<string, mixed>
     */
    public function verifyPayment(Professional $professional, array $payload): array
    {
        $purchase = ProfessionalPlanPurchase::with('plan')
            ->where('professional_id', $professional->id)
            ->find($payload['purchase_id']);

        if (! $purchase) {
            throw new ProfessionalModuleException('This purchase does not belong to your account.', 404);
        }

        if ($purchase->payment_status === 'success') {
            return [
                'already_confirmed' => true,
                'message' => 'Payment already confirmed.',
                'purchase' => $this->presentPurchase($purchase),
                'current_plan' => $this->currentPayload($professional)['current_plan'],
            ];
        }

        try {
            $this->payments->verifyCheckoutSignature([
                'razorpay_order_id' => $payload['razorpay_order_id'],
                'razorpay_payment_id' => $payload['razorpay_payment_id'],
                'razorpay_signature' => $payload['razorpay_signature'],
            ]);
        } catch (SignatureVerificationError $exception) {
            $purchase->update(['payment_status' => 'failed']);
            throw new ProfessionalModuleException('Payment verification failed. Please contact support.', 400);
        }

        $intent = $this->payments->recallOrder($payload['razorpay_order_id']);
        if (! is_array($intent) || (int) ($intent['purchase_id'] ?? 0) !== (int) $purchase->id
            || (int) ($intent['professional_id'] ?? 0) !== (int) $professional->id) {
            throw new ProfessionalModuleException('Payment order mismatch for this purchase.', 422);
        }

        $expectedPaise = (int) ($intent['paise'] ?? $this->payable($purchase->plan ?? new Plan(['price' => $purchase->price]))['paise']);
        if ($expectedPaise > 0) {
            $this->payments->assertCapturedAmount($payload['razorpay_payment_id'], $expectedPaise);
        }

        $duplicate = ProfessionalPlanPurchase::where('payment_id', $payload['razorpay_payment_id'])->first();
        if ($duplicate) {
            if ((int) $duplicate->professional_id !== (int) $professional->id) {
                throw new ProfessionalModuleException('This payment is already recorded on another account.', 409);
            }

            return [
                'already_confirmed' => true,
                'message' => 'Payment already confirmed.',
                'purchase' => $this->presentPurchase($duplicate->loadMissing('plan')),
                'current_plan' => $this->currentPayload($professional)['current_plan'],
            ];
        }

        $lock = Cache::lock('plan-verify:'.$payload['razorpay_order_id'], 30);
        if (! $lock->get()) {
            throw new ProfessionalModuleException('This payment is already being confirmed. Please wait a moment.', 409);
        }

        try {
            $this->activatePaidPurchase($purchase, $payload['razorpay_payment_id']);
            $this->payments->forgetOrder($payload['razorpay_order_id']);
        } finally {
            $lock->release();
        }

        $purchase->refresh()->load('plan');

        return [
            'already_confirmed' => false,
            'message' => 'Payment successful! Your plan is now active.',
            'purchase' => $this->presentPurchase($purchase),
            'current_plan' => $this->currentPayload($professional)['current_plan'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function createManualPurchase(Professional $professional, int $planId, ?UploadedFile $screenshot): array
    {
        $plan = $this->findEligiblePlan($professional, $planId);
        $path = $screenshot?->store('payment_screenshots', 'public');
        $purchase = $this->createPurchase($professional, $plan, 'manual', $path);

        return [
            'message' => 'Your purchase request has been submitted. Please wait for admin approval.',
            'purchase' => $this->presentPurchase($purchase->fresh('plan')),
        ];
    }

    public function findOwnedPurchase(Professional $professional, int $purchaseId): ProfessionalPlanPurchase
    {
        $purchase = ProfessionalPlanPurchase::with('plan')
            ->where('professional_id', $professional->id)
            ->find($purchaseId);

        if (! $purchase) {
            throw new ProfessionalModuleException('Purchase not found.', 404);
        }

        return $purchase;
    }

    public function markFailed(Professional $professional, int $purchaseId): ProfessionalPlanPurchase
    {
        $purchase = $this->findOwnedPurchase($professional, $purchaseId);
        if ($purchase->payment_status === 'success') {
            throw new ProfessionalModuleException('A confirmed subscription cannot be changed from the app.', 422);
        }
        if ($purchase->payment_status === 'pending' && $purchase->payment_method === 'razorpay') {
            $purchase->update(['payment_status' => 'failed']);
        }

        return $purchase->fresh('plan');
    }

    public function activatePaidPurchase(ProfessionalPlanPurchase $purchase, string $paymentId): void
    {
        $purchase->update([
            'payment_status' => 'success',
            'payment_id' => $paymentId,
        ]);

        ProfessionalPlanPurchase::where('professional_id', $purchase->professional_id)
            ->where('id', '!=', $purchase->id)
            ->where('payment_status', 'success')
            ->where(function ($query) {
                $query->whereNull('end_date')->orWhere('end_date', '>', Carbon::now());
            })
            ->update(['end_date' => Carbon::now()]);

        if (! $purchase->start_date) {
            $purchase->start_date = Carbon::now();
        }
        if (! $purchase->end_date && $purchase->plan && $purchase->plan->validity_days) {
            $purchase->end_date = Carbon::now()->addDays($purchase->plan->validity_days);
        }
        $purchase->save();
    }

    /**
     * @return array{plans: Collection<int, Plan>, current: ?ProfessionalPlanPurchase, has_expired_plan: bool}
     */
    private function eligibilityState(Professional $professional): array
    {
        $allPlans = Plan::active()->orderBy('order')->get();
        $current = ProfessionalPlanPurchase::getActivePlanForProfessional($professional->id);
        $purchased = ProfessionalPlanPurchase::where('professional_id', $professional->id)
            ->where('payment_status', 'success')
            ->get();

        $highestPlanOrder = 0;
        if ($purchased->count() > 0) {
            $highestPlanOrder = (int) $purchased
                ->map(function ($purchase) use ($allPlans) {
                    $plan = $allPlans->firstWhere('name', $purchase->plan_name);

                    return $plan ? $plan->order : 0;
                })
                ->max();
        }

        if ($purchased->count() > 0 && ! $current) {
            return ['plans' => $allPlans, 'current' => null, 'has_expired_plan' => true];
        }
        if ($current) {
            $currentOrder = $allPlans->firstWhere('name', $current->plan_name)?->order ?? 0;

            return [
                'plans' => $allPlans->filter(fn (Plan $plan) => $plan->order > $currentOrder)->values(),
                'current' => $current,
                'has_expired_plan' => false,
            ];
        }
        if ($highestPlanOrder > 0) {
            return [
                'plans' => $allPlans->filter(fn (Plan $plan) => $plan->order > $highestPlanOrder)->values(),
                'current' => null,
                'has_expired_plan' => false,
            ];
        }

        return ['plans' => $allPlans, 'current' => null, 'has_expired_plan' => false];
    }

    private function createPurchase(Professional $professional, Plan $plan, string $method, ?string $screenshot): ProfessionalPlanPurchase
    {
        $start = $method === 'manual' ? null : Carbon::now();
        $end = null;
        if ($method !== 'manual' && $plan->validity_days) {
            $end = Carbon::now()->addDays($plan->validity_days);
        }

        $purchase = ProfessionalPlanPurchase::create([
            'professional_id' => $professional->id,
            'plan_id' => $plan->id,
            'plan_name' => $plan->name,
            'price' => $plan->price,
            'features' => $plan->features,
            'lead_limit' => $plan->lead_limit,
            'leads_used' => 0,
            'payment_status' => 'pending',
            'payment_method' => $method,
            'payment_screenshot' => $screenshot,
            'start_date' => $start,
            'end_date' => $end,
        ]);

        foreach (Admin::all() as $admin) {
            $admin->notify(new PlanPurchaseNotification($purchase));
        }

        return $purchase;
    }

    /**
     * @return array{amount: float, paise: int, currency: string, gst: float, formatted: string}
     */
    private function payable(Plan $plan): array
    {
        $amount = round((float) $plan->price, 2);

        return [
            'amount' => $amount,
            'paise' => (int) round($amount * 100),
            'currency' => 'INR',
            'gst' => 0.0,
            'formatted' => $plan->formatted_price,
        ];
    }

    /**
     * @param  array{current: ?ProfessionalPlanPurchase, has_expired_plan: bool}  $state
     * @return array<string, mixed>
     */
    private function presentPlan(Plan $plan, array $state): array
    {
        $action = $state['current'] ? 'upgrade' : ($state['has_expired_plan'] ? 'renew' : 'choose');

        return [
            'id' => (int) $plan->id,
            'name' => $plan->name,
            'description' => $plan->description,
            'price' => round((float) $plan->price, 2),
            'formatted_price' => $plan->formatted_price,
            'lead_limit' => (int) $plan->lead_limit,
            'features' => is_array($plan->features) ? array_values($plan->features) : [],
            'validity_days' => $plan->validity_days ? (int) $plan->validity_days : null,
            'validity_label' => $plan->validity_days ? 'Valid for '.$plan->validity_days.' days' : 'No expiry specified',
            'order' => (int) $plan->order,
            'action' => $action,
            'action_label' => $action === 'upgrade' ? 'Upgrade to '.$plan->name : ($action === 'renew' ? 'Select '.$plan->name : 'Choose '.$plan->name),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentPurchase(ProfessionalPlanPurchase $purchase): array
    {
        $purchase->loadMissing('plan');
        $expired = $purchase->isExpired();
        $status = $expired ? 'expired' : ($purchase->payment_status === 'success' ? 'active' : $purchase->payment_status);
        $start = $purchase->start_date ?? ($purchase->payment_status === 'success' ? $purchase->created_at : null);

        return [
            'id' => (int) $purchase->id,
            'plan_id' => $purchase->plan_id ? (int) $purchase->plan_id : null,
            'plan_name' => $purchase->plan_name,
            'price' => round((float) $purchase->price, 2),
            'formatted_price' => $purchase->formatted_price,
            'features' => is_array($purchase->features) ? array_values($purchase->features) : [],
            'lead_limit' => (int) $purchase->lead_limit,
            'leads_used' => (int) $purchase->leads_used,
            'remaining_leads' => (int) $purchase->remaining_leads,
            'payment_status' => $purchase->payment_status,
            'status' => $status,
            'status_label' => $expired ? 'Expired' : ($purchase->payment_status === 'success' ? 'Active' : ucfirst((string) $purchase->payment_status)),
            'payment_method' => $purchase->payment_method,
            'payment_id' => $purchase->payment_id,
            'has_receipt' => filled($purchase->payment_screenshot),
            'start_date' => optional($start)?->format('d M Y'),
            'end_date' => optional($purchase->end_date)?->format('d M Y'),
            'validity_days' => $purchase->plan?->validity_days,
            'created_label' => optional($purchase->created_at)?->format('d M Y'),
            'admin_notes' => $purchase->admin_notes,
            'is_active' => $purchase->isActive(),
            'is_expired' => $expired,
        ];
    }

    /**
     * @return Collection<int, ProfessionalPlanPurchase>
     */
    private function pending(Professional $professional): Collection
    {
        return ProfessionalPlanPurchase::with('plan')
            ->where('professional_id', $professional->id)
            ->where('payment_status', 'pending')
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * @return Collection<int, ProfessionalPlanPurchase>
     */
    private function history(Professional $professional): Collection
    {
        return ProfessionalPlanPurchase::with('plan')
            ->where('professional_id', $professional->id)
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * @return list<array<string, string>>
     */
    private function paymentMethods(): array
    {
        return [
            ['id' => 'razorpay', 'label' => 'Razorpay', 'hint' => 'Pay with Cards, UPI, or Net Banking'],
            ['id' => 'manual', 'label' => 'Manual Payment', 'hint' => 'Admin approval required'],
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function flags(): array
    {
        return [
            'auto_renewal_supported' => false,
            'refund_supported' => false,
            'cancellation_supported' => false,
            'subscription_invoice_supported' => false,
            'settlement_supported' => false,
            'stripe_supported' => false,
            'gst_applied' => false,
        ];
    }
}
