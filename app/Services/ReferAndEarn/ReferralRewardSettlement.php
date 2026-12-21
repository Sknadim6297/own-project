<?php

namespace App\Services\ReferAndEarn;

use App\Models\Booking;
use App\Models\BookingTimedate;
use App\Models\ReferralCreditAccount;
use App\Models\ReferralCreditEntry;
use App\Models\ReferralCreditLot;
use App\Models\ReferralPurchaseClaim;
use App\Models\ReferralReward;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Internal ledger writer. It cannot grant until a future code-level launch authorization. */
class ReferralRewardSettlement
{
    /**
     * Month boundaries and expiry are explicit inputs: this service deliberately
     * does not choose the unresolved calendar basis, timezone, or expiry semantics.
     *
     * @return array{status:string,entry:?ReferralCreditEntry}
     */
    public function settle(
        int $rewardId,
        CarbonImmutable $monthStart,
        CarbonImmutable $monthEnd,
        string $monthlyLimitBasis,
        CarbonImmutable $expiresAt,
    ): array {
        if (! config('refer-and-earn.financial_settlement_enabled')) {
            return ['status' => 'settlement_disabled', 'entry' => null];
        }

        if ($monthStart->greaterThan($monthEnd)
            || $monthStart->getTimezone()->getName() !== $monthEnd->getTimezone()->getName()
            || ! in_array($monthlyLimitBasis, ['purchase_paid', 'purchase_completed', 'reward_granted'], true)
            || $expiresAt->isPast()) {
            return ['status' => 'invalid_approved_policy_window', 'entry' => null];
        }

        return DB::transaction(function () use ($rewardId, $monthStart, $monthEnd, $monthlyLimitBasis, $expiresAt) {
            $reward = ReferralReward::query()->lockForUpdate()->find($rewardId);
            if ($reward === null) {
                return ['status' => 'not_found', 'entry' => null];
            }

            $claim = ReferralPurchaseClaim::query()->with([
                'attribution.referrer',
                'attribution.referee',
                'campaignVersion',
            ])
                ->lockForUpdate()->find($reward->purchase_claim_id);
            $attribution = $claim?->attribution;
            $campaign = $claim?->campaignVersion;
            if ($claim === null || $attribution === null || $campaign === null
                || (int) $claim->campaign_version_id !== (int) $attribution->campaign_version_id
                || (int) $attribution->referrer_user_id === (int) $attribution->referee_user_id
                || ! in_array($attribution->status, ['joined', 'activated', 'rewarded'], true)
                || $attribution->signed_up_at === null
                || ! $attribution->referee?->registration_completed
                || ! $attribution->referrer
                || $claim->paid_at === null || $claim->payment_evidence_at === null
                || ! $claim->payment_reference || ! $claim->order_reference) {
                return ['status' => 'unverified_purchase', 'entry' => null];
            }

            if ($campaign->reward_trigger === 'first_purchase_completed' && $claim->completed_at === null) {
                return ['status' => 'awaiting_completion', 'entry' => null];
            }

            if ($claim->purchase_type === 'session' && ! $this->bookingRemainsEligible($claim)) {
                return ['status' => 'booking_not_eligible', 'entry' => null];
            }

            $account = ReferralCreditAccount::query()->firstOrCreate(['user_id' => $attribution->referrer_user_id]);
            $account = ReferralCreditAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

            $existing = ReferralCreditEntry::query()->where('referral_reward_id', $reward->id)->first();
            if ($existing !== null) {
                return ['status' => 'already_settled', 'entry' => $existing];
            }

            $monthColumn = match ($monthlyLimitBasis) {
                'purchase_paid' => 'referral_purchase_claims.paid_at',
                'purchase_completed' => 'referral_purchase_claims.completed_at',
                'reward_granted' => 'referral_credit_entries.created_at',
            };
            $monthlyGrants = ReferralCreditEntry::query()
                ->join('referral_rewards', 'referral_rewards.id', '=', 'referral_credit_entries.referral_reward_id')
                ->join('referral_purchase_claims', 'referral_purchase_claims.id', '=', 'referral_rewards.purchase_claim_id')
                ->where('referral_credit_entries.account_id', $account->id)
                ->where('referral_credit_entries.kind', 'grant')
                ->whereNotNull($monthColumn)
                ->whereBetween($monthColumn, [$monthStart, $monthEnd])
                ->count('referral_credit_entries.id');
            if ($monthlyGrants >= $campaign->monthly_reward_limit) {
                return ['status' => 'monthly_limit_policy_resolution_required', 'entry' => null];
            }

            if ($reward->status !== 'pending' || (int) $reward->amount_paise !== (int) $campaign->inviter_reward_paise
                || $reward->amount_paise <= 0) {
                return ['status' => 'reward_not_settleable', 'entry' => null];
            }

            $entry = ReferralCreditEntry::query()->forceCreate([
                'account_id' => $account->id,
                'referral_reward_id' => $reward->id,
                'kind' => 'grant',
                'amount_paise' => $reward->amount_paise,
                'idempotency_key' => 'referral-reward:'.$reward->id,
                'source_type' => 'referral_reward',
                'source_reference' => (string) $reward->id,
            ]);
            ReferralCreditLot::query()->forceCreate([
                'account_id' => $account->id,
                'grant_entry_id' => $entry->id,
                'expires_at' => $expiresAt,
            ]);

            $reward->forceFill(['status' => 'earned', 'earned_at' => now()])->save();

            return ['status' => 'settled', 'entry' => $entry];
        }, 3);
    }

    /**
     * Gateway refunds/cancellation history is not reliably represented on bookings.
     * This remains an explicit reconciliation blocker, never an automatic clawback.
     */
    public function reconciliationDisposition(string $eventType): string
    {
        return in_array($eventType, ['refund', 'chargeback', 'cancellation', 'failed_fulfilment'], true)
            ? 'manual_review_required'
            : 'unsupported_event';
    }

    /** Read-only hook for a future refund/chargeback reconciler; never claws back credit. */
    public function paymentNeedsReview(string $paymentReference, string $eventType): array
    {
        $claim = ReferralPurchaseClaim::query()->with('reward')
            ->where('payment_reference', $paymentReference)->first();

        return [
            'disposition' => $this->reconciliationDisposition($eventType),
            'claim_id' => $claim?->id,
            'reward_status' => $claim?->reward?->status,
            'automatic_mutation' => false,
        ];
    }

    private function bookingRemainsEligible(ReferralPurchaseClaim $claim): bool
    {
        $bookingId = (int) str_replace('booking:', '', $claim->purchase_reference);
        $booking = Booking::query()->lockForUpdate()->find($bookingId);
        if ($booking === null || $booking->is_mock_payment || (string) $booking->payment_status !== 'paid'
            || (int) $booking->user_id !== (int) $claim->attribution?->referee_user_id
            || (string) $booking->payment_id !== (string) $claim->payment_reference
            || (string) $booking->razorpay_order_id !== (string) $claim->order_reference
            || in_array(strtolower((string) $booking->status), ['cancelled', 'canceled', 'refunded', 'failed'], true)) {
            return false;
        }

        $slots = BookingTimedate::query()->where('booking_id', $booking->id)->lockForUpdate()->get();
        if ($slots->contains(fn ($slot) => in_array(strtolower((string) $slot->status), ['cancelled', 'canceled'], true))) {
            return false;
        }

        return $claim->completed_at === null || ($slots->isNotEmpty()
            && $slots->every(fn ($slot) => strtolower((string) $slot->status) === 'completed'));
    }
}
