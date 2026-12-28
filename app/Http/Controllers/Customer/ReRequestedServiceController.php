<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\ReRequestedService;
use App\Services\Payments\CashfreeMerchantOrders;
use App\Services\Payments\ConsultationPaymentGateway;
use App\Services\Payments\PaymentGatewaySupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class ReRequestedServiceController extends Controller
{
    public function __construct(private readonly ConsultationPaymentGateway $payments)
    {
    }

    public function index(Request $request)
    {
        $customerId = Auth::guard('user')->id();

        $query = ReRequestedService::with(['professional', 'originalBooking'])
            ->where('customer_id', $customerId);

        $query->byStatus($request->status)
              ->byPaymentStatus($request->payment_status)
              ->byPriority($request->priority);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('service_name', 'like', "%{$search}%")
                  ->orWhereHas('professional', function ($subQ) use ($search) {
                      $subQ->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('requested_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('requested_at', '<=', $request->date_to);
        }

        $reRequestedServices = $query->orderBy('created_at', 'desc')->paginate(10);

        return view('customer.re-requested-service.index', compact('reRequestedServices'));
    }

    public function show($id)
    {
        $reRequestedService = ReRequestedService::with(['professional', 'originalBooking'])
            ->where('customer_id', Auth::guard('user')->id())
            ->findOrFail($id);

        if (! $reRequestedService->customer_viewed_at) {
            $reRequestedService->update(['customer_viewed_at' => now()]);
        }

        return view('customer.re-requested-service.show', compact('reRequestedService'));
    }

    public function createPayment($id)
    {
        $reRequestedService = ReRequestedService::where('customer_id', Auth::guard('user')->id())
            ->where('status', 'admin_approved')
            ->where('payment_status', 'unpaid')
            ->findOrFail($id);

        try {
            if (! $this->payments->configured()) {
                return redirect()->back()->with('error', 'Payment gateway configuration error. Please contact support.');
            }

            $capturedReview = \App\Services\Payments\CashfreePaymentStatus::capturedUnresolvedFor('re_requested_service_id', (int) $reRequestedService->id);
            if ($capturedReview) {
                $state = \App\Services\Payments\CashfreePaymentStatus::present($capturedReview->status);

                return redirect()->route('user.customer.re-requested-service.show', $reRequestedService->id)
                    ->with('error', $state['message']);
            }

            $user = Auth::guard('user')->user();
            $amountPaise = (int) round(((float) $reRequestedService->total_amount) * 100);
            if ($amountPaise < 100) {
                return redirect()->back()->with('error', "This service can't be paid online yet.");
            }

            $merchantOrderId = CashfreeMerchantOrders::reRequestedService((int) $reRequestedService->id);
            $order = $this->payments->cashfree()->createOrder(
                $merchantOrderId,
                $amountPaise,
                [
                    'customer_id' => 'user_'.$user->id,
                    'customer_name' => (string) $user->name,
                    'customer_email' => (string) $user->email,
                    'customer_phone' => (string) ($user->phone ?? '9999999999'),
                ],
                [
                    'notify_url' => url('/webhooks/cashfree'),
                    'return_url' => route('user.customer.re-requested-service.payment', $reRequestedService->id).'?cashfree_order_id='.$merchantOrderId,
                ],
                [
                    'source' => 're_requested_service',
                    'service_id' => (string) $reRequestedService->id,
                ],
            );

            $this->payments->rememberOrder($merchantOrderId, [
                'source' => 're_requested_service',
                'user_id' => $user->id,
                'professional_id' => $reRequestedService->professional_id,
                're_requested_service_id' => $reRequestedService->id,
                'paise' => $amountPaise,
            ]);

            $reRequestedService->update([
                'payment_id' => $merchantOrderId,
                'payment_link' => route('user.customer.re-requested-service.payment', $reRequestedService->id),
            ]);

            return view('customer.re-requested-service.payment', [
                'reRequestedService' => $reRequestedService,
                'order' => $order + ['id' => $merchantOrderId, 'amount' => $amountPaise],
                'gateway' => PaymentGatewaySupport::DRIVER_CASHFREE,
                'cashfreeMode' => $this->payments->cashfreeCheckoutMode(),
                'paymentSessionId' => $order['payment_session_id'] ?? null,
            ]);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Unable to create payment. Please try again.');
        }
    }

    public function processPayment(Request $request, $id)
    {
        $reRequestedService = ReRequestedService::where('customer_id', Auth::guard('user')->id())
            ->where('status', 'admin_approved')
            ->findOrFail($id);

        if ($reRequestedService->payment_status === 'paid' || $reRequestedService->status === 'customer_paid') {
            return redirect()->route('user.customer.re-requested-service.success', $reRequestedService->id);
        }

        if ($reRequestedService->payment_status !== 'unpaid') {
            return redirect()->route('user.customer.re-requested-service.index')
                ->with('error', 'This payment cannot be confirmed.');
        }

        try {
            $request->validate(['cashfree_order_id' => 'required|string|max:64']);
            $orderRef = (string) $request->cashfree_order_id;
            $result = app(\App\Services\Payments\CashfreePaymentReconciler::class)->reconcile($orderRef, [
                'user_id' => (int) Auth::guard('user')->id(),
                're_requested_service_id' => (int) $reRequestedService->id,
            ]);
            if (($result['status'] ?? '') === 'finalized') {
                return redirect()->route('user.customer.re-requested-service.success', $result['record_id'] ?? $reRequestedService->id);
            }
            if (($result['status'] ?? '') === 'ownership_mismatch') {
                return redirect()->route('user.customer.re-requested-service.index')
                    ->with('error', 'This payment does not belong to your account.');
            }

            $state = \App\Services\Payments\CashfreePaymentStatus::forMerchantOrder($orderRef, $reRequestedService->payment_status);
            if (($result['status'] ?? '') === 'recovery_required' || ($state['code'] ?? '') === 'review') {
                return redirect()->route('user.customer.re-requested-service.index')
                    ->with('error', $state['message']);
            }

            return redirect()->route('user.customer.re-requested-service.payment', $reRequestedService->id)
                ->with('error', $result['message'] ?? $state['message'] ?? 'Payment is not confirmed yet.');
        } catch (\Exception $e) {
            return redirect()->route('user.customer.re-requested-service.payment', $reRequestedService->id)
                ->with('error', 'Payment is not confirmed yet. Please complete checkout or try again.');
        }
    }

    public function paymentSuccess($id)
    {
        $reRequestedService = ReRequestedService::with(['professional'])
            ->where('customer_id', Auth::guard('user')->id())
            ->where('status', 'customer_paid')
            ->findOrFail($id);

        return view('customer.re-requested-service.success', compact('reRequestedService'));
    }

    public function doLater($id)
    {
        $reRequestedService = ReRequestedService::where('customer_id', Auth::guard('user')->id())
            ->where('status', 'admin_approved')
            ->findOrFail($id);

        $reRequestedService->update([
            'customer_notes' => 'Customer chose to pay later',
        ]);

        return redirect()->route('user.customer.re-requested-service.index')
            ->with('info', 'Payment marked for later. You can pay anytime from your dashboard.');
    }

    public function invoice($id)
    {
        $reRequestedService = ReRequestedService::with(['professional', 'customer'])
            ->where('customer_id', Auth::guard('user')->id())
            ->where('payment_status', 'paid')
            ->findOrFail($id);

        return view('customer.re-requested-service.invoice', compact('reRequestedService'));
    }
}
