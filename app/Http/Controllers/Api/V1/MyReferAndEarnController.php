<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\DisplayName;
use App\Http\Controllers\Controller;
use App\Models\ReferralAttribution;
use App\Models\ReferralCampaignVersion;
use App\Models\ReferralCreditEntry;
use App\Models\User;
use App\Services\ReferAndEarn\ReferralCreditLedger;
use App\Services\ReferAndEarn\ReferralSharing;
use App\Services\Terms\TermsAcceptanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Native Refer & Earn hub — same campaign, ledger and attributions as the website
 * Refer & Earn preview (frontend.refer-and-earn.index).
 */
class MyReferAndEarnController extends Controller
{
    public function __construct(
        private readonly ReferralSharing $sharing,
        private readonly ReferralCreditLedger $ledger,
        private readonly TermsAcceptanceService $terms,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $feature = $this->featurePayload($user);

        if (! $feature['enabled']) {
            return response()->json([
                'status' => 'success',
                'feature' => $feature,
                'campaign' => null,
                'invite' => null,
                'balances' => null,
                'friends' => [],
                'credit_history' => [
                    'items' => [],
                    'meta' => ['has_more' => false, 'next_page' => null],
                ],
            ]);
        }

        $campaign = ReferralCampaignVersion::query()->latest('version')->first();
        if ($campaign === null) {
            $feature['enabled'] = false;
            $feature['disabled_reason'] = 'campaign_missing';

            return response()->json([
                'status' => 'success',
                'feature' => $feature,
                'campaign' => null,
                'invite' => null,
                'balances' => null,
                'friends' => [],
                'credit_history' => [
                    'items' => [],
                    'meta' => ['has_more' => false, 'next_page' => null],
                ],
            ]);
        }

        $invite = $this->sharing->forCustomer($user, $campaign);
        $balances = $this->ledger->balances($user);
        $friends = $this->friendsFor($user);
        $pendingPaise = collect($friends)->sum(fn (array $row) => (int) ($row['pending_paise'] ?? 0));
        $history = $this->historyPage($user, 1);

        return response()->json([
            'status' => 'success',
            'feature' => $feature,
            'campaign' => $this->presentCampaign($campaign),
            'invite' => [
                'code' => $invite['inviteCode'],
                'url' => $invite['inviteUrl'],
                'share_title' => $invite['shareTitle'],
                'share_text' => $invite['shareText'],
                'whatsapp_url' => $invite['whatsAppUrl'],
                'friend_discount_label' => $invite['friendDiscount'],
            ],
            'balances' => [
                'available_paise' => $balances['available'],
                'available_label' => ReferralSharing::formatPaise($balances['available']),
                'pending_paise' => $pendingPaise,
                'pending_label' => ReferralSharing::formatPaise($pendingPaise),
                'earned_paise' => $balances['earned'],
                'used_paise' => $balances['used'],
                'expired_paise' => $balances['expired'],
            ],
            'friends' => $friends,
            'credit_history' => $history,
        ]);
    }

