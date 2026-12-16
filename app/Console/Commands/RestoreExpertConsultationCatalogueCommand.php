<?php

namespace App\Console\Commands;

use App\Support\Experts\ExpertConsultationRepair;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Phased restoration of consultation services beside preserved Explore Tools hubs.
 *
 * Default dry-run. Apply requires --phase=A|B|C|D|E --apply --confirm=<phase token>.
 * Never deletes services, professional_services, bookings, rates, availability or sub-services.
 */
class RestoreExpertConsultationCatalogueCommand extends Command
{
    protected $signature = 'experts:restore-consultation-catalogue
        {--phase= : Repair phase A, B, C, D or E. Omit to dry-run every phase}
        {--apply : Apply one confirmed phase}
        {--confirm= : Phase confirmation token}';

    protected $description = 'Dry-run/apply phased restoration of Experts consultation catalogue without altering Explore hub IDs';

    public function handle(ExpertConsultationRepair $repair): int
    {
        if (! Schema::hasTable('expert_categories') || ! Schema::hasColumn('services', 'is_bookable')) {
            $this->error('Experts schema is not present.');

            return self::FAILURE;
        }

        $phase = strtoupper(trim((string) $this->option('phase')));
        $apply = (bool) $this->option('apply');

        if ($phase !== '' && ! in_array($phase, ExpertConsultationRepair::PHASES, true)) {
            $this->error('Unknown phase. Use --phase=A, B, C, D or E.');

            return self::FAILURE;
        }

        if ($apply && $phase === '') {
            $this->error('Apply requires a single --phase. Combined irreversible apply is not allowed.');

            return self::FAILURE;
        }

        if ($apply) {
            $expected = ExpertConsultationRepair::CONFIRMATIONS[$phase];
            if ((string) $this->option('confirm') !== $expected) {
                $this->error('Refusing to apply. Re-run with --phase='.$phase.' --apply --confirm='.$expected);

                return self::FAILURE;
            }
            $failures = $repair->preconditionFailures($phase);
            if ($failures !== []) {
                foreach ($failures as $failure) {
                    $this->error($failure);
                }

                return self::FAILURE;
            }
        }

        $this->info($apply ? 'APPLY mode — phase '.$phase : 'DRY RUN — no writes');
        $this->newLine();

        $phases = $phase !== '' ? [$phase] : ExpertConsultationRepair::PHASES;
        foreach ($phases as $current) {
            $failures = $repair->preconditionFailures($current);
            $this->renderPhase($repair->plan($current), $failures);
        }

        if (! $apply) {
            $this->newLine();
            $this->comment('Dry run only. Apply one phase at a time, for example:');
            $this->line('php artisan experts:restore-consultation-catalogue --phase=A --apply --confirm='.ExpertConsultationRepair::CONFIRMATIONS['A']);

            return self::SUCCESS;
        }

        $repair->apply($phase);
        $this->info('Phase '.$phase.' applied. Explore hub IDs, bookings, rates IDs, availability rows, sub-service IDs and duplicate professional_services rows were preserved.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  list<string>  $failures
     */
    private function renderPhase(array $plan, array $failures): void
    {
        $this->info('Phase '.$plan['phase'].' — '.$plan['title']);
        if ($failures !== []) {
            foreach ($failures as $failure) {
                $this->warn('Precondition: '.$failure);
            }
        }
        $this->comment((string) ($plan['writes'] ?? ''));

        match ($plan['phase']) {
            'A' => $this->table(
                ['Action', 'Key', 'Name', 'Slug', 'Existing ID', 'Category', 'Reason'],
                collect($plan['plans'])->map(fn ($p) => [
                    $p['action'], $p['key'], $p['name'], $p['slug'], $p['service_id'] ?? 'new', $p['category'], $p['reason'],
                ])->all()
            ),
            'B' => $this->renderPhaseB($plan),
            'C' => $this->table(
                ['Sub ID', 'Name', 'Parent', 'Role', 'Offering', 'Action', 'Refs P/R/A/B/Pay/Box', 'Reason'],
                collect($plan['plans'])->map(fn ($p) => [
                    $p['sub_service_id'],
                    mb_strimwidth((string) $p['name'], 0, 24, '…'),
                    ($p['current_service_id'] ?? '—').' '.($p['current_parent'] ?? ''),
                    $p['parent_role'],
                    $p['offering_key'] ?? '—',
                    $p['action'],
                    implode('/', [
                        $p['references']['professional_links'] ?? 0,
                        $p['references']['rates'] ?? 0,
                        $p['references']['availabilities'] ?? 0,
                        $p['references']['bookings'] ?? 0,
                        $p['references']['payments'] ?? 0,
                        $p['references']['category_boxes'] ?? 0,
                    ]),
                    mb_strimwidth((string) $p['reason'], 0, 42, '…'),
                ])->all()
            ),
            'D' => $this->table(
                ['ID', 'Name', 'Slug', 'Bookable', 'Category', 'Action', 'Reason'],
                collect($plan['plans'])->map(fn ($p) => [
                    $p['id'], $p['name'], $p['slug'], $p['bookable_now'], $p['category_now'] ?? 'null', $p['action'], $p['reason'],
                ])->all()
            ),
            'E' => $this->renderPhaseE($plan),
            default => null,
        };

        $this->newLine();
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function renderPhaseB(array $plan): void
    {
        $this->table(
            ['PS', 'Pro', 'service_name', 'Now', 'Target', 'Action', 'Reason'],
            collect($plan['relink'])->map(fn ($p) => [
                $p['ps_id'],
                $p['professional_id'],
                mb_strimwidth((string) $p['service_name'], 0, 24, '…'),
                $p['current_service_id'].' '.($p['current_live_name'] ?? ''),
                $p['target_key'] ?? '—',
                $p['action'],
                mb_strimwidth((string) $p['reason'], 0, 40, '…'),
            ])->all()
        );

        $this->info('Rate association plan (IDs/prices preserved; NULL professional_service_id stays NULL)');
        $this->table(
            ['Rate', 'Pro', 'PS', 'Now svc', 'Target', 'Action', 'Reason'],
            collect($plan['rates'])->map(fn ($p) => [
                $p['rate_id'],
                $p['professional_id'],
                $p['professional_service_id'] ?? 'NULL',
                $p['current_service_id'] ?? 'NULL',
                $p['target_key'] ?? '—',
                $p['action'],
                mb_strimwidth((string) $p['reason'], 0, 48, '…'),
            ])->all()
        );

        $avail = $plan['availability'];
        $this->line(sprintf(
            'Availability preserved: total=%d null_professional_service_id=%d null_sub_service_id=%d. %s',
            $avail['total'] ?? 0,
            $avail['null_professional_service_id'] ?? 0,
            $avail['null_sub_service_id'] ?? 0,
            $avail['note'] ?? ''
        ));

        if (($plan['duplicates'] ?? []) !== []) {
            $this->info('Duplicate professional_services rows (never deleted or merged)');
            $this->table(
                ['Pro', 'PS', 'service_id', 'service_name', 'linked rates', 'NULL rates'],
                collect($plan['duplicates'])->map(fn ($p) => [
                    $p['professional_id'], $p['ps_id'], $p['service_id'], $p['service_name'], $p['linked_rates'], $p['null_rates'],
                ])->all()
            );
        }
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function renderPhaseE(array $plan): void
    {
        if (($plan['remaining'] ?? []) === []) {
            $this->line('No remaining professional mapping reviews.');
        } else {
            $this->table(
                ['Pro', 'Specialization', 'Linked', 'Proposed', 'Reason'],
                collect($plan['remaining'])->map(fn ($p) => [
                    $p['professional_id'],
                    mb_strimwidth((string) ($p['specialization'] ?? '—'), 0, 28, '…'),
                    $p['linked'] ?? '—',
                    $p['proposed_service_id'] ?? '—',
                    mb_strimwidth((string) $p['reason'], 0, 48, '…'),
                ])->all()
            );
        }

        $this->line('Ambiguous rates queued for review: '.count($plan['ambiguous_rates'] ?? []));
        $this->line('Ambiguous professional_services rows: '.count($plan['ambiguous_links'] ?? []));
    }
}
