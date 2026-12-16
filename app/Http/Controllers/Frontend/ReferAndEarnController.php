<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\ReferralAttribution;
use App\Models\User;
use App\Services\YuktiRewards\ReferralCodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReferAndEarnController extends Controller
{
    public function __invoke(Request $request, ReferralCodeGenerator $codes): Response
    {
        abort_unless(app()->isLocal() && config('refer-and-earn.preview_enabled'), 404);

        $user = $request->user('user');
        abort_unless($user instanceof User && $user->registration_completed, 403);

        $code = $codes->forUser($user);
        $inviteUrl = $code->is_active ? route('referral.landing', ['code' => $code->code]) : null;

        $friends = ReferralAttribution::query()
            ->where('referrer_user_id', $user->id)
            ->whereNotNull('signed_up_at')
            ->with('referee:id,name')
            ->orderByDesc('signed_up_at')
            ->orderByDesc('id')
            ->get();

        return response()->view('frontend.refer-and-earn.index', [
            'inviteCode' => $code->code,
            'inviteUrl' => $inviteUrl,
            'friends' => $friends,
            'friendDiscount' => '₹'.number_format(config('refer-and-earn.friend_discount_rupees')),
            'inviterReward' => '₹'.number_format(config('refer-and-earn.inviter_reward_rupees')),
            'validityMonths' => config('refer-and-earn.credit_validity_months'),
            'beforeLaunch' => $request->boolean('before_launch', true),
        ])->header('Cache-Control', 'private, no-store');
    }
}
