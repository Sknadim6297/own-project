<?php

namespace App\Services\Booking;

use App\Mail\BookingSummaryMail;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\BookingTimedate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * One booking confirmation email per recipient, including the saved meeting link.
 */
class BookingConfirmationMailer
{
    public function send(Booking $booking): void
    {
        $booking->loadMissing('professional');
        $professional = $booking->professional;
        if (! $professional) {
            return;
        }

        $timedates = BookingTimedate::query()->where('booking_id', $booking->id)->get();

        try {
            if (filled($booking->customer_email)) {
                Mail::to($booking->customer_email)->send(new BookingSummaryMail(
                    $booking,
                    $professional,
                    $timedates
                ));
            }

            if (filled($professional->email)) {
                Mail::to($professional->email)->send(new BookingSummaryMail(
                    $booking,
                    $professional,
                    $timedates,
                    'professional'
                ));
            }

            foreach (Admin::query()->whereNotNull('email')->pluck('email')->filter() as $adminEmail) {
                Mail::to($adminEmail)->send(new BookingSummaryMail(
                    $booking,
                    $professional,
                    $timedates,
                    'admin'
                ));
            }
        } catch (\Throwable $e) {
            Log::error('Booking confirmation email failed', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
