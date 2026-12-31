<?php

namespace App\Support;

use App\Helpers\ImageHelper;
use App\Models\Booking;
use App\Models\ConsultationCheckoutIntent;
use App\Models\Professional;
use App\Models\Rate;
use App\Services\Mobile\ExpertBookingCatalog;
use App\Services\Payments\ConsultationCheckoutIntents;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Display data for the booking result pages, built only from server-stored
 * booking, checkout and session records.
 */
class BookingConfirmation
{
    public static function fromMockCheckout(ConsultationCheckoutIntent $checkout, Booking $booking): array
    {
        $quote = $checkout->quote_snapshot;
        $bookingData = $quote['booking_data'] ?? [];
        $slots = $booking->timedates()->orderBy('date')->get(['date', 'time_slot'])
            ->map(fn ($slot) => ['date' => $slot->date, 'time_slot' => $slot->time_slot])->all();
        $paidAt = $checkout->captured_at ?? $checkout->booking_confirmed_at ?? $booking->created_at;

        return self::build($booking, [
            'professional_id' => $bookingData['professional_id'] ?? $booking->professional_id,
            'professional_name' => $quote['professional_name'] ?? null,
            'service_name' => $quote['service_name'] ?? $booking->service_name,
            'plan_type' => $bookingData['plan_type'] ?? $booking->plan_type,
            'rate_id' => $bookingData['rate_id'] ?? null,
            'bookings' => $slots ?: ($bookingData['bookings'] ?? []),
            'amounts' => $quote['gst_details'] ?? [],
        ], [
            'Order reference' => $checkout->mock_order_reference,
            'Payment reference' => $checkout->mock_payment_reference ?? $booking->transaction_id,
            'Payment date & time' => self::timestamp($paidAt),
            'Payment gateway' => 'YuktiOne mock gateway (development only)',
        ]);
    }

    public static function fromFailedMockCheckout(ConsultationCheckoutIntent $checkout): array
    {
        return self::fromUnpaidMockCheckout($checkout, 'Payment Failed', 'Attempt date & time') + [
            'reason' => 'The development gateway simulated a declined payment.',
            'retry_url' => route('user.booking.mock.retry', $checkout->public_id),
        ];
    }

    public static function fromCancelledMockCheckout(ConsultationCheckoutIntent $checkout): array
    {
        $draft = $checkout->quote_snapshot['booking_data']['draft_id'] ?? null;

        return self::fromUnpaidMockCheckout($checkout, 'Payment Cancelled', 'Cancellation date & time') + [
            'draft_restorable' => filled($draft) && SavedConsultationDraft::currentDraftId((int) $checkout->user_id) === $draft,
            'has_saved_booking' => (session('booking_data.draft_owner_id') === (int) $checkout->user_id
                && session()->has('booking_data.mock_details'))
                || SavedConsultationDraft::get((int) $checkout->user_id) !== null,
        ];
    }

    public static function returnUrl(ConsultationCheckoutIntent $checkout): string
    {
        $quote = $checkout->quote_snapshot;

        return self::returnToBookingUrl($quote['booking_data'] ?? [], $quote['professional_name'] ?? null);
    }

    /** An unpaid checkout has no booking, so every field comes from its server-stored quote. */
    private static function fromUnpaidMockCheckout(ConsultationCheckoutIntent $checkout, string $status, string $timeLabel): array
    {
        $quote = $checkout->quote_snapshot;
        $bookingData = $quote['booking_data'] ?? [];

        return self::build(null, [
            'professional_id' => $bookingData['professional_id'] ?? null,
            'professional_name' => $quote['professional_name'] ?? null,
            'service_name' => $quote['service_name'] ?? null,
            'plan_type' => $bookingData['plan_type'] ?? null,
            'rate_id' => $bookingData['rate_id'] ?? null,
            'bookings' => $bookingData['bookings'] ?? [],
            'amounts' => $quote['gst_details'] ?? [],
            'is_mock' => true,
            'payment_status' => $status,
        ], [
            'Order reference' => $checkout->mock_order_reference,
            'Checkout reference' => $checkout->public_id,
            'Payment reference' => $checkout->mock_payment_reference,
            $timeLabel => self::timestamp($checkout->updated_at),
            'Payment gateway' => 'YuktiOne mock gateway (development only)',
        ]) + [
            'return_url' => self::returnToBookingUrl($bookingData, $quote['professional_name'] ?? null),
            'completed' => self::completedBooking($checkout),
        ];
    }

