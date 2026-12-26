<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Mail\EventBookingSummaryMail;
use App\Mail\PaymentFailureMail;
use App\Models\EventBooking;
use App\Models\PaymentFailureLog;
use App\Models\Service;
use App\Notifications\PaymentFailureNotification;
use App\Services\Payments\CashfreeMerchantOrders;
use App\Services\Programmes\ProgrammeEventBookingService;
use App\Services\Payments\ConsultationPaymentGateway;
use App\Services\Payments\PaymentGatewaySupport;
use App\Services\Payments\RazorpayPaymentGuard;
use App\Support\Auth\IntendedUrl;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BookingController extends Controller
{
    public function __construct(
        private readonly ConsultationPaymentGateway $payments,
        private readonly ProgrammeEventBookingService $programmeEvents,
    ) {
    }

    public function checkLogin(Request $request)
    {
        if (! Auth::guard('user')->check()) {
            IntendedUrl::captureFromRequest($request, 'user');
            if (! session()->has(IntendedUrl::USER_KEY) && $request->headers->has('Referer')) {
                IntendedUrl::put($request->headers->get('Referer'), 'user');
            }

            $returnTo = session(IntendedUrl::USER_KEY);

            return response()->json([
                'logged_in' => false,
                'message' => 'Please login to continue.',
                'login_url' => $returnTo
                    ? route('login', ['return_to' => $returnTo])
                    : route('login'),
            ], 401);
        }
        if ($request->has('check') && $request->input('check') === true) {
            return response()->json([
                'logged_in' => true,
                'message' => 'User is logged in.'
            ]);
        }
        try {
            $eventId = $request->input('event_id');
            $eventName = $request->input('event_name', '');
            
            // Try to find the event in AllEvent table first
            $allEvent = \App\Models\AllEvent::find($eventId);
            
            // If not found by ID and we have an event name, try finding by name
            if (!$allEvent && !empty($eventName)) {
                $allEvent = \App\Models\AllEvent::where('heading', 'LIKE', "%{$eventName}%")
                    ->first();

                if ($allEvent) {
                    $eventId = $allEvent->id;
                }
            }
            
            // Remove automatic AllEvent creation to prevent duplicates
            // The event should already exist in AllEvent table
            
            // If we still don't have an AllEvent, return an error instead of creating one
            if (!$allEvent) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Event not found. Please contact support.'
                ], 404);
            }

            $persons = max(1, (int) ($request->input('persons') ?? 1));
            $unitPrice = round((float) ($allEvent->starting_fees ?? 0), 2);
            $totalPrice = round($unitPrice * $persons, 2);
            if ($this->programmeEvents->isNegativeTotal($totalPrice) || $unitPrice < 0) {
                return response()->json(['status' => 'error', 'message' => 'Invalid programme price.'], 422);
            }

            session([
                'event_booking_data' => [
                    'event_id' => $allEvent->id,
                    'event_name' => $allEvent->heading,
                    'location' => $request->input('location') ?? $allEvent->city ?? 'Kolkata',
                    'type' => $request->input('type') ?? 'offline',
                    'event_date' => $request->input('event_date'),
                    'price' => $unitPrice,
                    'total_price' => $totalPrice,
                    'phone' => $request->input('phone'),
                    'persons' => $persons,
                    'additional_info' => $request->input('additional_info')
                ]
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Booking data saved successfully.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'An error occurred: ' . $e->getMessage()
            ], 500);
        }
    }

