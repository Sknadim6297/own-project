<?php

namespace App\Services\Booking;

use App\Models\AdditionalService;
use App\Support\Booking\AdditionalServiceLifecycle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdditionalServiceRemovalService
{
    public function remove(AdditionalService $service, string $actorType, ?string $reason = null): AdditionalService
    {
        if (! AdditionalServiceLifecycle::canRemove($service)) {
            throw ValidationException::withMessages([
                'service' => 'This additional service cannot be removed after approval, payment, or booking confirmation.',
            ]);
        }

        return DB::transaction(function () use ($service, $actorType, $reason) {
            $locked = AdditionalService::query()->whereKey($service->id)->lockForUpdate()->firstOrFail();

            if (! AdditionalServiceLifecycle::canRemove($locked)) {
                throw ValidationException::withMessages([
                    'service' => 'This additional service cannot be removed after approval, payment, or booking confirmation.',
                ]);
            }

            $locked->removed_at = now();
            $locked->removed_by = in_array($actorType, ['professional', 'admin'], true) ? $actorType : 'professional';
            if ($reason !== null && trim($reason) !== '') {
                $locked->removal_reason = trim($reason);
            }
            $locked->save();

            return $locked->fresh(['user', 'professional', 'booking']);
        });
    }
}