<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ReferralCampaignVersion;
use App\Services\YuktiRewards\ReferralAttributionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public referral invite preview / code validation for the native app.
 * Capture only — never grants rewards or credits.
 */
class ReferralInviteApiController extends Controller
{
    public function __construct(
        private readonly ReferralAttributionService $attributions,
    ) {
    }

    public function preview(Request $request): JsonResponse
    {
        if (! (bool) config('refer-and-earn.preview_enabled', true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Refer & Earn is not available right now.',
            ], 404);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/\A[A-Za-z0-9]{6,32}\z/'],
        ]);

        $preview = $this->attributions->previewCode($validated['code']);
        if (! $preview['ok']) {
            return response()->json([
                'status' => 'error',
                'message' => $preview['message'] ?? 'This referral code is invalid or unavailable.',
            ], 404);
        }

        $campaign = ReferralCampaignVersion::query()->latest('version')->first();

        return response()->json([
            'status' => 'success',
            'code' => $preview['code'],
            'inviter' => $preview['inviter'],
            'discount_label' => $preview['discount_label'],
            'campaign' => $campaign === null ? null : [
                'friend_discount_label' => \App\Services\ReferAndEarn\ReferralSharing::formatPaise(
                    (int) $campaign->friend_discount_paise
                ),
                'inviter_reward_label' => \App\Services\ReferAndEarn\ReferralSharing::formatPaise(
                    (int) $campaign->inviter_reward_paise
                ),
                'before_launch' => true,
            ],
            'message' => $preview['message'],
        ]);
    }
}
