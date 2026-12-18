<?php

namespace App\Services\YuktiRewards;

use App\Helpers\DisplayName;
use App\Models\Professional;
use App\Models\ReferralAttribution;
use App\Models\ReferralCampaignVersion;
use App\Models\ReferralCode;
use App\Models\Tool;
use App\Models\User;
use App\Services\ReferAndEarn\ReferralSharing;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReferralAttributionService
{
    public function __construct(
        private readonly ReferralCaptureStore $store,
        private readonly ReferralLinkBuilder $links,
    ) {
    }

    /**
     * Resolve a public referral landing, store first-touch capture for guests, return redirect URL.
     *
     * @return array{ok:bool, redirect:string, captured:bool, message:?string}
     */
    public function captureFromLanding(
        string $code,
        string $referralType,
        ?string $toolKey = null,
        ?int $professionalId = null,
        ?ReferralCampaignVersion $campaign = null,
    ): array {
        $fallback = route('home');

        // Authenticated customers are never attributed as new signups from a link open.
        if (Auth::guard('user')->check()) {
            $destination = $this->safeDestinationOnly($code, $referralType, $toolKey, $professionalId) ?? $fallback;

            return [
                'ok' => true,
                'redirect' => $destination,
                'captured' => false,
                'message' => 'Authenticated customer — signup attribution skipped.',
            ];
        }

        // Other guards (admin/professional) also skip signup attribution.
        if (Auth::guard('admin')->check() || Auth::guard('professional')->check()) {
            return [
                'ok' => true,
                'redirect' => $fallback,
                'captured' => false,
                'message' => 'Non-customer guard — signup attribution skipped.',
            ];
        }

        $resolved = $this->resolveReferral($code, $referralType, $toolKey, $professionalId);
        if ($resolved === null) {
            // Uniform redirect for invalid codes/targets (limits enumeration).
            return [
                'ok' => false,
                'redirect' => $fallback,
                'captured' => false,
                'message' => 'Invalid referral.',
            ];
        }

        $payload = [
            'code' => $resolved['code']->code,
            'referral_type' => $resolved['referral_type'],
            'target_type' => $resolved['target_type'],
            'target_id' => $resolved['target_id'],
            'referrer_user_id' => (int) $resolved['code']->user_id,
            'destination_route' => $resolved['destination_route'],
            'destination_params' => $resolved['destination_params'],
        ];

        if ($campaign !== null) {
            $payload['campaign_version_id'] = $campaign->id;
            // A revoked code or unavailable target is not a valid first touch.
            $this->currentCapture();
        }

        $stored = $this->store->remember($payload, overwrite: false);

        return [
            'ok' => true,
            'redirect' => $resolved['destination_url'],
            'captured' => $stored,
            'message' => $stored ? 'Attribution captured (first-touch).' : 'Existing capture retained (first-touch).',
        ];
    }

    /**
     * Bind a completed customer registration to a pending capture.
     * Status starts at `joined` — never rewards points.
     */
    public function bindCompletedRegistration(User $referee): ?ReferralAttribution
    {
        if (! $referee->registration_completed) {
            return null;
        }

        $capture = $this->store->get();
        $attribution = ReferralAttribution::query()->where('referee_user_id', $referee->id)->first();
        if ($attribution === null && $capture !== null) {
            $attribution = $this->bindVerifiedCapture($referee, $capture, pinCampaign: false);
        }

        if ($attribution !== null || $capture !== null) {
            $this->store->forget();
        }

        return $attribution;
    }

    /**
     * Mobile / API signup path: bind a referral code supplied at registration complete.
     * Same first-touch + self-referral rules as session capture; never grants rewards.
     */
    public function bindCodeAtRegistration(User $referee, string $code, bool $pinCampaign = false): ?ReferralAttribution
    {
        if (! $referee->registration_completed) {
            return null;
        }

        $existing = ReferralAttribution::query()->where('referee_user_id', $referee->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $resolved = $this->resolveReferral($code, 'general', null, null);
        if ($resolved === null) {
            return null;
        }

        if ((int) $resolved['code']->user_id === (int) $referee->id) {
            return null;
        }

        $ttlMinutes = max(1, (int) config('yuktione_rewards.referral_capture_ttl_minutes', 4320));
        $capture = [
            'code' => $resolved['code']->code,
            'referral_type' => 'general',
            'target_type' => null,
            'target_id' => null,
            'referrer_user_id' => (int) $resolved['code']->user_id,
            'destination_route' => $resolved['destination_route'],
            'destination_params' => $resolved['destination_params'],
            'captured_at' => now()->timestamp,
            'expires_at' => now()->addMinutes($ttlMinutes)->timestamp,
        ];

        if ($pinCampaign) {
            $campaign = ReferralCampaignVersion::query()->latest('version')->first();
            if ($campaign !== null) {
                $capture['campaign_version_id'] = $campaign->id;
            }
        }

        return $this->bindVerifiedCapture($referee, $capture, $pinCampaign);
    }

    /**
     * Public preview for a referral code (no private referee data).
     *
     * @return array{ok:bool,code:?string,inviter:?string,discount_label:?string,message:?string}
     */
    public function previewCode(string $code): array
    {
        $resolved = $this->resolveReferral($code, 'general', null, null);
        if ($resolved === null) {
            return [
                'ok' => false,
                'code' => null,
                'inviter' => null,
                'discount_label' => null,
                'message' => 'This referral code is invalid or unavailable.',
            ];
        }

        $resolved['code']->loadMissing('user:id,name');
        $campaign = ReferralCampaignVersion::query()->latest('version')->first();
        $discount = $campaign?->friend_discount_paise;
        $inviterName = DisplayName::present($resolved['code']->user?->name ?? null);
        $inviter = Str::before($inviterName, ' ') ?: 'A friend';

        return [
            'ok' => true,
            'code' => $resolved['code']->code,
            'inviter' => $inviter,
            'discount_label' => $discount === null
                ? null
                : ReferralSharing::formatPaise((int) $discount),
            'message' => null,
        ];
    }

    /** Return the effective first touch, not necessarily the link just opened. */
    public function currentCapture(): ?array
    {
        $capture = $this->store->get();
        if ($capture === null) {
            return null;
        }

        $code = $this->capturedCode($capture);
        if ($code === null || ! $this->targetsStillValid($capture)) {
            $this->store->forget();

            return null;
        }

        return ['code' => $code, 'capture' => $capture];
    }

    /** Bind trusted session proof inside the signup transaction; never mutate the session here. */
    public function bindVerifiedCapture(User $referee, array $capture, bool $pinCampaign): ?ReferralAttribution
    {
        if (! $referee->registration_completed || (int) $capture['referrer_user_id'] === (int) $referee->id
            || now()->timestamp >= (int) ($capture['expires_at'] ?? 0)) {
            return null;
        }

        try {
            return DB::transaction(function () use ($capture, $referee, $pinCampaign) {
                $existing = ReferralAttribution::query()
                    ->where('referee_user_id', $referee->id)
                    ->lockForUpdate()
                    ->first();
                if ($existing !== null) {
                    return $existing;
                }

                $code = $this->capturedCode($capture, lock: true);
                if ($code === null || ! $this->targetsStillValid($capture)) {
                    return null;
                }

                $attribution = new ReferralAttribution([
                    'referrer_user_id' => $code->user_id,
                    'referee_user_id' => $referee->id,
                    'referral_code' => $code->code,
                    'referral_type' => (string) $capture['referral_type'],
                    'target_type' => $capture['target_type'] ?? null,
                    'target_id' => isset($capture['target_id']) ? (int) $capture['target_id'] : null,
                    'status' => 'joined',
                    'idempotency_key' => 'signup:'.$referee->id,
                    'signed_up_at' => now(),
                ]);
                if ($pinCampaign && isset($capture['campaign_version_id'])) {
                    $campaign = ReferralCampaignVersion::query()->find($capture['campaign_version_id']);
                    if ($campaign === null) {
                        return null;
                    }
                    $attribution->campaignVersion()->associate($campaign);
                }
                $attribution->save();

                return $attribution;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return ReferralAttribution::query()->where('referee_user_id', $referee->id)->lockForUpdate()->firstOrFail();
        }
    }

    private function capturedCode(array $capture, bool $lock = false): ?ReferralCode
    {
        $query = ReferralCode::query()->with('user:id,name,registration_completed')
            ->where('code', $capture['code'])->where('is_active', true)
            ->where('user_id', $capture['referrer_user_id']);
        $code = $lock ? $query->lockForUpdate()->first() : $query->first();

        return $code?->user?->registration_completed ? $code : null;
    }

    /**
     * @return array{
     *   code:ReferralCode,
     *   referral_type:string,
     *   target_type:?string,
     *   target_id:?int,
     *   destination_url:string,
     *   destination_route:string,
     *   destination_params:array<string,mixed>
     * }|null
     */
    private function resolveReferral(
        string $code,
        string $referralType,
        ?string $toolKey,
        ?int $professionalId,
    ): ?array {
        $referralType = strtolower($referralType);
        if (! in_array($referralType, ReferralAttribution::TYPES, true)) {
            return null;
        }

        $row = ReferralCode::query()
            ->with('user:id,name,registration_completed')
            ->where('code', strtoupper(trim($code)))
            ->where('is_active', true)
            ->first();

        if ($row === null) {
            return null;
        }

        $referrer = $row->user;
        if ($referrer === null || ! $referrer->registration_completed) {
            return null;
        }

        if ($referralType === 'general') {
            return [
                'code' => $row,
                'referral_type' => 'general',
                'target_type' => null,
                'target_id' => null,
                'destination_url' => route('register'),
                'destination_route' => 'register',
                'destination_params' => [],
            ];
        }

        if ($referralType === 'tool') {
            $tool = $this->findLaunchableTool($toolKey);
            if ($tool === null) {
                return null;
            }

            return [
                'code' => $row,
                'referral_type' => 'tool',
                'target_type' => 'tool',
                'target_id' => (int) $tool->id,
                'destination_url' => $this->links->resolveToolDestination($tool),
                'destination_route' => (string) $tool->route_name,
                'destination_params' => [],
            ];
        }

        if ($referralType === 'expert') {
            if ($professionalId === null) {
                return null;
            }
            $expert = Professional::query()->whereKey($professionalId)->first();
            if ($expert === null) {
                return null;
            }
            try {
                $url = $this->links->resolveExpertDestination($expert);
            } catch (\InvalidArgumentException) {
                return null;
            }

            return [
                'code' => $row,
                'referral_type' => 'expert',
                'target_type' => 'professional',
                'target_id' => (int) $expert->id,
                'destination_url' => $url,
                'destination_route' => 'professionals.details.simple',
                'destination_params' => ['id' => $expert->id],
            ];
        }

        return null;
    }

    private function safeDestinationOnly(
        string $code,
        string $referralType,
        ?string $toolKey,
        ?int $professionalId,
    ): ?string {
        $resolved = $this->resolveReferral($code, $referralType, $toolKey, $professionalId);

        return $resolved['destination_url'] ?? null;
    }

    private function findLaunchableTool(?string $toolKey): ?Tool
    {
        if ($toolKey === null || trim($toolKey) === '') {
            return null;
        }

        $query = Tool::query();
        if (ctype_digit($toolKey)) {
            $query->whereKey((int) $toolKey);
        } else {
            $query->where('slug', $toolKey);
        }

        $tool = $query->first();
        if ($tool === null || ! $tool->canLaunch()) {
            return null;
        }

        return $tool;
    }

    /**
     * @param  array<string, mixed>  $capture
     */
    private function targetsStillValid(array $capture): bool
    {
        $type = (string) ($capture['referral_type'] ?? '');
        if ($type === 'general') {
            return true;
        }

        if ($type === 'tool') {
            $tool = Tool::query()->whereKey((int) ($capture['target_id'] ?? 0))->first();

            return $tool !== null && $tool->canLaunch();
        }

        if ($type === 'expert') {
            $expert = Professional::query()->whereKey((int) ($capture['target_id'] ?? 0))->first();
            if ($expert === null) {
                return false;
            }
            try {
                $this->links->assertPublicExpert($expert);

                return true;
            } catch (\InvalidArgumentException) {
                return false;
            }
        }

        return false;
    }

}