    public static function fromExpiredMockCheckout(ConsultationCheckoutIntent $checkout): array
    {
        return self::fromUnpaidMockCheckout($checkout, $checkout->status === 'expired' ? 'Checkout Expired' : 'Checkout Inactive', 'Last updated');
    }

    /** @return array{reference: int, url: string}|null */
    private static function completedBooking(ConsultationCheckoutIntent $checkout): ?array
    {
        $replacement = app(ConsultationCheckoutIntents::class)->confirmedReplacement($checkout);
        $booking = $replacement
            ? Booking::where('consultation_checkout_intent_id', $replacement->id)->where('is_mock_payment', true)->first(['id'])
            : null;

        return $booking ? [
            'reference' => $booking->id,
            'url' => route('user.booking.mock.show', $replacement->public_id),
        ] : null;
    }

    /** The confirm page restores the selection only while this checkout's draft is still the current or saved draft. */
    private static function returnToBookingUrl(array $bookingData, ?string $professionalName): string
    {
        if (filled($bookingData['draft_id'] ?? null) && filled($bookingData['draft_owner_id'] ?? null)
            && SavedConsultationDraft::currentDraftId((int) $bookingData['draft_owner_id']) === $bookingData['draft_id']) {
            return route('user.booking');
        }
        if (empty($bookingData['professional_id'])) {
            return route('professionals');
        }

        return route('professionals.details.simple', [$bookingData['professional_id'], Str::slug((string) $professionalName)]).'#yk-book';
    }

    public static function fromSuccessSession(array $payload, ?Booking $booking): array
    {
        return self::build($booking, [
            'professional_id' => $payload['professional_id'] ?? $booking?->professional_id,
            'professional_name' => $payload['professional_name'] ?? null,
            'service_name' => $payload['service_name'] ?? $booking?->service_name,
            'plan_type' => $payload['plan_type'] ?? $booking?->plan_type,
            'is_sandbox_payment' => $payload['is_sandbox_payment'] ?? $booking?->is_sandbox_payment,
            'rate_id' => null,
            'bookings' => $payload['bookings'] ?? [],
            'amounts' => [
                'base_amount' => $payload['base_amount'] ?? $booking?->base_amount,
                'cgst' => $payload['cgst'] ?? $booking?->cgst_amount,
                'sgst' => $payload['sgst'] ?? $booking?->sgst_amount,
                'igst' => $payload['igst'] ?? $booking?->igst_amount,
                'total_with_gst' => $payload['amount'] ?? $booking?->amount,
            ],
        ], [
            'Order reference' => $booking?->razorpay_order_id,
            'Payment reference' => $booking?->payment_id,
            'Payment date & time' => self::timestamp($booking?->paid_date ?? $booking?->created_at),
            'Payment gateway' => match (true) {
                (bool) ($booking?->is_mock_payment) => 'YuktiOne mock gateway (development only)',
                (bool) ($booking?->is_sandbox_payment) => 'Cashfree Sandbox (test transaction)',
                $booking?->payment_gateway === 'cashfree' => 'Cashfree',
                default => 'Razorpay (historical)',
            },
        ]);
    }

