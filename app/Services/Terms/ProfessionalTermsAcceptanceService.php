<?php

namespace App\Services\Terms;

use App\Models\Professional;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProfessionalTermsAcceptanceService
{
    public function currentVersion(): string
    {
        return (string) config('terms.professional_current_version', '1.0');
    }

    public function isTrackingAvailable(): bool
    {
        return Schema::hasTable('professionals')
            && Schema::hasColumn('professionals', 'professional_terms_accepted_at')
            && Schema::hasColumn('professionals', 'professional_terms_version');
    }

    public function hasAcceptedCurrent(Professional $professional): bool
    {
        if (! $this->isTrackingAvailable()) {
            return true;
        }

        if ($professional->professional_terms_accepted_at === null) {
            return false;
        }

        if (! config('terms.professional_require_reacceptance_on_version_change', true)) {
            return true;
        }

        return (string) $professional->professional_terms_version === $this->currentVersion();
    }

    /**
     * @return array{accepted: bool, current_version: string, accepted_version: ?string, accepted_at: ?string}
     */
    public function statusPayload(Professional $professional): array
    {
        $current = $this->currentVersion();
        $accepted = $this->hasAcceptedCurrent($professional);

        return [
            'accepted' => $accepted,
            'terms_required' => ! $accepted,
            'current_version' => $current,
            'accepted_version' => $professional->professional_terms_version,
            'accepted_at' => $professional->professional_terms_accepted_at?->toIso8601String(),
        ];
    }

    public function accept(Professional $professional): Professional
    {
        if (! $this->isTrackingAvailable()) {
            return $professional;
        }

        $version = $this->currentVersion();

        DB::transaction(function () use ($professional, $version) {
            $locked = Professional::query()->whereKey($professional->getKey())->lockForUpdate()->firstOrFail();

            $payload = [
                'professional_terms_version' => $version,
            ];

            $versionChanged = (string) $locked->professional_terms_version !== $version;

            if ($locked->professional_terms_accepted_at === null || $versionChanged) {
                $payload['professional_terms_accepted_at'] = now();
            }

            $locked->forceFill($payload)->save();
            $professional->refresh();
        });

        return $professional;
    }
}