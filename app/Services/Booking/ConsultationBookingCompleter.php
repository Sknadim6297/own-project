<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Rate;
use App\Models\User;
use App\Support\Catalogue\YuktiOneSessionPlans;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Confirms consultation bookings without a payment gateway (Free Hand only).
 */
class ConsultationBookingCompleter
{
    public function completeFreeHand(
        User $user,
        Professional $professional,
        Rate $rate,
        array $picks,
        string $phone,
        ?string $serviceName = null,
    ): Booking {
        if (! YuktiOneSessionPlans::isFreeHandRate($rate)) {
            throw new \InvalidArgumentException('not_free_hand_rate');
        }

        foreach ($picks as $entry) {
            if (BookingTimedate::isSlotBooked($professional->id, $entry['date'], $entry['time_slot'])) {
                throw new \RuntimeException('slot_conflict');
            }
        }

        $amounts = YuktiOneSessionPlans::zeroCheckoutAmounts();
        $serviceName = $serviceName ?: $this->resolveServiceName($professional);
        $paymentId = 'FREEHAND-'.Str::upper(Str::random(12));

        return DB::transaction(function () use ($user, $professional, $rate, $picks, $phone, $amounts, $serviceName, $paymentId) {
            foreach ($picks as $entry) {
                if (BookingTimedate::isSlotBooked($professional->id, $entry['date'], $entry['time_slot'])) {
                    throw new \RuntimeException('slot_conflict');
                }
            }

            $first = Carbon::parse($picks[0]['date']);
            $booking = new Booking();
            $booking->user_id = $user->id;
            $booking->professional_id = $professional->id;
            $booking->plan_type = strtolower(str_replace(' ', '_', (string) $rate->session_type));
            $booking->customer_phone = $phone;
            $booking->service_name = $serviceName;
            $booking->session_type = 'online';
            $booking->customer_name = $user->name;
            $booking->customer_email = $user->email;
            $booking->amount = $amounts['total'];
            $booking->base_amount = $amounts['base_amount'];
            $booking->cgst_amount = $amounts['cgst'];
            $booking->sgst_amount = $amounts['sgst'];
            $booking->igst_amount = $amounts['igst'];
            $booking->payment_id = $paymentId;
            $booking->payment_status = 'paid';
            $booking->paid_status = 'paid';
            $booking->payment_method = 'free_hand';
            $booking->status = 'confirmed';
            $booking->month = $first->format('M');
            $booking->booking_date = $first->format('Y-m-d');
            $booking->days = json_encode(array_map(fn ($b) => Carbon::parse($b['date'])->day, $picks));
            $booking->time_slot = json_encode(array_column($picks, 'time_slot'));
            $booking->save();

            foreach ($picks as $entry) {
                BookingTimedate::create([
                    'booking_id' => $booking->id,
                    'date' => Carbon::parse($entry['date'])->format('Y-m-d'),
                    'time_slot' => $entry['time_slot'],
                    'status' => 'pending',
                ]);
            }

            return $booking->fresh('timedates');
        }, 3);
    }

    private function resolveServiceName(Professional $professional): string
    {
        $ps = ProfessionalService::with('service')->where('professional_id', $professional->id)->first();
        if ($ps?->service?->name) {
            return (string) $ps->service->name;
        }

        return (string) ($ps?->service_name ?? 'Consultation');
    }

    public function afterConfirm(Booking $booking): void
    {
        try {
            app(\App\Services\Meetings\MeetingSessionService::class)->provisionBooking($booking->fresh('timedates'), false);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Meeting link provisioning failed after free-hand booking', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
        }

        app(\App\Services\Booking\BookingConfirmationMailer::class)->send($booking->fresh(['timedates', 'professional']));
    }
}