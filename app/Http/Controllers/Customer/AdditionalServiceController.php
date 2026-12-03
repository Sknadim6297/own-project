<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\AdditionalService;
use App\Models\Professional;
use App\Models\Admin;
use App\Notifications\AdditionalServiceNotification;
use App\Traits\AdditionalServiceNotificationTrait;
use App\Services\Payments\RazorpayPaymentGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Razorpay\Api\Api;

class AdditionalServiceController extends Controller
{
    use AdditionalServiceNotificationTrait;

    public function __construct(private readonly RazorpayPaymentGuard $payments)
    {
    }

    /**
     * Display a listing of additional services for the user
     */
    public function index(Request $request)
    {
        $userId = Auth::guard('user')->id();
        $query = AdditionalService::with(['professional', 'booking'])
            ->forUser($userId);

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->input('start_date'));
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->input('end_date'));
        }

        if ($request->input('status') === 'pending') {
            $query->where('payment_status', 'pending');
        } elseif ($request->input('status') === 'paid') {
            $query->where('payment_status', 'paid');
        } elseif ($request->input('status') === 'in_progress') {
            $query->where('consulting_status', 'in_progress');
        } elseif ($request->input('status') === 'completed') {
            $query->where('consulting_status', 'done')
                ->whereNotNull('customer_confirmed_at');
        }

        if ($request->filled('professional')) {
            $query->where('professional_id', $request->input('professional'));
        }

        $professionalIds = AdditionalService::forUser($userId)
            ->whereNotNull('professional_id')
            ->distinct()
            ->pluck('professional_id');

        $professionals = Professional::query()
            ->whereIn('id', $professionalIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        $additionalServices = $query
            ->orderByDesc('created_at')
            ->paginate(10)
            ->withQueryString();

        return view('customer.additional-services.index', compact('additionalServices', 'professionals'));
    }

    /**
     * Show details of a specific additional service
     */
    public function show($id)
    {
        $additionalService = AdditionalService::with(['professional', 'booking'])
            ->where('id', $id)
            ->where('user_id', Auth::guard('user')->id())
            ->firstOrFail();

        // Calculate minimum allowed price for negotiation using professional's service_request_offset
        $professional = $additionalService->professional;
        $maxNegotiationPercentage = $professional->service_request_offset ?? 10; // Default 10% if not set
        $basePriceForNegotiation = $additionalService->getEffectiveBasePrice();
        $minPrice = round($basePriceForNegotiation * (1 - ($maxNegotiationPercentage / 100)), 2);

        return view('customer.additional-services.show', compact('additionalService', 'minPrice'));
    }

    /**
     * Start negotiation for price reduction
     */
    public function negotiate(Request $request, $id)
    {
        $request->validate([
            'negotiated_price' => 'required|numeric|min:0',
            'negotiation_reason' => 'required|string|max:1000',
        ]);

        $additionalService = AdditionalService::where('id', $id)
            ->where('user_id', Auth::guard('user')->id())
            ->firstOrFail();

        if (!$additionalService->canBeNegotiated()) {
            return response()->json([
                'success' => false,
                'message' => 'This service cannot be negotiated at this time.'
            ], 400);
        }

        // Check negotiation margin from professional  
        $professional = $additionalService->professional;
        $maxNegotiationPercentage = $professional->service_request_offset ?? 10; // Default 10% if not set
        
        // Calculate minimum allowed price based on BASE PRICE (not total with GST)
        $basePriceForNegotiation = $additionalService->getEffectiveBasePrice(); // Uses base_price, modified_base_price, etc.
        $minAllowedPrice = round($basePriceForNegotiation * (1 - ($maxNegotiationPercentage / 100)), 2);

        if ($request->negotiated_price < $minAllowedPrice) {
            return response()->json([
                'success' => false,
                'message' => "Minimum allowed price is ₹" . number_format($minAllowedPrice, 2) . " (maximum " . $maxNegotiationPercentage . "% discount)",
                'min_allowed_price' => $minAllowedPrice
            ], 400);
        }

        try {
            DB::beginTransaction();

            // Update the negotiated base price and calculate GST automatically
            $additionalService->updatePricingWithGST($request->negotiated_price, 'user_negotiated');
            
            $additionalService->update([
                'user_negotiated_price' => $request->negotiated_price,
                'user_negotiation_reason' => $request->negotiation_reason,
                'negotiation_status' => 'user_negotiated',
                'user_responded_at' => now()
            ]);

            // Send enhanced notification
            $originalPrice = $additionalService->original_professional_price;
            $negotiatedPrice = $request->negotiated_price;
            $discountAmount = $originalPrice - $negotiatedPrice;
            $discountPercent = ($originalPrice > 0) ? (($discountAmount / $originalPrice) * 100) : 0;

            $this->sendNotificationWithLogging(
                $additionalService,
                'negotiation_started',
                "Customer {$additionalService->user->name} has started price negotiation for '{$additionalService->service_name}'. Original: ₹" . number_format($originalPrice, 2) . " → Offered: ₹" . number_format($negotiatedPrice, 2) . " (" . number_format($discountPercent, 1) . "% discount). Reason: {$request->negotiation_reason}",
                [
                    'action' => 'negotiation_started',
                    'original_price' => $originalPrice,
                    'negotiated_price' => $negotiatedPrice,
                    'discount_amount' => $discountAmount,
                    'discount_percent' => $discountPercent,
                    'negotiation_reason' => $request->negotiation_reason,
                    'customer_name' => $additionalService->user->name,
                    'professional_name' => $additionalService->professional->name,
                ]
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Negotiation request submitted successfully. Professional has been notified.'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'message' => 'An error occurred: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Confirm consultation completion
     */
    public function confirmConsultation($id)
    {
        $additionalService = AdditionalService::where('id', $id)
            ->where('user_id', Auth::guard('user')->id())
            ->firstOrFail();

        if ($additionalService->consulting_status !== 'done' || $additionalService->customer_confirmed_at) {
            return response()->json([
                'success' => false,
                'message' => 'Consultation cannot be confirmed at this time.'
            ], 400);
        }

        try {
            DB::beginTransaction();

            $additionalService->update([
                'customer_confirmed_at' => now(),
                'user_completion_date' => now()
            ]);

            // Notify admin
            $admins = Admin::all();
            foreach ($admins as $admin) {
                $admin->notify(new AdditionalServiceNotification(
                    $additionalService, 
                    'consultation_confirmed'
                ));
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Consultation confirmed successfully. Admin has been notified.'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'message' => 'An error occurred: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create Razorpay order for payment
     */
    public function createPaymentOrder($id)
    {
        $additionalService = AdditionalService::where('id', $id)
            ->where('user_id', Auth::guard('user')->id())
            ->firstOrFail();

        if ($additionalService->payment_status === 'paid') {
            return response()->json([
                'success' => false,
                'message' => 'This service has already been paid for.'
            ], 400);
        }

        try {
            if (! $this->payments->configured()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment gateway configuration error. Please contact support.',
                ], 500);
            }

            $api = $this->payments->api();
            
            $finalPrice = round((float) $additionalService->final_price, 2);
            $amountInPaise = (int) round($finalPrice * 100); // Convert to paise
            if ($amountInPaise < 100) {
                return response()->json([
                    'success' => false,
                    'message' => "This service can't be paid online yet.",
                ], 422);
            }
            
            $order = $api->order->create([
                'receipt' => 'add_service_' . $additionalService->id . '_' . time(),
                'amount' => $amountInPaise,
                'currency' => 'INR',
                'notes' => [
                    'source' => 'additional_service',
                    'additional_service_id' => $additionalService->id,
                    'user_id' => Auth::guard('user')->id(),
                    'service_name' => $additionalService->service_name,
                ]
            ]);

            $this->payments->rememberOrder($order['id'], [
                'source' => 'additional_service',
                'user_id' => Auth::guard('user')->id(),
                'professional_id' => $additionalService->professional_id,
                'additional_service_id' => $additionalService->id,
                'paise' => $amountInPaise,
            ]);

            return response()->json([
                'success' => true,
                'order_id' => $order['id'],
                'amount' => $amountInPaise,
                'currency' => 'INR',
                'key' => config('services.razorpay.key'),
                'service_name' => $additionalService->service_name,
                'professional_name' => $additionalService->professional->name,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create payment order. Please try again or contact support.',
            ], 500);
        }
    }

    /**
     * Handle payment success
     */
    public function handlePaymentSuccess(Request $request, $id)
    {
        $request->validate([
            'razorpay_payment_id' => 'required|string',
            'razorpay_order_id' => 'required|string',
            'razorpay_signature' => 'required|string',
        ]);

        $additionalService = AdditionalService::where('id', $id)
            ->where('user_id', Auth::guard('user')->id())
            ->firstOrFail();

        try {
            if ($additionalService->payment_status === 'paid') {
                return response()->json([
                    'success' => true,
                    'message' => 'Payment already confirmed.',
                    'redirect' => route('user.additional-services.show', $id),
                ]);
            }

            $attributes = [
                'razorpay_order_id' => $request->razorpay_order_id,
                'razorpay_payment_id' => $request->razorpay_payment_id,
                'razorpay_signature' => $request->razorpay_signature
            ];
            
            $this->payments->verifyCheckoutSignature($attributes);

            $intent = $this->payments->recallOrder($request->razorpay_order_id);
            if (is_array($intent)) {
                if ((int) ($intent['user_id'] ?? 0) !== (int) Auth::guard('user')->id()) {
                    return response()->json(['success' => false, 'message' => 'This payment does not belong to your account.'], 403);
                }
                if ((int) ($intent['additional_service_id'] ?? 0) !== (int) $additionalService->id) {
                    return response()->json(['success' => false, 'message' => 'Payment order mismatch for this service.'], 422);
                }
            }

            $expectedPaise = (int) ($intent['paise'] ?? (int) round(((float) $additionalService->final_price) * 100));
            if ($expectedPaise > 0) {
                $this->payments->assertCapturedAmount($request->razorpay_payment_id, $expectedPaise);
            }

            $duplicate = AdditionalService::where('payment_id', $request->razorpay_payment_id)->first();
            if ($duplicate) {
                return response()->json([
                    'success' => true,
                    'message' => 'Payment already confirmed.',
                    'redirect' => route('user.additional-services.show', $duplicate->id),
                ]);
            }

            $lock = Cache::lock('additional-service-verify:'.$request->razorpay_order_id, 30);
            if (! $lock->get()) {
                return response()->json([
                    'success' => false,
                    'message' => 'This payment is already being confirmed. Please wait a moment.',
                ], 409);
            }

            try {
            DB::beginTransaction();

            $additionalService = AdditionalService::whereKey($additionalService->id)->lockForUpdate()->firstOrFail();
            if ($additionalService->payment_status === 'paid') {
                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'Payment already confirmed.',
                    'redirect' => route('user.additional-services.show', $id),
                ]);
            }

            // Update service with payment details
            $additionalService->update([
                'payment_status' => 'paid',
                'payment_id' => $request->razorpay_payment_id,
                'user_status' => 'paid',
            ]);

            // Calculate professional earnings (if not already calculated)
            if (!$additionalService->earnings_calculated_at) {
                $this->calculateProfessionalEarnings($additionalService);
            }

            // Notify professional and admin
            $professional = $additionalService->professional;
            $admins = Admin::all();

            $professional->notify(new AdditionalServiceNotification(
                $additionalService, 
                'payment_successful'
            ));

            foreach ($admins as $admin) {
                $admin->notify(new AdditionalServiceNotification(
                    $additionalService, 
                    'payment_successful'
                ));
            }

            DB::commit();
            $this->payments->forgetOrder((string) $request->razorpay_order_id);

            return response()->json([
                'success' => true,
                'message' => 'Payment successful! Professional and Admin have been notified.',
                'redirect' => route('user.additional-services.show', $id)
            ]);
            } finally {
                $lock->release();
            }

        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'message' => 'Payment verification failed. Please contact support if money was deducted.',
            ], 500);
        }
    }

    /**
     * Handle payment failure for additional services
     */
    public function handlePaymentFailure(Request $request, $id)
    {
        try {
            $additionalService = AdditionalService::where('id', $id)
                ->where('user_id', Auth::guard('user')->id())
                ->firstOrFail();

            // Update payment status to failed
            $additionalService->update([
                'payment_status' => 'failed',
                'payment_failure_reason' => $request->error_description ?? 'Payment failed',
                'updated_at' => now()
            ]);

            // Send failure notifications using the trait
            $this->sendNotificationWithLogging(
                $additionalService,
                'payment_failed',
                "Payment failed for additional service '{$additionalService->service_name}'. Amount: ₹" . number_format($additionalService->getEffectiveTotalPrice(), 2) . ". Customer can retry payment.",
                [
                    'action' => 'payment_failed',
                    'amount' => $additionalService->getEffectiveTotalPrice(),
                    'failure_reason' => $request->error_description ?? 'Payment failed',
                    'order_id' => $request->order_id ?? null,
                    'payment_id' => $request->payment_id ?? null,
                ]
            );

            return response()->json([
                'success' => false,
                'message' => 'Payment failed. You can retry the payment anytime.',
                'redirect' => route('user.additional-services.show', $id)
            ], 400);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'An error occurred while processing payment failure: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Calculate professional earnings
     */
    private function calculateProfessionalEarnings(AdditionalService $additionalService)
    {
        // You can customize this based on your business logic
        $platformCommissionRate = 0.10; // 10% platform commission
        $finalPrice = $additionalService->final_price;
        
        $platformCommission = $finalPrice * $platformCommissionRate;
        $professionalAmount = $finalPrice - $platformCommission;
        
        $additionalService->update([
            'platform_commission' => $platformCommission,
            'professional_percentage_amount' => $professionalAmount,
            'professional_final_amount' => $professionalAmount,
            'earnings_calculated_at' => now()
        ]);
    }

    /**
     * Generate invoice for a completed additional service
     */
    public function generateInvoice($id)
    {
        $service = AdditionalService::with(['professional', 'booking'])
            ->where('id', $id)
            ->where('user_id', Auth::guard('user')->id())
            ->where('consulting_status', 'done')
            ->where('payment_status', 'paid')
            ->first();

        if (!$service) {
            return redirect()->back()->with('error', 'Service not found or not eligible for invoice generation.');
        }

        // Prepare invoice data
        $invoiceNumber = 'INV-AS-' . str_pad($service->id, 6, '0', STR_PAD_LEFT) . '-' . date('Y');
        $invoiceDate = now()->format('d M, Y');
        
        // Get pricing details
        $pricing = [
            'base_price' => $service->getEffectiveBasePrice(),
            'cgst' => $service->cgst ?? 0,
            'sgst' => $service->sgst ?? 0,
            'igst' => $service->igst ?? 0,
            'total_price' => $service->getEffectiveTotalPrice()
        ];

        // Negotiation details
        $negotiationDetails = null;
        if ($service->negotiation_status !== 'none') {
            $negotiationDetails = [
                'negotiation_status' => $service->negotiation_status,
                'original_price' => $service->base_price,
                'user_negotiated_price' => $service->user_negotiated_price,
                'admin_final_price' => $service->admin_final_negotiated_price
            ];
        }

        return view('customer.additional-services.invoice', [
            'service' => $service,
            'customer' => Auth::guard('user')->user(),
            'professional' => $service->professional,
            'invoice_number' => $invoiceNumber,
            'invoice_date' => $invoiceDate,
            'pricing' => $pricing,
            'negotiation_details' => $negotiationDetails
        ]);
    }

    /**
     * Generate PDF invoice for a completed additional service
     */
    public function generatePdfInvoice($id)
    {
        $service = AdditionalService::with(['professional', 'booking'])
            ->where('id', $id)
            ->where('user_id', Auth::guard('user')->id())
            ->where('consulting_status', 'done')
            ->where('payment_status', 'paid')
            ->first();

        if (!$service) {
            return redirect()->back()->with('error', 'Service not found or not eligible for invoice generation.');
        }

        // Prepare invoice data
        $invoiceNumber = 'INV-AS-' . str_pad($service->id, 6, '0', STR_PAD_LEFT) . '-' . date('Y');
        $invoiceDate = now()->format('d M, Y');
        
        // Get pricing details
        $pricing = [
            'base_price' => $service->getEffectiveBasePrice(),
            'cgst' => $service->cgst ?? 0,
            'sgst' => $service->sgst ?? 0,
            'igst' => $service->igst ?? 0,
            'total_price' => $service->getEffectiveTotalPrice()
        ];

        // Negotiation details
        $negotiationDetails = null;
        if ($service->negotiation_status !== 'none') {
            $negotiationDetails = [
                'negotiation_status' => $service->negotiation_status,
                'original_price' => $service->base_price,
                'user_negotiated_price' => $service->user_negotiated_price,
                'admin_final_price' => $service->admin_final_negotiated_price
            ];
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('customer.additional-services.invoice-pdf', [
            'service' => $service,
            'customer' => Auth::guard('user')->user(),
            'professional' => $service->professional,
            'invoice_number' => $invoiceNumber,
            'invoice_date' => $invoiceDate,
            'pricing' => $pricing,
            'negotiation_details' => $negotiationDetails
        ]);

        return $pdf->download('invoice-' . $invoiceNumber . '.pdf');
    }

    /**
     * Mark a notification as read
     */
    public function markNotificationAsRead(Request $request, $notificationId)
    {
        try {
            $user = Auth::guard('user')->user();
            
            // Find the notification for this user
            $notification = $user->notifications()->where('id', $notificationId)->first();
            
            if (!$notification) {
                return response()->json([
                    'success' => false,
                    'message' => 'Notification not found'
                ], 404);
            }
            
            // Mark as read
            $notification->markAsRead();
            
            return response()->json([
                'success' => true,
                'message' => 'Notification marked as read'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'An error occurred while marking notification as read'
            ], 500);
        }
    }
}