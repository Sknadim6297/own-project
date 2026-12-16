<?php

namespace App\Services\ReferAndEarn;

use App\Models\ReferralCreditAccount;
use App\Models\User;

/** On-demand internal expiry processing; intentionally not scheduled in Phase 6. */
class ReferralCreditExpiry
{
    public function __construct(private readonly ReferralCreditLedger $ledger)
    {
    }

    public function expireDueLots(User $owner): int
    {
        $account = ReferralCreditAccount::query()->where('user_id', $owner->id)->first();
        if ($account === null) {
            return 0;
        }

        $lotIds = $account->lots()->where('expires_at', '<=', now())->orderBy('expires_at')->pluck('id');
        $expired = 0;
        foreach ($lotIds as $lotId) {
            if ($this->ledger->expireLot($owner, (int) $lotId) !== null) {
                $expired++;
            }
        }

        return $expired;
    }
}
