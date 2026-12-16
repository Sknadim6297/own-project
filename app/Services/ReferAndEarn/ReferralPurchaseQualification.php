<?php

namespace App\Services\ReferAndEarn;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\ReferralAttribution;
use App\Models\ReferralPurchaseClaim;
use App\Models\ReferralReward;
use App\Models\ReferralCreditAccount;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Internal adapters for evidence-backed Expert Session qualification. */
class ReferralPurchaseQualification
{
    public function hasCampaignAttribution(int $customerId): bool
    {
        return ReferralAttribution::query()
            ->where('referee_user_id', $customerId)
            ->whereIn('status', ['joined', 'activated', 'rewarded'])
            ->whereNotNull('signed_up_at')
            ->whereNotNull('campaign_version_id')
            ->whereIn('referral_type', ['general', 'expert'])
            ->whereColumn('referrer_user_id', '<>', 'referee_user_id')
            ->whereHas('referee', fn ($query) => $query->where('registration_completed', true))
            ->exists();
    }

    /**
     * Call only after RazorpayPaymentGuard has fetched a captured payment from
     * Razorpay and the confirmed booking has been durably stored.
     */
    public function recordPaidBooking(Booking $booking, CapturedPaymentEvidence $evidence): ?ReferralPurchaseClaim
    {
        if (! $booking->exists || (int) $booking->user_id <= 0
            || (string) $booking->payment_status !== 'paid'
            || (string) $booking->payment_id !== $evidence->paymentId
            || (string) $booking->razorpay_order_id !== $evidence->orderId
            || self::decimalAmountToPaise($booking->amount) !== $evidence->amountPaise
            || in_array(strtolower((string) $booking->status), ['cancelled', 'canceled', 'refunded', 'failed'], true)) {
            return null;
        }

        return DB::transaction(function () use ($booking, $evidence) {
            $lockedBooking = Booking::query()->lockForUpdate()->find($booking->id);
            if ($lockedBooking === null || (int) $lockedBooking->user_id !== (int) $booking->user_id
                || (string) $lockedBooking->payment_id !== $evidence->paymentId
                || (string) $lockedBooking->razorpay_order_id !== $evidence->orderId
                || (string) $lockedBooking->payment_status !== 'paid'
                || self::decimalAmountToPaise($lockedBooking->amount) !== $evidence->amountPaise
                || in_array(strtolower((string) $lockedBooking->status), ['cancelled', 'canceled', 'refunded', 'failed'], true)
                || BookingTimedate::query()->where('booking_id', $lockedBooking->id)
                    ->whereIn('status', ['cancelled', 'canceled'])->lockForUpdate()->exists()) {
                return null;
            }

            $attribution = ReferralAttribution::query()
                ->where('referee_user_id', $lockedBooking->user_id)
                ->whereIn('status', ['joined', 'activated', 'rewarded'])
                ->whereNotNull('signed_up_at')
                ->whereNotNull('campaign_version_id')
                ->whereIn('referral_type', ['general', 'expert'])
                ->whereColumn('referrer_user_id', '<>', 'referee_user_id')
                ->whereHas('referee', fn ($query) => $query->where('registration_completed', true))
                ->lockForUpdate()->first();
            if ($attribution === null || ! $attribution->campaignVersion()->exists()) {
                return null;
            }

            if ($attribution->referral_type === 'expert'
                && ((string) $attribution->target_type !== 'professional'
                    || (int) $attribution->target_id !== (int) $lockedBooking->professional_id)) {
                return null;
            }
            if (! in_array($attribution->referral_type, ['general', 'expert'], true)) {
                return null;
            }

            $existing = ReferralPurchaseClaim::query()
                ->where('referral_attribution_id', $attribution->id)
                ->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->purchase_reference !== 'booking:'.$lockedBooking->id
                    || $existing->payment_reference !== $evidence->paymentId
                    || $existing->order_reference !== $evidence->orderId) {
                    return null; // This attribution already claimed its first purchase.
                }

                return $existing;
            }

            // A prior paid session means this is not the customer's first purchase.
            if (Booking::query()->where('user_id', $lockedBooking->user_id)
                ->where('payment_status', 'paid')
                ->where('id', '<>', $lockedBooking->id)->exists()) {
                return null;
            }

            $claim = ReferralPurchaseClaim::query()->forceCreate([
                'referral_attribution_id' => $attribution->id,
                'campaign_version_id' => $attribution->campaign_version_id,
                'purchase_type' => 'session',
                'purchase_reference' => 'booking:'.$lockedBooking->id,
                'payment_reference' => $evidence->paymentId,
                'order_reference' => $evidence->orderId,
                'payment_evidence_at' => $evidence->verifiedAt,
                'paid_at' => $evidence->verifiedAt,
            ]);

            // Pending is not spendable. Settlement remains separately disabled.
            ReferralReward::query()->forceCreate([
                'purchase_claim_id' => $claim->id,
                'amount_paise' => $claim->campaignVersion->inviter_reward_paise,
                'status' => 'pending',
            ]);

            ReferralCreditAccount::query()->firstOrCreate(['user_id' => $attribution->referrer_user_id]);

            return $claim->refresh();
        }, 3);
    }

    /** Mark a paid claim completed only after every trusted booking slot is completed. */
    public function recordCompletedBooking(int $bookingId): ?ReferralPurchaseClaim
    {
        return DB::transaction(function () use ($bookingId) {
            $booking = Booking::query()->lockForUpdate()->find($bookingId);
            $slots = $booking === null ? collect() : BookingTimedate::query()
                ->where('booking_id', $booking->id)->lockForUpdate()->get();
            if ($booking === null || (string) $booking->payment_status !== 'paid'
                || ! $booking->payment_id || ! $booking->razorpay_order_id
                || in_array(strtolower((string) $booking->status), ['cancelled', 'canceled', 'refunded', 'failed'], true)
                || $slots->isEmpty()
                || ! $slots->every(fn ($slot) => strtolower((string) $slot->status) === 'completed')) {
                return null;
            }

            $claim = ReferralPurchaseClaim::query()
                ->where('purchase_type', 'session')
                ->where('purchase_reference', 'booking:'.$booking->id)
                ->where('payment_reference', $booking->payment_id)
                ->where('order_reference', $booking->razorpay_order_id)
                ->lockForUpdate()->first();
            if ($claim === null || $claim->paid_at === null) {
                return null;
            }

            if ($claim->completed_at === null) {
                $claim->forceFill(['completed_at' => now()])->save();
            }

            return $claim->refresh();
        }, 3);
    }

    public static function decimalAmountToPaise(mixed $amount): int
    {
        $value = trim((string) $amount);
        if (! preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/', $value, $matches)) {
            throw new InvalidArgumentException('Booking amount is not a valid INR decimal.');
        }

        return ((int) $matches[1] * 100) + (int) str_pad($matches[2] ?? '', 2, '0');
    }
}
