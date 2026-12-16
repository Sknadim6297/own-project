<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Helpers\DisplayName;
use App\Models\ReferralCampaignVersion;
use App\Services\YuktiRewards\ReferralAttributionService;
use App\Support\Auth\AuthIntent;
use App\Support\ReferAndEarn\InvitationPreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Public referral deep-link landings. Capture only — never grants YuktiPoints.
 */
class ReferralLandingController extends Controller
{
    public function __construct(
        private readonly ReferralAttributionService $attributions,
    ) {
    }

    public function general(Request $request, string $code): RedirectResponse|Response
    {
        $campaign = $this->previewCampaign($request);
        $result = $this->attributions->captureFromLanding($code, 'general', campaign: $campaign);
        if ($campaign === null || ! $this->isGuest($request)) {
            return $this->respond($result);
        }

        return $this->invitationView($this->feedback($code, $result), $result['ok'] ? 200 : 404);
    }

    public function invitation(Request $request): Response
    {
        abort_unless(InvitationPreview::enabled($request), 404);
        abort_unless($this->isGuest($request), 403);

        return $this->invitationView($request->session()->get('referral_feedback'));
    }

    public function apply(Request $request): RedirectResponse
    {
        abort_unless(InvitationPreview::enabled($request), 404);
        abort_unless($this->isGuest($request), 403);

        $code = $request->input('referral_code');
        $campaign = $this->previewCampaign($request);
        if (! is_string($code) || ! preg_match('/\A[A-Z0-9]{6,32}\z/', strtoupper(trim($code))) || $campaign === null) {
            return redirect()->route('referral.invitation')->with('referral_feedback', 'Enter a valid, available referral code.');
        }

        $result = $this->attributions->captureFromLanding($code, 'general', campaign: $campaign);

        return redirect()->route('referral.invitation')->with('referral_feedback', $this->feedback($code, $result));
    }

    public function tool(Request $request, string $code, string $tool): RedirectResponse
    {
        return $this->respond($this->attributions->captureFromLanding($code, 'tool', $tool));
    }

    public function expert(Request $request, string $code, int $professional): RedirectResponse
    {
        return $this->respond($this->attributions->captureFromLanding($code, 'expert', null, $professional));
    }

    private function previewCampaign(Request $request): ?ReferralCampaignVersion
    {
        return InvitationPreview::enabled($request) && $this->isGuest($request)
            ? ReferralCampaignVersion::query()->latest('version')->first() : null;
    }

    private function isGuest(Request $request): bool
    {
        return ! $request->user('user') && ! $request->user('professional') && ! $request->user('admin');
    }

    private function feedback(string $requestedCode, array $result): ?string
    {
        if (! $result['ok']) {
            return 'This referral code is invalid or unavailable.';
        }

        $current = $this->attributions->currentCapture();
        if ($current && $current['code']->code !== strtoupper(trim($requestedCode))) {
            return 'Your first valid referral code remains applied.';
        }

        return null;
    }

    private function invitationView(?string $feedback, int $status = 200): Response
    {
        $current = $this->attributions->currentCapture();
        $version = $current['capture']['campaign_version_id'] ?? null;
        $campaign = $version ? ReferralCampaignVersion::query()->find($version) : null;
        $discount = $campaign?->friend_discount_paise;

        return response()->view('frontend.refer-and-earn.invitation', [
            'code' => $current['code']->code ?? null,
            'inviter' => $current ? (Str::before(DisplayName::present($current['code']->user->name), ' ') ?: 'A friend') : null,
            'discount' => $discount === null ? null : '₹'.number_format(intdiv($discount, 100))
                .($discount % 100 === 0 ? '' : sprintf('.%02d', $discount % 100)),
            'feedback' => $feedback ?? ($current && $campaign === null ? 'Your existing referral remains applied without a preview discount.' : null),
            'registerUrl' => AuthIntent::registerUrl(AuthIntent::CUSTOMER),
            'loginUrl' => AuthIntent::loginUrl(AuthIntent::CUSTOMER),
        ], $status)->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * @param  array{ok:bool, redirect:string, captured:bool, message:?string}  $result
     */
    private function respond(array $result): RedirectResponse
    {
        return redirect()->to($result['redirect']);
    }
}
