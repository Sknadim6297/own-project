<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\ReferralAttribution;
use App\Models\ReferralCampaignVersion;
use App\Services\ReferAndEarn\ReferralCreditLedger;
use App\Services\ReferAndEarn\ReferralSharing;
use App\Support\ReferAndEarn\InvitationPreview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ReferAndEarnController extends Controller
{
    public function sharingPanel(Request $request, ReferralSharing $sharing): Response
    {
        abort_unless(InvitationPreview::enabled($request), 404);
        $user = InvitationPreview::customer($request);
        abort_unless($user !== null, 403);

        $campaign = ReferralCampaignVersion::query()->latest('version')->firstOrFail();
        $invite = $sharing->forCustomer($user, $campaign);
        abort_if($invite['inviteUrl'] === null, 404);

        return response()->view('frontend.refer-and-earn.partials.sharing-panel', $invite)
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex');
    }

    public function __invoke(Request $request, ReferralSharing $sharing, ReferralCreditLedger $ledger): Response
    {
        abort_unless(InvitationPreview::enabled($request), 404);

        $user = InvitationPreview::customer($request);
        abort_unless($user !== null, 403);

        $campaign = ReferralCampaignVersion::query()->latest('version')->firstOrFail();
        $invite = $sharing->forCustomer($user, $campaign);
        $data = DB::transaction(function () use ($request, $user, $campaign, $ledger) {
            $friends = ReferralAttribution::query()
                ->where('referrer_user_id', $user->id)
                ->whereNotNull('signed_up_at')
                ->with([
                    'referee:id,name',
                    'purchaseClaim.reward.grantEntry' => fn ($grant) => $grant->whereHas(
                        'account', fn (Builder $account) => $account->where('user_id', $user->id)
                    ),
                ])
                ->orderByDesc('signed_up_at')
                ->orderByDesc('id')
                ->get();

            $pending = $friends->sum(function (ReferralAttribution $friend) {
                $reward = $friend->purchaseClaim?->reward;

                return $reward?->status === 'pending' ? $reward->amount_paise : 0;
            });
            $formatPaise = ReferralSharing::formatPaise(...);

            return [
                'friends' => $friends,
                'inviterReward' => $formatPaise($campaign->inviter_reward_paise),
                'validityMonths' => $campaign->credit_validity_months,
                'availableCredit' => $formatPaise($ledger->balances($user)['available']),
                'pendingCredit' => $formatPaise($pending),
                'creditHistory' => $ledger->history($user)->appends($request->only('before_launch')),
                'historyExpanded' => $request->has('credit_page'),
                'formatPaise' => $formatPaise,
                'beforeLaunch' => $request->boolean('before_launch', true),
            ];
        });

        return response()->view('frontend.refer-and-earn.index', $invite + $data)->header('Cache-Control', 'private, no-store');
    }
}
