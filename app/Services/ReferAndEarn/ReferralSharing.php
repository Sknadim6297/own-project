<?php

namespace App\Services\ReferAndEarn;

use App\Models\ReferralCampaignVersion;
use App\Models\Tool;
use App\Models\User;
use App\Services\YuktiRewards\ReferralLinkBuilder;
use App\Support\ReferAndEarn\InvitationPreview;
use Illuminate\Http\Request;

class ReferralSharing
{
    public function __construct(private readonly ReferralLinkBuilder $links)
    {
    }

    public function availableOnPage(Request $request): bool
    {
        if (! $request->routeIs('tools.*', 'professionals.details', 'professionals.details.simple', 'event.details')) {
            return false;
        }

        if (InvitationPreview::customer($request) === null) {
            return false;
        }

        if ($request->routeIs('event.details') && ! config('yuktione.programmes_enabled')) {
            return false;
        }

        return ! $request->routeIs('tools.*') || Tool::query()->publiclyAvailable()
            ->where('route_name', $request->route()->getName())->exists();
    }

    public function forCustomer(User $customer, ReferralCampaignVersion $campaign): array
    {
        $code = $this->links->codeFor($customer);
        $url = $code->is_active ? $this->links->generalUrlForCode($code) : null;
        $discount = self::formatPaise($campaign->friend_discount_paise);
        $message = "Hi! I use YuktiOne to talk to trusted experts and use their tools. Join with my link and get {$discount} off your first session, tool or programme 🎁";

        return [
            'inviteCode' => $code->code,
            'inviteUrl' => $url,
            'friendDiscount' => $discount,
            'shareTitle' => 'YuktiOne referral invitation',
            'shareText' => $message."\n\nOr use my code: {$code->code}",
            'whatsAppUrl' => $url === null ? null : 'https://wa.me/?text='.rawurlencode(
                $message."\n\n👉 {$url}\n\nOr use my code: {$code->code}"
            ),
            'localQrPreview' => app()->isLocal(),
        ];
    }

    public static function formatPaise(int $paise): string
    {
        return '₹'.number_format(intdiv($paise, 100))
            .($paise % 100 === 0 ? '' : sprintf('.%02d', $paise % 100));
    }
}
