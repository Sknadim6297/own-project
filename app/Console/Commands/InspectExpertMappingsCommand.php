<?php

namespace App\Console\Commands;

use App\Models\ExpertCategory;
use App\Models\ExpertMappingReview;
use App\Models\Professional;
use App\Models\Service;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only production/local inspection of Experts service semantics.
 */
class InspectExpertMappingsCommand extends Command
{
    protected $signature = 'experts:inspect-mappings';

    protected $description = 'Read-only dump of expert categories, service semantics, and professional links';

    public function handle(ExpertConsultationCatalogue $catalogue): int
    {
        $this->info('READ ONLY — no writes.');

        $this->newLine();
        $this->info('expert_categories');
        if (Schema::hasTable('expert_categories')) {
            $this->table(
                ['id', 'slug', 'name', 'active', 'customer'],
                ExpertCategory::query()->ordered()->get()->map(fn ($c) => [
                    $c->id, $c->slug, $c->name, (int) $c->is_active, (int) $c->show_on_customer,
                ])->all()
            );
        } else {
            $this->warn('expert_categories table missing');
        }

        $this->newLine();
        $this->info('services (id / name / slug / status / bookable / expert_category_id / semantic role)');
        $services = Service::query()->orderBy('id')->get();
        $this->table(
            ['id', 'name', 'slug', 'status', 'bookable', 'cat_id', 'role', 'semantic_key', 'expected_hub'],
            $services->map(function (Service $s) use ($catalogue) {
                $class = $catalogue->classifyService($s);

                return [
                    $s->id,
                    $s->name,
                    $s->slug,
                    $s->status,
                    (int) $s->is_bookable,
                    $s->expert_category_id,
                    $class['role'],
                    $class['key'],
                    $class['category'],
                ];
            })->all()
        );

        $this->newLine();
        $this->info('professional links (accepted+active) — specialization vs stored service_name vs live services.name');
        $professionals = Professional::query()
            ->with(['profile', 'professionalServices.service'])
            ->where('status', 'accepted')
            ->where('active', true)
            ->orderBy('id')
            ->get();

        $this->table(
            ['pro_id', 'specialization', 'ps.service_id', 'ps.service_name', 'services.name', 'role', 'bookable', 'mismatch'],
            $professionals->map(function (Professional $p) use ($catalogue) {
                $ps = $p->professionalServices->first();
                $service = $ps?->service;
                $class = $service ? $catalogue->classifyService($service) : ['role' => '—'];
                $mismatch = $catalogue->familiesConflict(
                    (string) ($p->profile?->specialization ?? ''),
                    $service,
                    $ps?->service_name
                );

                return [
                    $p->id,
                    mb_strimwidth((string) ($p->profile?->specialization ?? '—'), 0, 32, '…'),
                    $ps?->service_id ?? '—',
                    mb_strimwidth((string) ($ps?->service_name ?? '—'), 0, 24, '…'),
                    $service?->name ?? '—',
                    $class['role'],
                    $service ? (int) $service->is_bookable : '—',
                    $mismatch ? mb_strimwidth($mismatch, 0, 48, '…') : '',
                ];
            })->all()
        );

        if (Schema::hasTable('expert_mapping_reviews')) {
            $this->newLine();
            $this->info('expert_mapping_reviews');
            $reviews = ExpertMappingReview::query()->orderBy('professional_id')->get();
            if ($reviews->isEmpty()) {
                $this->line('No review rows.');
            } else {
                $this->table(
                    ['id', 'professional_id', 'status', 'existing_service_id', 'proposed_service_id', 'conflict'],
                    $reviews->map(fn ($r) => [
                        $r->id,
                        $r->professional_id,
                        $r->status,
                        $r->existing_service_id,
                        $r->proposed_service_id,
                        mb_strimwidth((string) $r->conflict_reason, 0, 40, '…'),
                    ])->all()
                );
            }
        }

        $this->newLine();
        $this->info('repeated professional_services rows');
        $dups = DB::table('professional_services')
            ->select('professional_id', DB::raw('COUNT(*) as c'))
            ->groupBy('professional_id')
            ->having('c', '>', 1)
            ->orderBy('professional_id')
            ->get();
        if ($dups->isEmpty()) {
            $this->line('None.');
        } else {
            foreach ($dups as $dup) {
                $rows = DB::table('professional_services')->where('professional_id', $dup->professional_id)->orderBy('id')->get();
                foreach ($rows as $row) {
                    $this->line("Pro {$dup->professional_id} PS#{$row->id} service_id={$row->service_id} service_name={$row->service_name}");
                }
            }
        }

        if (Schema::hasTable('sub_services')) {
            $this->newLine();
            $this->info('sub_services by parent service');
            $subs = DB::table('sub_services as ss')
                ->leftJoin('services as s', 's.id', '=', 'ss.service_id')
                ->orderBy('ss.service_id')
                ->orderBy('ss.id')
                ->get(['ss.id', 'ss.service_id', 's.name as service_name', 'ss.name']);
            $this->table(
                ['Sub ID', 'Service ID', 'Service', 'Sub-service'],
                $subs->map(fn ($r) => [$r->id, $r->service_id, $r->service_name, $r->name])->all()
            );
        }

        if (Schema::hasTable('rates')) {
            $this->newLine();
            $this->info('rates (id / professional / professional_service_id / service_id / sub_service_id)');
            $rates = DB::table('rates')->orderBy('id')->get();
            $nullPs = $rates->filter(fn ($r) => empty($r->professional_service_id))->count();
            $this->line('rates='.$rates->count().' null_professional_service_id='.$nullPs);
            $this->table(
                ['Rate', 'Pro', 'PS', 'service_id', 'sub', 'session', 'final'],
                $rates->take(200)->map(fn ($r) => [
                    $r->id,
                    $r->professional_id,
                    $r->professional_service_id ?? 'NULL',
                    $r->service_id ?? 'NULL',
                    $r->sub_service_id ?? 'NULL',
                    $r->session_type ?? '—',
                    $r->final_rate ?? '—',
                ])->all()
            );
        }

        if (Schema::hasTable('availabilities')) {
            $this->newLine();
            $nullPs = Schema::hasColumn('availabilities', 'professional_service_id')
                ? DB::table('availabilities')->whereNull('professional_service_id')->count()
                : 0;
            $this->info('availabilities total='.DB::table('availabilities')->count().' null_professional_service_id='.$nullPs.' (read-only; not rewritten)');
        }

        if (Schema::hasTable('sub_services')) {
            $this->newLine();
            $this->info('sub-service references (professionals / rates / availability / bookings)');
            foreach (DB::table('sub_services')->orderBy('id')->get() as $sub) {
                $prof = Schema::hasTable('prof_service_sub_services')
                    ? DB::table('prof_service_sub_services')->where('sub_service_id', $sub->id)->count()
                    : 0;
                $rateCount = Schema::hasTable('rates') && Schema::hasColumn('rates', 'sub_service_id')
                    ? DB::table('rates')->where('sub_service_id', $sub->id)->count()
                    : 0;
                $avail = Schema::hasTable('availabilities') && Schema::hasColumn('availabilities', 'sub_service_id')
                    ? DB::table('availabilities')->where('sub_service_id', $sub->id)->count()
                    : 0;
                $book = Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'sub_service_id')
                    ? DB::table('bookings')->where('sub_service_id', $sub->id)->count()
                    : 0;
                $this->line("Sub {$sub->id} {$sub->name} parent={$sub->service_id} refs pro={$prof} rates={$rateCount} avail={$avail} bookings={$book}");
            }
        }

        $this->newLine();
        $this->comment('Counts: services='.$services->count()
            .' bookable='.$services->where('is_bookable', true)->count()
            .' accepted_active_professionals='.$professionals->count()
            .' professional_services='.(Schema::hasTable('professional_services') ? DB::table('professional_services')->count() : 0));

        return self::SUCCESS;
    }
}
