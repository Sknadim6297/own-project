<?php

namespace App\Services\ReferAndEarn;

use App\Models\ReferralCreditAccount;
use App\Models\ReferralCreditAllocation;
use App\Models\ReferralCreditEntry;
use App\Models\ReferralCreditLot;
use App\Models\User;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ReferralCreditLedger
{
    public function accountFor(User $owner): ReferralCreditAccount
    {
        return ReferralCreditAccount::query()->firstOrCreate(['user_id' => $owner->id]);
    }

    /** @return array{available: int, earned: int, used: int, expired: int} */
    public function balances(User $owner): array
    {
        $account = ReferralCreditAccount::query()->where('user_id', $owner->id)->first();
        if ($account === null) {
            return ['available' => 0, 'earned' => 0, 'used' => 0, 'expired' => 0];
        }

        $lots = $this->withLotAmounts($account->lots()->getQuery())->where('expires_at', '>', now())->get();
        $totals = $account->entries()
            ->select('kind')->selectRaw('SUM(amount_paise) AS total_paise')
            ->groupBy('kind')->pluck('total_paise', 'kind');

        return [
            'available' => $lots->sum(fn (ReferralCreditLot $lot) => max(0, $this->remaining($lot) - (int) $lot->held_paise)),
            'earned' => (int) ($totals['grant'] ?? 0),
            'used' => (int) ($totals['spend'] ?? 0),
            'expired' => (int) ($totals['expire'] ?? 0),
        ];
    }

    public function history(User $owner): Paginator
    {
        return ReferralCreditEntry::query()
            ->whereHas('account', fn (Builder $query) => $query->where('user_id', $owner->id))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->simplePaginate(20, ['*'], 'credit_page');
    }

    /**
     * Internal operation only. Future hold and ledger writers must take the same
     * account lock first. A held lot requires checkout reconciliation, not expiry.
     */
    public function expireLot(User $owner, int $lotId): ?ReferralCreditEntry
    {
        return DB::transaction(function () use ($owner, $lotId) {
            $account = ReferralCreditAccount::query()->where('user_id', $owner->id)->lockForUpdate()->firstOrFail();
            $lot = $this->withLotAmounts($account->lots()->getQuery())->withMax('allocations', 'id')
                ->lockForUpdate()->findOrFail($lotId);

            if ($lot->expires_at->isFuture() || (int) $lot->held_paise > 0) {
                return null;
            }

            $amount = $this->remaining($lot);
            if ($amount <= 0) {
                return null;
            }

            $reference = $lot->id.':'.($lot->allocations_max_id ?? 0);
            $entry = ReferralCreditEntry::query()->forceCreate([
                'account_id' => $account->id,
                'kind' => 'expire',
                'amount_paise' => $amount,
                'idempotency_key' => 'expire:lot:'.$reference,
                'source_type' => 'credit_lot',
                'source_reference' => $reference,
            ]);

            ReferralCreditAllocation::query()->forceCreate([
                'account_id' => $account->id,
                'entry_id' => $entry->id,
                'lot_id' => $lot->id,
                'amount_paise' => $amount,
            ]);

            return $entry;
        }, 3);
    }

    private function withLotAmounts(Builder $query): Builder
    {
        return $query->with('grantEntry:id,amount_paise')
            ->withSum(['allocations as debit_paise' => fn (Builder $allocation) => $allocation
                ->whereHas('entry', fn (Builder $entry) => $entry->whereIn('kind', ['spend', 'expire', 'reversal']))], 'amount_paise')
            ->withSum(['allocations as restored_paise' => fn (Builder $allocation) => $allocation
                ->whereHas('entry', fn (Builder $entry) => $entry->where('kind', 'restore'))], 'amount_paise')
            ->withSum(['reservations as held_paise' => fn (Builder $reservation) => $reservation
                ->where('status', 'held')], 'amount_paise');
    }

    private function remaining(ReferralCreditLot $lot): int
    {
        if ($lot->grantEntry === null) {
            return 0;
        }

        return $lot->grantEntry->amount_paise + (int) $lot->restored_paise - (int) $lot->debit_paise;
    }
}
