<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Professional;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Batch deactivation for legacy non–9×45 offerings (same effect as admin toggle: professionals.active = 0).
 *
 * Does not delete data, change schema, or reassign catalogue mappings.
 */
class DeactivateLegacyOfferingProfessionalsCommand extends Command
{
    /** @var list<int> Production batch for Interior / Image / Influencer legacy pros. */
    public const DEFAULT_PROFESSIONAL_IDS = [
        14, 24, 61, 64, 70, 76, 80, 84, 85, 88, 89, 90, 107, 109, 110, 111,
    ];

    protected $signature = 'yuktione:deactivate-legacy-professionals
        {--ids= : Comma-separated professional IDs (default: production legacy batch)}
        {--apply : Set professionals.active = 0 for validated rows (same as admin deactivate; default is preview only)}
        {--allow-mismatch : Deactivate even if specialization does not match legacy trio}
        {--no-mail : Document that batch apply does not send ProfessionalDeactivated mail}';

    protected $description = 'Preview or apply admin-style deactivation for legacy Interior / Image / Influencer professionals.';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $dryRun = ! $apply;

        $ids = $this->resolveIds();
        if ($ids === []) {
            $this->error('No professional IDs to process.');

            return self::FAILURE;
        }

        $allowMismatch = (bool) $this->option('allow-mismatch');
        $today = Carbon::today()->toDateString();

        $rows = [];
        $futureBookingIds = [];
        $blockers = 0;

        foreach ($ids as $id) {
            $professional = Professional::query()->with(['profile', 'professionalServices'])->find($id);
            if (! $professional) {
                $rows[] = [$id, '—', '—', '—', '—', 'MISSING', '—', '—'];
                $blockers++;

                continue;
            }

            $spec = trim((string) ($professional->profile?->specialization ?? ''));
            $legacy = $this->legacyOfferingLabel($spec, $professional);
            $match = $legacy !== null;
            $future = $this->futureActiveBookings((int) $professional->id, $today);
            $futureSummary = $future === []
                ? '0'
                : (string) count($future).' ('.collect($future)->pluck('id')->join(', ').')';

            if ($future !== []) {
                foreach ($future as $booking) {
                    $futureBookingIds[] = (int) $booking->id;
                }
            }

            $action = 'skip';
            if (! $match && ! $allowMismatch) {
                $action = 'BLOCK mismatch';
                $blockers++;
            } elseif ($dryRun) {
                $action = (bool) $professional->active ? 'would deactivate' : 'already inactive';
            } else {
                if ((bool) $professional->active) {
                    $professional->active = false;
                    $professional->save();
                    $action = 'deactivated';
                } else {
                    $action = 'already inactive';
                }
            }

            $rows[] = [
                $id,
                mb_strimwidth($professional->name, 0, 24, '…'),
                $professional->status,
                (bool) $professional->active ? 'yes' : 'no',
                $spec !== '' ? mb_strimwidth($spec, 0, 28, '…') : '—',
                $legacy ?? '—',
                $futureSummary,
                $action,
            ];
        }

        $this->info($dryRun
            ? 'DRY RUN — no database changes.'
            : 'APPLY — professionals.active set to 0 (admin-equivalent).');

        if ((bool) $this->option('no-mail')) {
            $this->comment('Email: skipped (--no-mail). Use admin toggle per pro if notification is required.');
        } else {
            $this->comment('Email: not sent by this command (admin toggle sends ProfessionalDeactivated).');
        }

        $this->table(
            ['ID', 'Name', 'Status', 'Active', 'Specialization', 'Legacy match', 'Future bookings', 'Action'],
            $rows
        );

        $uniqueFuture = array_values(array_unique($futureBookingIds));
        if ($uniqueFuture !== []) {
            $this->newLine();
            $this->warn('Future / active bookings flagged (review before --apply): '.implode(', ', $uniqueFuture));
        }

        if ($blockers > 0 && ! $allowMismatch) {
            $this->error("{$blockers} row(s) blocked due to ID missing or specialization mismatch. Fix IDs or use --allow-mismatch after manual review.");

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->newLine();
            $this->line('Production apply (after review):');
            $this->line('  php artisan yuktione:deactivate-legacy-professionals --apply --no-mail');
            $this->line('Or with explicit IDs:');
            $this->line('  php artisan yuktione:deactivate-legacy-professionals --apply --no-mail --ids='.implode(',', self::DEFAULT_PROFESSIONAL_IDS));
        }

        return self::SUCCESS;
    }

    /**
     * @return list<int>
     */
    private function resolveIds(): array
    {
        $raw = trim((string) $this->option('ids'));
        if ($raw === '') {
            return self::DEFAULT_PROFESSIONAL_IDS;
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($part) => (int) trim($part),
            explode(',', $raw)
        ), fn ($id) => $id > 0)));
    }

    private function legacyOfferingLabel(string $specialization, Professional $professional): ?string
    {
        $haystack = Str::lower($specialization);
        foreach ($professional->professionalServices as $ps) {
            $haystack .= ' '.Str::lower(trim((string) $ps->service_name));
        }

        foreach ($this->legacyNeedles() as $label => $needles) {
            foreach ($needles as $needle) {
                if ($needle !== '' && Str::contains($haystack, Str::lower($needle))) {
                    return $label;
                }
            }
        }

        foreach (ExpertConsultationCatalogue::CONSULTATION_OFFERINGS as $offering) {
            if (! in_array($offering['category'] ?? '', ['creativity', 'lifestyle'], true)) {
                continue;
            }
            foreach ($offering['names'] ?? [] as $name) {
                if (Str::contains($haystack, Str::lower($name))) {
                    return match ($offering['key'] ?? '') {
                        'image-consultant' => 'Image Consultant',
                        'influencers' => 'Influencers',
                        'interior-designers' => 'Interior Designers',
                        default => $name,
                    };
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, list<string>>
     */
    private function legacyNeedles(): array
    {
        return [
            'Interior Designers' => ['interior design', 'interior designer'],
            'Image Consultant' => ['image consultant'],
            'Influencers' => ['influencer', 'influencers'],
        ];
    }

    /**
     * Bookings still scheduled in the future or pending without completion/cancel.
     *
     * @return list<Booking>
     */
    private function futureActiveBookings(int $professionalId, string $today): array
    {
        $terminal = ['cancelled', 'completed', 'rejected', 'failed'];

        return Booking::query()
            ->where('professional_id', $professionalId)
            ->where(function ($outer) use ($today, $terminal) {
                $outer->whereHas('timedates', function ($timedate) use ($today) {
                    $timedate->where('status', 'pending')
                        ->where('date', '>=', $today);
                })->orWhere(function ($legacy) use ($today, $terminal) {
                    $legacy->whereDoesntHave('timedates')
                        ->where('booking_date', '>=', $today)
                        ->where(function ($status) use ($terminal) {
                            $status->whereNull('status')
                                ->orWhereNotIn('status', $terminal);
                        });
                });
            })
            ->orderBy('id')
            ->get()
            ->all();
    }
}