    private static function build(?Booking $booking, array $source, array $transaction): array
    {
        $timezone = ExpertBookingCatalog::SLOT_TIMEZONE;
        $professional = $source['professional_id']
            ? Professional::with('profile')->find($source['professional_id'])
            : null;
        $rate = $source['rate_id'] ? Rate::find($source['rate_id']) : null;
        $expertName = trim((string) ($source['professional_name'] ?: $professional?->name ?: 'Your expert'));

        $sessions = collect($source['bookings'])->filter(fn ($entry) => is_array($entry) && ! empty($entry['date']))
            ->map(fn ($entry) => self::session($entry, $timezone))->values();
        $durations = $sessions->pluck('minutes')->filter()->unique();
        $sessionCount = $sessions->count();

        $purchase = null;
        if ($booking && \Illuminate\Support\Facades\Schema::hasColumn('bookings', 'session_plan_purchase_id') && $booking->session_plan_purchase_id) {
            $purchase = \App\Models\SessionPlanPurchase::query()->find($booking->session_plan_purchase_id);
        }
        $planSessions = $purchase?->session_count ?: max(1, (int) ($rate?->num_sessions ?: $sessionCount));
        $remaining = $purchase ? $purchase->remainingSessions() : 0;

        $facts = array_filter([
            'Sub-service' => $booking?->sub_service_name,
            'Consultation plan' => $rate?->session_type
                ? ucwords((string) $rate->session_type)
                : ($source['plan_type'] ? ucwords(str_replace('_', ' ', (string) $source['plan_type'])) : null),
            'Sessions' => $purchase
                ? 'Session '.((int) ($booking->session_plan_index ?: 1)).' of '.$planSessions
                : ($sessionCount ? $sessionCount.' '.Str::plural('session', $sessionCount) : null),
            'Remaining prepaid sessions' => $purchase ? (string) $remaining : null,
            'Plan valid till' => $purchase?->valid_till?->format('j M Y'),
            'Duration' => $durations->count() === 1 ? $durations->first().' minutes'.($sessionCount > 1 ? ' each' : '') : null,
            'Consultation mode' => $booking?->session_type ? ucwords(str_replace('_', ' ', (string) $booking->session_type)) : null,
        ]);

        $amounts = $source['amounts'];
        $taxes = array_filter([
            'CGST (9%)' => (float) ($amounts['cgst'] ?? 0),
            'SGST (9%)' => (float) ($amounts['sgst'] ?? 0),
            'IGST' => (float) ($amounts['igst'] ?? 0),
        ], fn ($amount) => $amount > 0);

        $isMock = $source['is_mock'] ?? (bool) $booking?->is_mock_payment;
        $paymentStatus = match (true) {
            isset($source['payment_status']) => $source['payment_status'],
            $isMock => 'Mock Payment Successful — No Real Funds Captured',
            $booking?->payment_status === 'paid' => 'Payment Successful',
            filled($booking?->payment_status) => ucwords(str_replace('_', ' ', (string) $booking->payment_status)),
            default => null,
        };

        return [
            'reference' => $booking?->id,
            'status' => $booking?->status ? ucwords(str_replace('_', ' ', (string) $booking->status)) : 'Confirmed',
            'expert' => [
                'name' => $expertName,
                'initials' => collect(preg_split('/\s+/', preg_replace('/\(.*?\)/', '', $expertName)))->filter()->take(2)
                    ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode(''),
                'photo' => ImageHelper::professionalPhotoUrl($professional?->profile?->photo),
                'service' => $source['service_name'] && $source['service_name'] !== 'N/A' ? $source['service_name'] : null,
            ],
            'facts' => $facts,
            'sessions' => $sessions->all(),
            'timezone' => Carbon::now($timezone)->format('T').' (GMT'.Carbon::now($timezone)->format('P').')',
            'fee' => isset($amounts['base_amount']) ? (float) $amounts['base_amount'] : null,
            'taxes' => $taxes,
            'total' => isset($amounts['total_with_gst']) ? (float) $amounts['total_with_gst'] : null,
            'is_mock' => $isMock,
            'is_sandbox' => (bool) ($source['is_sandbox_payment'] ?? $booking?->is_sandbox_payment),
            'payment_status' => $paymentStatus,
            'invoice_url' => $booking ? route('user.billing.download', $booking->id) : null,
            'transaction' => array_filter(
                ['Booking reference' => $booking ? '#'.$booking->id : null] + $transaction + ['Payment status' => $paymentStatus],
                fn ($value) => filled($value)
            ),
        ];
    }

    private static function session(array $entry, string $timezone): array
    {
        $parts = array_map('trim', preg_split('/\s+(?:to|-|–)\s+/u', (string) ($entry['time_slot'] ?? ''), 2));
        $start = $end = null;
        try {
            $start = Carbon::createFromFormat('h:i A', $parts[0], $timezone);
            $end = isset($parts[1]) ? Carbon::createFromFormat('h:i A', $parts[1], $timezone) : null;
        } catch (\Throwable) {
        }

        return [
            'date' => Carbon::parse($entry['date'], $timezone)->format('l, j F Y'),
            'time' => $start && $end ? $start->format('g:i A').' – '.$end->format('g:i A') : (string) ($entry['time_slot'] ?? ''),
            'minutes' => $start && $end && $end->gt($start) ? $start->diffInMinutes($end) : null,
        ];
    }

    private static function timestamp($value): ?string
    {
        return $value ? Carbon::parse($value)->setTimezone(ExpertBookingCatalog::SLOT_TIMEZONE)->format('j M Y, g:i A T') : null;
    }
}