public function bookingSummary()
    {
        $bookingData = session('event_booking_data');

        if (!$bookingData) {
            return redirect()->route('home')->with('error', 'No booking information found.');
        }
        $event = null;
        if (!empty($bookingData['event_id'])) {
            $event = \App\Models\AllEvent::find($bookingData['event_id']);
        }
        $user = Auth::guard('user')->user();

        return view('customer.booking.summary', compact('bookingData', 'event', 'user'));
    }
    public function initPayment()
    {
        $booking = session('event_booking_data');
        $user = Auth::guard('user')->user();

        if (! $user || ! $booking) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized or no booking data found'], 403);
        }

        if (! $this->payments->configured()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Payment gateway configuration error. Please contact support.',
            ], 500);
        }

        $event = \App\Models\AllEvent::find($booking['event_id'] ?? null);
        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Event not found.'], 404);
        }

        $persons = max(1, (int) ($booking['persons'] ?? 1));
        $unitPrice = round((float) ($event->starting_fees ?? 0), 2);
        $totalPrice = round($unitPrice * $persons, 2);
        if ($this->programmeEvents->isNegativeTotal($totalPrice) || $unitPrice < 0) {
            return response()->json(['status' => 'error', 'message' => 'Invalid programme price.'], 422);
        }
        $booking['price'] = $unitPrice;
        $booking['total_price'] = $totalPrice;
        session(['event_booking_data' => $booking]);

        if ($this->programmeEvents->isGenuinelyFree($totalPrice)) {
            $confirmed = $this->programmeEvents->confirmFreeBooking($user, $event, $booking);
            session()->forget('event_booking_data');
            session([
                'event_booking_success' => [
                    'booking_id' => $confirmed->id,
                    'user_id' => $user->id,
                ],
            ]);

            return response()->json([
                'status' => 'success',
                'gateway' => 'free',
                'booking_id' => $confirmed->id,
                'message' => 'Booking confirmed successfully!',
                'redirect' => route('user.event.booking.success'),
            ]);
        }

        $amount = $this->programmeEvents->totalPaise($totalPrice);
        if (! $this->programmeEvents->isOnlinePayable($amount)) {
            return response()->json([
                'status' => 'error',
                'message' => "This event can't be booked online yet.",
            ], 422);
        }
        $intent = [
            'source' => 'event_booking',
            'user_id' => $user->id,
            'event_id' => $event->id,
            'paise' => $amount,
            'persons' => $persons,
            'price' => $unitPrice,
            'total_price' => $totalPrice,
            'booking_data' => $booking,
        ];

        $merchantOrderId = CashfreeMerchantOrders::eventBooking((int) $user->id);
        $order = $this->payments->cashfree()->createOrder(
            $merchantOrderId,
            $amount,
            [
                'customer_id' => 'user_'.$user->id,
                'customer_name' => (string) $user->name,
                'customer_email' => (string) $user->email,
                'customer_phone' => (string) ($booking['phone'] ?? '9999999999'),
            ],
            ['notify_url' => url('/webhooks/cashfree')],
            ['source' => 'event_booking', 'event_id' => (string) $event->id],
        );
        $this->payments->rememberOrder($merchantOrderId, $intent);

        return response()->json([
            'gateway' => PaymentGatewaySupport::DRIVER_CASHFREE,
            'cashfree_mode' => $this->payments->cashfreeCheckoutMode(),
            'payment_session_id' => $order['payment_session_id'] ?? null,
            'order_id' => $merchantOrderId,
            'amount' => $amount,
        ]);
    }

    public function paymentSuccess(Request $request)
    {
        $isCashfree = true;
        $request->validate(['cashfree_order_id' => 'required|string|max:64']);

        $user = Auth::guard('user')->user();
        $bookingData = session('event_booking_data');
        $orderRef = (string) $request->cashfree_order_id;

        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized or no booking data found'], 403);
        }

        try {
            $intent = $this->payments->recallOrder($orderRef);
            if (! is_array($intent)
                || (int) ($intent['user_id'] ?? 0) !== (int) $user->id
                || ($bookingData && (int) ($intent['event_id'] ?? 0) !== (int) ($bookingData['event_id'] ?? 0))) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This payment does not belong to your account.',
                ], 403);
            }

            $result = app(\App\Services\Payments\CashfreePaymentReconciler::class)->reconcile($orderRef, [
                'user_id' => (int) $user->id,
            ]);
            if (($result['status'] ?? '') === 'finalized') {
                session()->forget('event_booking_data');
                session([
                    'event_booking_success' => [
                        'booking_id' => $result['record_id'] ?? null,
                        'user_id' => $user->id,
                    ],
                ]);

                return response()->json([
                    'status' => 'success',
                    'message' => ! empty($result['already_confirmed']) ? 'Payment already confirmed' : 'Booking confirmed successfully!',
                    'booking_id' => $result['record_id'] ?? null,
                    'redirect' => route('user.event.booking.success'),
                ]);
            }

            $state = \App\Services\Payments\CashfreePaymentStatus::forMerchantOrder($orderRef);
            if (($result['status'] ?? '') === 'recovery_required' || ($state['code'] ?? '') === 'review') {
                return response()->json([
                    'status' => 'review',
                    'can_pay' => false,
                    'payment_label' => $state['label'],
                    'message' => $state['message'],
                ], 409);
            }

            return response()->json([
                'status' => 'error',
                'can_pay' => (bool) ($state['can_pay'] ?? false),
                'payment_label' => $state['label'] ?? null,
                'message' => $result['message'] ?? $state['message'] ?? 'Payment verification failed. Please contact support if amount was deducted.',
            ], ($result['status'] ?? '') === 'unpaid' ? 400 : 409);

            $verifiedPaymentId = (string) ($result['payment_id'] ?? '');

            $existing = EventBooking::where(function ($query) use ($verifiedPaymentId, $orderRef) {
                    $query->where('razorpay_payment_id', $verifiedPaymentId)
                        ->orWhere('order_id', $orderRef);
                })
                ->where('user_id', $user->id)
                ->first();
            if ($existing) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Payment already confirmed',
                    'redirect' => route('user.event.booking.success'),
                ]);
            }

            $lock = Cache::lock('event-booking-verify:'.$orderRef, 30);
            if (! $lock->get()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This payment is already being confirmed. Please wait a moment.',
                ], 409);
            }

            try {
            $eventId = $bookingData['event_id'] ?? null;
            $event = null;

            if ($eventId) {
                $event = \App\Models\AllEvent::find($eventId);
                if (!$event && !empty($bookingData['event_name'])) {
                    $event = \App\Models\AllEvent::where('heading', 'LIKE', "%{$bookingData['event_name']}%")
                        ->first();
                }
            }
            $booking = new \App\Models\EventBooking();
            $booking->user_id = $user->id;
            $booking->event_id = $event ? $event->id : null;
            $booking->event_name = $bookingData['event_name'] ?? '';
            $eventDate = $bookingData['event_date'] ?? now()->format('Y-m-d');
            $originalDate = $eventDate;
            
            Log::info('Date conversion process started', [
                'original_date' => $originalDate,
                'user_id' => $user->id
            ]);
            
            if ($eventDate && preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $eventDate, $matches)) {
                $eventDate = $matches[3] . '-' . $matches[2] . '-' . $matches[1];
                Log::info('Date converted using regex', [
                    'original' => $originalDate,
                    'converted' => $eventDate,
                    'user_id' => $user->id
                ]);
            } elseif ($eventDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $eventDate)) {
                try {
                    $eventDate = \Carbon\Carbon::createFromFormat('d-m-Y', $eventDate)->format('Y-m-d');
                    Log::info('Date converted using Carbon', [
                        'original' => $originalDate,
                        'converted' => $eventDate,
                        'user_id' => $user->id
                    ]);
                } catch (\Exception $e) {
                    $eventDate = now()->format('Y-m-d');
                    Log::warning('Invalid event date format, using current date', [
                        'original_date' => $originalDate,
                        'error' => $e->getMessage(),
                        'user_id' => $user->id
                    ]);
                }
            } else {
                Log::info('Date already in correct format', [
                    'date' => $eventDate,
                    'user_id' => $user->id
                ]);
            }
            
            $booking->event_date = $eventDate;
            $booking->location = $bookingData['location'] ?? '';
            $booking->type = $bookingData['type'] ?? '';
            $booking->persons = $bookingData['persons'] ?? 1;
            $booking->phone = $bookingData['phone'] ?? '';
            $booking->price = $bookingData['price'] ?? 0;
            $booking->total_price = $bookingData['total_price'] ?? 0;
            $booking->payment_status = 'success';
            $booking->order_id = $orderRef;
            $booking->razorpay_payment_id = $verifiedPaymentId;
            $booking->razorpay_signature = $isCashfree ? null : $request->razorpay_signature;
            
            Log::info('About to save booking with converted date', [
                'converted_event_date' => $eventDate,
                'original_date_from_session' => $bookingData['event_date'] ?? null,
                'booking_event_date_property' => $booking->event_date,
                'user_id' => $user->id
            ]);
            
            if (!$booking->save()) {
                Log::error('Failed to save event booking', [
                    'user_id' => $user->id,
                    'booking_data' => $bookingData,
                    'payment_id' => $verifiedPaymentId
                ]);
                return response()->json([
                    'status' => 'error', 
                    'message' => 'Failed to save booking. Please contact support.'
                ], 500);
            }

            Log::info('Event booking created successfully', [
                'booking_id' => $booking->id,
                'user_id' => $user->id,
                'payment_id' => $verifiedPaymentId,
                'amount' => $booking->total_price
            ]);

            $isSandbox = PaymentGatewaySupport::isSandboxEnvironment();
            try {
                if (! $isSandbox) {
                $admins = \App\Models\Admin::all();
                foreach ($admins as $admin) {
                    $admin->notify(new \App\Notifications\EventBookingNotification($booking, $user, $event));
                }

                Log::info('Admin event booking notifications sent', [
                    'booking_id' => $booking->id,
                    'admin_count' => $admins->count()
                ]);
                }
            } catch (\Exception $e) {
                Log::error('Failed to send admin event booking notifications: ' . $e->getMessage(), [
                    'booking_id' => $booking->id,
                    'error_details' => $e->getTraceAsString()
                ]);
            }
            try {
                if (! $isSandbox) {
                $bookingDetails = [
                    'booking_id' => $booking->id,
                    'user_name' => $user->name,
                    'user_email' => $user->email,
                    'event_name' => $booking->event_name,
                    'event_date' => $booking->event_date,
                    'location' => $booking->location,
                    'type' => $booking->type,
                    'persons' => $booking->persons,
                    'phone' => $booking->phone,
                    'total_price' => $booking->total_price,
                    'payment_id' => $booking->razorpay_payment_id,
                    'created_at' => $booking->created_at
                ];
                \Illuminate\Support\Facades\Mail::to($user->email)
                    ->send(new \App\Mail\EventBookingSummaryMail($bookingDetails, $event, 'customer'));
                $adminEmails = \App\Models\Admin::pluck('email')->filter()->toArray();
                if (!empty($adminEmails)) {
                    foreach ($adminEmails as $adminEmail) {
                        \Illuminate\Support\Facades\Mail::to($adminEmail)
                            ->send(new \App\Mail\EventBookingSummaryMail($bookingDetails, $event, 'admin'));
                    }
                }
                
                Log::info('Event booking confirmation emails sent successfully', [
                    'booking_id' => $booking->id,
                    'customer_email' => $user->email,
                    'admin_emails_count' => count($adminEmails)
                ]);
                }
} catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Failed to send event booking summary emails: ' . $e->getMessage(), [
                    'booking_id' => $booking->id,
                    'error_details' => $e->getTraceAsString()
                ]);
            }
            session([
                'event_booking_success' => [
                    'booking_id' => $booking->id,
                    'user_id' => $user->id,
                ],
            ]);
            session()->forget('event_booking_data');
            $this->payments->forgetOrder($orderRef);

            return response()->json([
                'status' => 'success', 
                'message' => 'Booking confirmed successfully!',
                'booking_id' => $booking->id
            ]);
            } finally {
                $lock->release();
            }
        } catch (\Exception $e) {
            Log::error('Payment verification error', [
                'error' => $e->getMessage(),
                'payment_id' => $request->razorpay_payment_id ?? null,
                'order_id' => $request->razorpay_order_id ?? null,
                'user_id' => $user->id ?? null
            ]);
            
            return response()->json([
                'status' => 'error',
                'message' => 'Payment verification failed. Please contact support if amount was deducted.',
            ], 500);
        }
    }
    public function paymentFailed(Request $request)
    {
        $request->validate([
            'razorpay_payment_id' => 'nullable|string',
            'razorpay_order_id' => 'nullable|string',
            'error_code' => 'nullable|string',
            'error_description' => 'nullable|string',
            'error_source' => 'nullable|string',
            'error_step' => 'nullable|string',
            'error_reason' => 'nullable|string',
            'send_notifications' => 'nullable|boolean'
        ]);

        $user = Auth::guard('user')->user();
        $bookingData = session('event_booking_data');

        if (!$user || !$bookingData) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized or no booking data found'], 403);
        }

        try {
            $referenceId = 'EVT-FAIL-' . time() . '-' . $user->id;
            $paymentFailureLog = \App\Models\PaymentFailureLog::create([
                'user_id' => $user->id,
                'professional_id' => null, // Events don't have professionals
                'booking_type' => 'event',
                'amount' => ($bookingData['total_price'] ?? 0) * 100, // Store in paise
                'razorpay_payment_id' => $request->razorpay_payment_id,
                'razorpay_order_id' => $request->razorpay_order_id,
                'error_code' => $request->error_code,
                'error_description' => $request->error_description,
                'error_source' => $request->error_source,
                'error_step' => $request->error_step,
                'error_reason' => $request->error_reason,
                'phone' => $bookingData['phone'] ?? null,
                'reference_id' => $referenceId,
                'booking_data' => json_encode($bookingData)
            ]);
            $booking = new EventBooking();
            $booking->user_id = $user->id;
            $booking->event_id = $bookingData['event_id'];
            $booking->event_name = $bookingData['event_name'] ?? '';
            $booking->event_date = $bookingData['event_date'];
            $booking->location = $bookingData['location'] ?? null;
            $booking->type = $bookingData['type'] ?? null;
            $booking->persons = $bookingData['persons'] ?? null;
            $booking->phone = $bookingData['phone'] ?? null;
            $booking->price = $bookingData['price'] ?? null;
            $booking->total_price = $bookingData['total_price'] ?? 0;
            $booking->payment_status = 'failed';
            $booking->order_id = $request->razorpay_order_id ?? null;
            $booking->razorpay_payment_id = $request->razorpay_payment_id ?? null;
            $booking->payment_failure_reason = $request->error_description ?? 'Unknown error';
            $booking->save();

            $notificationsSent = false;
            if ($request->send_notifications) {
                try {
                    $adminEmails = \App\Models\Admin::pluck('email')->filter()->toArray();

                    $paymentData = [
                        'amount' => ($bookingData['total_price'] ?? 0) * 100,
                        'error_description' => $request->error_description ?? 'Payment failed',
                        'reference_id' => $referenceId,
                        'phone' => $bookingData['phone'] ?? null,
                        'booking_type' => 'event',
                        'event_name' => $bookingData['event_name'] ?? 'N/A',
                        'event_date' => $bookingData['event_date'] ?? 'N/A',
                        'location' => $bookingData['location'] ?? 'N/A'
                    ];

                    $userDetails = [
                        'name' => $user->name,
                        'email' => $user->email
                    ];
                    try {
                        Mail::to($user->email)->send(new PaymentFailureMail(
                            $paymentData,
                            $userDetails,
                            'customer'
                        ));
                    } catch (\Exception $e) {
                        Log::error('Failed to send payment failure email to customer for event: ' . $e->getMessage());
                    }
                    if (!empty($adminEmails)) {
                        foreach ($adminEmails as $adminEmail) {
                            try {
                                $admin = \App\Models\Admin::where('email', $adminEmail)->first();
                                if ($admin) {
                                    $admin->notify(new \App\Notifications\PaymentFailureNotification(
                                        $paymentData,
                                        'admin',
                                        $userDetails
                                    ));
                                }
                                Mail::to($adminEmail)->send(new PaymentFailureMail(
                                    $paymentData,
                                    $userDetails,
                                    'admin'
                                ));
                            } catch (\Exception $e) {
                                Log::error('Failed to send payment failure email to admin for event: ' . $e->getMessage());
                            }
                        }
                    }

                    $notificationsSent = true;
                    
                    Log::info('Event payment failure notifications sent successfully', [
                        'booking_id' => $booking->id,
                        'customer_email' => $user->email,
                        'admin_emails_count' => count($adminEmails),
                        'reference_id' => $referenceId
                    ]);
} catch (\Exception $e) {
                    Log::error('Failed to send event payment failure notifications: ' . $e->getMessage());
                }
            }
            session([
                'failed_booking_data' => $bookingData,
                'failed_booking_id' => $booking->id
            ]);

            return response()->json([
                'status' => 'failed',
                'message' => 'Payment failed. You can retry your booking.',
                'booking_id' => $booking->id,
                'reference_id' => $referenceId,
                'notifications_sent' => $notificationsSent,
                'retry_url' => route('user.booking.retry', ['booking_id' => $booking->id])
            ]);
        } catch (\Exception $e) {
            Log::error('Error handling event payment failure: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'An error occurred while processing failed payment: ' . $e->getMessage()
            ], 500);
        }
    }

    public function retryBooking($bookingId)
    {
        $user = Auth::guard('user')->user();
        $failedBookingData = session('failed_booking_data');
        $failedBookingId = session('failed_booking_id');

        if (!$user || !$failedBookingData || $failedBookingId != $bookingId) {
            return redirect()->route('home')->with('error', 'No failed booking found to retry.');
        }
        session([
            'event_booking_data' => $failedBookingData
        ]);
        session()->forget(['failed_booking_data', 'failed_booking_id']);

        return redirect()->route('user.booking.summary')->with('success', 'Your booking has been restored. You can now retry your payment.');
    }

    public function successPage()
    {
        $payload = session('booking_success');

        if (!\App\Support\BookingSuccessAccess::professionalSessionIsAuthorized($payload)) {
            session()->forget('booking_success');

            return redirect()
                ->route('user.upcoming-appointment.index')
                ->with('error', 'No booking information found. Your confirmation session may have expired.');
        }

        $serviceId = (int) ($payload['service_id'] ?? 0);
        if ($serviceId < 1 && ! empty($payload['professional_id'])) {
            $professionalService = \App\Models\ProfessionalService::query()
                ->where('professional_id', (int) $payload['professional_id'])
                ->first();
            $serviceId = (int) ($professionalService?->service_id ?? 0);
        }
        $bookingId = (int) ($payload['booking_id'] ?? 0);
        $mcqQuestions = $serviceId > 0
            ? \App\Models\ServiceMCQ::pendingForBooking($serviceId, $bookingId, (int) Auth::guard('user')->id())
            : collect();

        return view('customer.booking.success', compact('mcqQuestions', 'serviceId', 'bookingId'));
    }

    public function bookingSuccessPage()
    {
        return $this->successPage();
    }

    public function resetBooking()
    {
        $previousUrl = url()->previous();
        $bookingData = session('booking_data');
        $professionalId = is_array($bookingData) ? ($bookingData['professional_id'] ?? null) : null;

        // The contact number and answers stay available for the next selection with this expert.
        $keepsDetails = is_array($bookingData) && isset($bookingData['mock_details']);
        if ($keepsDetails) {
            session(['booking_details_carry' => \Illuminate\Support\Arr::only($bookingData, ['professional_id', 'draft_owner_id', 'mock_details'])]);
        }
        session()->forget('booking_data');
        if (is_array($bookingData) && isset($bookingData['rate_id'])) {
            session()->flash('reselect_rate_id', (string) $bookingData['rate_id']);
        }

        session()->flash('success', $keepsDetails
            ? 'Choose a new time. Your contact number and answers are kept.'
            : 'Your booking has been reset. You can start fresh now.');
        if (preg_match('/professionals\/details\/(\d+)/', $previousUrl, $matches)) {
            $professionalId = $matches[1];
        }
        if ($professionalId) {
            $professional = \App\Models\Profile::where('professional_id', $professionalId)->first();
            $seoFriendlyName = \Illuminate\Support\Str::slug($professional ? $professional->name : 'Professional');

            return redirect()->to(route('professionals.details.simple', ['id' => $professionalId, 'professional_name' => $seoFriendlyName]).'#yk-book');
        }

        return redirect()->route('professionals');
    }
}
