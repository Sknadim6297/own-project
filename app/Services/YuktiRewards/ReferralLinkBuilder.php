<?php

namespace App\Services\YuktiRewards;

use App\Models\Professional;
use App\Models\ReferralCode;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ReferralLinkBuilder
{
    public function __construct(
        private readonly ReferralCodeGenerator $codes,
    ) {
    }

    public function codeFor(User $user): ReferralCode
    {
        return $this->codes->forUser($user);
    }

    public function generalUrl(User $user): string
    {
        return $this->generalUrlForCode($this->codeFor($user));
    }

    public function generalUrlForCode(ReferralCode $code): string
    {
        $parameters = ['code' => $code->code];

        if (app()->isLocal()) {
            return route('referral.landing', $parameters);
        }

        $root = rtrim(config('app.url'), '/');
        if (app()->isProduction() && str_starts_with($root, 'http://')) {
            $root = 'https://'.substr($root, 7);
        }

        return $root.route('referral.landing', $parameters, absolute: false);
    }

    public function toolUrl(User $user, Tool $tool): string
    {
        $this->assertLaunchableTool($tool);
        $code = $this->codeFor($user);

        return route('referral.landing.tool', [
            'code' => $code->code,
            'tool' => $tool->slug,
        ]);
    }

    public function expertUrl(User $user, Professional $professional): string
    {
        $this->assertPublicExpert($professional);
        $code = $this->codeFor($user);

        return route('referral.landing.expert', [
            'code' => $code->code,
            'professional' => $professional->id,
        ]);
    }

    public function assertLaunchableTool(Tool $tool): void
    {
        if (! $tool->canLaunch()) {
            throw new InvalidArgumentException('Tool is not available for referral.');
        }
    }

    public function assertPublicExpert(Professional $professional): void
    {
        if (! app(\App\Support\Experts\ExpertEligibility::class)->isPubliclyVisible($professional)) {
            throw new InvalidArgumentException('Expert is not available for referral.');
        }
    }

    public function resolveToolDestination(Tool $tool): string
    {
        $this->assertLaunchableTool($tool);

        return route($tool->route_name);
    }

    public function resolveExpertDestination(Professional $professional): string
    {
        $this->assertPublicExpert($professional);

        if (Route::has('professionals.details.simple')) {
            return route('professionals.details.simple', [
                'id' => $professional->id,
                'professional_name' => Str::slug((string) $professional->name) ?: null,
            ]);
        }

        return route('professionals.details', [
            'id' => $professional->id,
            'professional_name' => Str::slug((string) $professional->name) ?: null,
        ]);
    }
}
