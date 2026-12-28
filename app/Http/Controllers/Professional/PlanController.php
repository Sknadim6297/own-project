<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\ProfessionalPlanPurchase;
use App\Models\Admin;
use App\Notifications\PlanPurchaseNotification;
use App\Services\Payments\CashfreeMerchantOrders;
use App\Services\Payments\ConsultationPaymentGateway;
use App\Services\Payments\PaymentGatewaySupport;
use App\Services\Payments\RazorpayPaymentGuard;
use App\Services\Professional\ProfessionalModuleException;
use App\Services\Professional\ProfessionalPlanManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

    class PlanController extends Controller
    {
        public function __construct(
            private readonly ConsultationPaymentGateway $payments,
            private readonly ProfessionalPlanManager $plans,
        ) {
        }

        public function index()
        {
            $professionalId = Auth::id();
            $allPlans = Plan::active()->orderBy('order')->get();
            
            // Get the currently active plan (not expired, successful payment)
            $currentPlan = ProfessionalPlanPurchase::getActivePlanForProfessional($professionalId);
            
            // Get all purchased plans (successful payment, regardless of expiry)
            $allPurchasedPlans = ProfessionalPlanPurchase::where('professional_id', $professionalId)
                ->where('payment_status', 'success')
                ->get();

            $pendingRequests = ProfessionalPlanPurchase::where('professional_id', $professionalId)
                ->where('payment_status', 'pending')
                ->orderBy('created_at', 'desc')
                ->get();

            $subscriptionHistory = ProfessionalPlanPurchase::where('professional_id', $professionalId)
                ->orderBy('created_at', 'desc')
                ->get();
            
            // Get the plan with the highest display order from all purchases
            $highestPlanOrder = 0;
            if ($allPurchasedPlans->count() > 0) {
                $highestPlanOrder = $allPurchasedPlans
                    ->map(function($purchase) use ($allPlans) {
                        // Find the plan object to get its order
                        $plan = $allPlans->firstWhere('name', $purchase->plan_name);
                        return $plan ? $plan->order : 0;
                    })
                    ->max();
            }
            
            // CASE 3: User has an expired plan (show all plans)
            if ($allPurchasedPlans->count() > 0 && !$currentPlan) {
                // User has purchased plans but none are currently active (all expired)
                $plans = $allPlans; // Show all plans
                $hasExpiredPlan = true;
            }
            // CASE 1: User has an active plan (show plans with higher order)
            elseif ($currentPlan) {
                $currentPlanOrder = $allPlans->firstWhere('name', $currentPlan->plan_name)?->order ?? 0;
                $plans = $allPlans->filter(function($plan) use ($currentPlanOrder) {
                    return $plan->order > $currentPlanOrder;
                });
                $hasExpiredPlan = false;
            }
            // CASE 2: User has multiple purchased plans (show plans with higher order than max)
            elseif ($highestPlanOrder > 0) {
                $plans = $allPlans->filter(function($plan) use ($highestPlanOrder) {
                    return $plan->order > $highestPlanOrder;
                });
                $hasExpiredPlan = false;
            }
            // No plans purchased - show all
            else {
                $plans = $allPlans;
                $hasExpiredPlan = false;
            }

            return view('professional.plans.index', compact(
                'plans', 
                'currentPlan', 
                'hasExpiredPlan',
                'allPurchasedPlans',
                'pendingRequests',
                'subscriptionHistory'
            ));
        }

        /**
         * Show purchase confirmation page
         */
        public function purchase($id)
        {
            $professional = Auth::guard('professional')->user();

            try {
                $plan = $this->plans->findEligiblePlan($professional, (int) $id);
            } catch (ProfessionalModuleException $exception) {
                return redirect()->route('professional.plans.index')->with('error', $exception->getMessage());
            }

            return view('professional.plans.purchase', compact('plan', 'professional'));
        }

        /**
         * Process the plan purchase
         */
        public function processPurchase(Request $request, $id)
        {
            try {
                $professional = Auth::guard('professional')->user();
                $plan = $this->plans->findEligiblePlan($professional, (int) $id);

                $validator = \Validator::make($request->all(), [
                    'payment_method' => 'required|in:razorpay,cashfree,stripe,manual',
                    'payment_screenshot' => 'nullable|image|mimes:jpeg,png,jpg|max:5120',
                ]);

                if ($validator->fails()) {
                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => false,
                            'errors' => $validator->errors()
                        ], 422);
                    }
                    return redirect()->back()->withErrors($validator)->withInput();
                }

                // Calculate end date if validity is set
                $startDate = Carbon::now();
                $endDate = null;
                if ($plan->validity_days) {
                    $endDate = Carbon::now()->addDays($plan->validity_days);
                }

            // Handle screenshot upload for manual payment
            $screenshotPath = null;
            if ($request->payment_method === 'manual' && $request->hasFile('payment_screenshot')) {
                $screenshotPath = $request->file('payment_screenshot')->store('payment_screenshots', 'public');
            }

            if ($request->payment_method === 'manual') {
                $startDate = null;
                $endDate = null;
            }

            // Create purchase record
            $purchase = ProfessionalPlanPurchase::create([
                'professional_id' => $professional->id,
                'plan_id' => $plan->id,
                'plan_name' => $plan->name,
                'price' => $plan->price,
                'features' => $plan->features,
                'lead_limit' => $plan->lead_limit,
                'leads_used' => 0,
                'payment_status' => 'pending',
                'payment_method' => $request->payment_method,
                'payment_screenshot' => $screenshotPath,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);

            // Notify all admins about the purchase
            $admins = Admin::all();
            foreach ($admins as $admin) {
                $admin->notify(new PlanPurchaseNotification($purchase));
            }

            // Redirect to payment gateway based on method
            if (in_array($request->payment_method, ['razorpay', 'cashfree'], true)) {
                return $this->initiateCashfreePayment($purchase);
            } elseif ($request->payment_method === 'stripe') {
                return $this->initiateStripePayment($purchase);
            } else {
                // Manual payment - wait for admin approval
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => true,
                        'redirect' => route('professional.plans.success', $purchase->id),
                        'message' => 'Your purchase request has been submitted. Please wait for admin approval.'
                    ]);
                }
                
                return redirect()->route('professional.plans.success', $purchase->id)
                    ->with('info', 'Your purchase request has been submitted. Please wait for admin approval.');
            }
            } catch (ProfessionalModuleException $exception) {
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => $exception->getMessage(),
                    ], $exception->status);
                }
                return redirect()->route('professional.plans.index')->with('error', $exception->getMessage());
            } catch (\Exception $e) {
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'An error occurred while processing your purchase. Please try again.'
                    ], 500);
                }
                return redirect()->back()->with('error', 'An error occurred while processing your purchase. Please try again.');
            }
        }

        private function initiateCashfreePayment($purchase)
        {
            try {
                if (! $this->payments->configured()) {
                    return redirect()->back()->with('error', 'Payment gateway configuration error. Please contact support.');
                }

                $professional = Auth::user();
                $payablePaise = (int) round(((float) $purchase->price) * 100);
                $merchantOrderId = CashfreeMerchantOrders::professionalPlan((int) $purchase->id);
                $order = $this->payments->cashfree()->createOrder(
                    $merchantOrderId,
                    $payablePaise,
                    [
                        'customer_id' => 'pro_'.$professional->id,
                        'customer_name' => (string) $professional->name,
                        'customer_email' => (string) $professional->email,
                        'customer_phone' => (string) ($professional->phone ?? '9999999999'),
                    ],
                    ['notify_url' => url('/webhooks/cashfree')],
                    ['purchase_id' => (string) $purchase->id],
                );

                $purchase->update(['payment_method' => 'cashfree']);
                $this->payments->rememberOrder($merchantOrderId, [
                    'source' => 'professional_plan',
                    'professional_id' => $purchase->professional_id,
                    'purchase_id' => $purchase->id,
                    'paise' => $payablePaise,
                ]);

                return view('professional.plans.razorpay', [
                    'purchase' => $purchase,
                    'order' => $order + ['id' => $merchantOrderId, 'amount' => $payablePaise],
                    'gateway' => PaymentGatewaySupport::DRIVER_CASHFREE,
                    'cashfreeMode' => $this->payments->cashfreeCheckoutMode(),
                    'paymentSessionId' => $order['payment_session_id'] ?? null,
                ]);
            } catch (\Exception $e) {
                return redirect()->back()->with('error', 'Payment initialization failed: '.$e->getMessage());
            }
        }

        /**
         * Initiate Razorpay payment (legacy)
         */
        private function initiateRazorpayPayment($purchase)
        {
            return redirect()->back()->with('error', 'Razorpay checkout is no longer available. Please use Cashfree.');
        }

        /**
         * Initiate Stripe payment
         */
        private function initiateStripePayment($purchase)
        {
            // Stripe integration - to be implemented
            return redirect()->back()->with('info', 'Stripe payment coming soon!');
        }

        /**
         * Handle Razorpay payment callback
         */
        public function razorpayCallback(Request $request)
        {
            try {
                $isCashfree = true;
                $validator = \Validator::make($request->all(), [
                    'cashfree_order_id' => 'required|string|max:64',
                    'purchase_id' => 'required|exists:professional_plan_purchases,id',
                ]);

                if ($validator->fails()) {
                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Validation failed',
                            'errors' => $validator->errors()
                        ], 422);
                    }
                    return redirect()->back()->withErrors($validator);
                }

                $purchase = ProfessionalPlanPurchase::findOrFail($request->purchase_id);

                if ((int) $purchase->professional_id !== (int) Auth::id()) {
                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => false,
                            'message' => 'This purchase does not belong to your account.',
                        ], 403);
                    }

                    return redirect()->route('professional.plans.index')
                        ->with('error', 'This purchase does not belong to your account.');
                }

                if ($purchase->payment_status === 'success') {
                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => true,
                            'status' => 'success',
                            'message' => 'Payment already confirmed.',
                            'redirect' => route('professional.plans.success', $purchase->id),
                        ]);
                    }

                    return redirect()->route('professional.plans.success', $purchase->id)
                        ->with('success', 'Payment already confirmed.');
                }

                $orderRef = (string) $request->cashfree_order_id;
                $result = app(\App\Services\Payments\CashfreePaymentReconciler::class)->reconcile($orderRef, [
                    'professional_id' => (int) $purchase->professional_id,
                    'purchase_id' => (int) $purchase->id,
                ]);
                if (($result['status'] ?? '') !== 'finalized') {
                    $state = \App\Services\Payments\CashfreePaymentStatus::forMerchantOrder($orderRef);
                    $review = ($result['status'] ?? '') === 'recovery_required' || ($state['code'] ?? '') === 'review';

                    return response()->json([
                        'success' => false,
                        'can_pay' => $review ? false : (bool) ($state['can_pay'] ?? false),
                        'payment_label' => $state['label'] ?? null,
                        'message' => $review ? $state['message'] : ($result['message'] ?? $state['message'] ?? 'Payment is not confirmed yet.'),
                    ], ($result['status'] ?? '') === 'ownership_mismatch' ? 403 : 409);
                }

                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => true,
                        'status' => 'success',
                        'message' => 'Payment successful! Your plan is now active.',
                        'redirect' => route('professional.plans.success', $purchase->id)
                    ]);
                }

                return redirect()->route('professional.plans.success', $purchase->id)
                    ->with('success', 'Payment successful! Your plan is now active.');

            } catch (\Razorpay\Api\Errors\SignatureVerificationError $e) {
                if (isset($purchase)) {
                    $purchase->update(['payment_status' => 'failed']);
                }

                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Payment verification failed. Please contact support.'
                    ], 400);
                }

                return redirect()->route('professional.plans.failed', $purchase->id ?? 0)
                    ->with('error', 'Payment verification failed. Please contact support.');

            } catch (\Exception $e) {
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Payment is not confirmed yet. Please complete checkout or try again.'
                    ], 409);
                }

                return redirect()->route('professional.plans.index')
                    ->with('error', 'An error occurred during payment processing. Please contact support.');
            }
        }

        /**
         * Show payment success page
         */
        public function success($id)
        {
            $purchase = ProfessionalPlanPurchase::with('plan')
                ->where('professional_id', Auth::id())
                ->findOrFail($id);

            return view('professional.plans.success', compact('purchase'));
        }

        /**
         * Show payment failed page
         */
        public function failed($id)
        {
            $purchase = ProfessionalPlanPurchase::with('plan')
                ->where('professional_id', Auth::id())
                ->findOrFail($id);

            return view('professional.plans.failed', compact('purchase'));
        }

        /**
         * Show current active plan
         */
        public function myPlan()
        {
            $purchase = ProfessionalPlanPurchase::getActivePlanForProfessional(Auth::id());

            $pendingRequests = ProfessionalPlanPurchase::where('professional_id', Auth::id())
                ->where('payment_status', 'pending')
                ->orderBy('created_at', 'desc')
                ->get();

            $subscriptionHistory = ProfessionalPlanPurchase::where('professional_id', Auth::id())
                ->orderBy('created_at', 'desc')
                ->get();

            return view('professional.plans.my-plan', compact('purchase', 'pendingRequests', 'subscriptionHistory'));
        }
    }