    public function creditHistory(Request $request): JsonResponse
    {
        $user = $this->customer($request);
        $feature = $this->featurePayload($user);
        if (! $feature['enabled']) {
            return response()->json([
                'status' => 'success',
                'feature' => $feature,
                'items' => [],
                'meta' => ['has_more' => false, 'next_page' => null],
            ]);
        }

        $page = max(1, (int) $request->query('credit_page', 1));

        return response()->json([
            'status' => 'success',
            'feature' => $feature,
            ...$this->historyPage($user, $page),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function featurePayload(User $user): array
    {
        $previewEnabled = (bool) config('refer-and-earn.preview_enabled', true);
        $settlementEnabled = (bool) config('refer-and-earn.financial_settlement_enabled', false);
        $termsAccepted = $this->terms->hasAcceptedCurrent($user);

        return [
            'enabled' => $previewEnabled && $user->registration_completed && $termsAccepted,
            'preview_enabled' => $previewEnabled,
            'before_launch' => true,
            'credit_redemption_enabled' => false,
            'financial_settlement_enabled' => $settlementEnabled,
            'terms_accepted' => $termsAccepted,
            'disabled_reason' => ! $previewEnabled
                ? 'preview_disabled'
                : (! $user->registration_completed
                    ? 'registration_incomplete'
                    : (! $termsAccepted ? 'terms_required' : null)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCampaign(ReferralCampaignVersion $campaign): array
    {
        return [
            'version' => (int) $campaign->version,
            'friend_discount_paise' => (int) $campaign->friend_discount_paise,
            'friend_discount_label' => ReferralSharing::formatPaise((int) $campaign->friend_discount_paise),
            'inviter_reward_paise' => (int) $campaign->inviter_reward_paise,
            'inviter_reward_label' => ReferralSharing::formatPaise((int) $campaign->inviter_reward_paise),
            'reward_trigger' => (string) $campaign->reward_trigger,
            'max_credit_per_payment_paise' => (int) $campaign->max_credit_per_payment_paise,
            'monthly_reward_limit' => (int) $campaign->monthly_reward_limit,
            'credit_validity_months' => (int) $campaign->credit_validity_months,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function friendsFor(User $user): array
    {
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

        return $friends->map(function (ReferralAttribution $friend) {
            $name = trim((string) $friend->referee?->name);
            $claim = $friend->purchaseClaim;
            $reward = $claim?->reward;
            $category = match ($claim?->purchase_type) {
                'session' => 'Session',
                'tool' => 'Tool',
                'programme' => 'Programme',
                default => null,
            };
            $completion = $friend->activated_at ? match ($friend->activation_meta['kind'] ?? null) {
                'expert_booking' => 'Completed a session booking',
                'tool_completion' => 'Completed a tool',
                default => null,
            } : null;
            if ($claim?->completed_at) {
                $completion = 'First purchase completed';
            }

            $pendingPaise = $reward?->status === 'pending' ? (int) $reward->amount_paise : 0;
            $earnedPaise = null;
            $earnedLabel = null;
            $pendingLabel = null;
            $statusLabel = null;

            if ($reward?->status === 'earned' && $reward->grantEntry) {
                $earnedPaise = (int) $reward->grantEntry->amount_paise;
                $earnedLabel = '+'.ReferralSharing::formatPaise($earnedPaise);
            } elseif ($reward?->status === 'pending') {
                $pendingLabel = ReferralSharing::formatPaise($pendingPaise).' on the way';
            } elseif ($reward?->status === 'reversed') {
                $statusLabel = 'Reward reversed';
            } elseif ($reward?->status === 'void') {
                $statusLabel = 'Reward not earned';
            }

            return [
                'id' => (int) $friend->id,
                'name' => $name !== '' ? DisplayName::present($name) : 'Name unavailable',
                'initial' => Str::upper(Str::substr($name !== '' ? $name : 'F', 0, 1)),
                'joined_at' => optional($friend->signed_up_at)?->toIso8601String(),
                'joined_label' => $friend->signed_up_at?->format('j M'),
                'category' => $category,
                'progress' => array_values(array_filter([
                    'Joined',
                    $completion,
                    $claim?->paid_at && ! $completion ? 'First purchase paid' : null,
                ])),
                'reward_status' => $reward?->status,
                'status_label' => $statusLabel,
                'earned_paise' => $earnedPaise,
                'earned_label' => $earnedLabel,
                'pending_paise' => $pendingPaise,
                'pending_label' => $pendingLabel,
            ];
        })->values()->all();
    }

    /**
     * @return array{items: list<array<string, mixed>>, meta: array{has_more: bool, next_page: int|null}}
     */
    private function historyPage(User $user, int $page): array
    {
        /** @var \Illuminate\Pagination\Paginator $paginator */
        $paginator = ReferralCreditEntry::query()
            ->whereHas('account', fn (Builder $query) => $query->where('user_id', $user->id))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->simplePaginate(20, ['*'], 'credit_page', $page);

        $items = collect($paginator->items())->map(function (ReferralCreditEntry $entry) {
            $label = match ($entry->kind) {
                'grant' => 'Referral credit earned',
                'spend' => 'Credit used',
                'expire' => 'Credit expired',
                'restore' => 'Credit restored',
                'reversal' => 'Credit reversed',
                default => 'Credit update',
            };
            $credit = $entry->isCredit();

            return [
                'id' => (int) $entry->id,
                'kind' => $entry->kind,
                'label' => $label,
                'amount_paise' => (int) $entry->amount_paise,
                'amount_label' => ($credit ? '+' : '−').ReferralSharing::formatPaise((int) $entry->amount_paise),
                'is_credit' => $credit,
                'created_at' => optional($entry->created_at)?->toIso8601String(),
                'created_label' => $entry->created_at?->format('j M'),
            ];
        })->values()->all();

        return [
            'items' => $items,
            'meta' => [
                'has_more' => $paginator->hasMorePages(),
                'next_page' => $paginator->hasMorePages() ? $page + 1 : null,
            ],
        ];
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
