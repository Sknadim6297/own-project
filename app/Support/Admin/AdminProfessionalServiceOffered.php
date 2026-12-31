<?php

namespace App\Support\Admin;

use App\Models\ExpertCategory;
use App\Models\Professional;
use App\Models\ProfessionalService;
use App\Models\Service;
use App\Services\CategoryCatalog;
use App\Services\Professional\ProfessionalOwnedServiceManager;
use App\Support\Experts\ExpertConsultationAccess;
use App\Support\Experts\ExpertConsultationCatalogue;
use Illuminate\Database\Eloquent\Builder;

/**
 * Admin list/detail copy for Service Offered — catalogue mapping, not free-text specialization.
 */
final class AdminProfessionalServiceOffered
{
    public const FILTER_MAPPING_REQUIRED = 'Mapping required';

    public function __construct(
        private readonly ProfessionalOwnedServiceManager $ownedServices,
        private readonly ExpertConsultationAccess $access,
        private readonly ExpertConsultationCatalogue $catalogue,
        private readonly CategoryCatalog $categoryCatalog,
    ) {}

    /**
     * @return list<string>
     */
    public function filterOptions(): array
    {
        $options = collect($this->categoryCatalog->catalogueHubOptionsForUi())
            ->pluck('name')
            ->filter()
            ->values()
            ->all();

        sort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    public function applyServiceFilter(Builder $query, string $filterValue): void
    {
        $filterValue = trim($filterValue);
        if ($filterValue === '') {
            return;
        }

        if (strcasecmp($filterValue, self::FILTER_MAPPING_REQUIRED) === 0) {
            $this->applyMappingRequiredFilter($query);

            return;
        }

        $category = null;
        foreach ($this->categoryCatalog->registrationHubs() as $hub) {
            $label = $this->categoryCatalog->categoryLabelForHub($hub);
            if (strcasecmp($filterValue, $label) === 0 || strcasecmp($filterValue, $hub->name) === 0) {
                $category = $hub;
                break;
            }
        }
        if (! $category) {
            $query->whereRaw('0 = 1');

            return;
        }

        $offeringIds = $this->categoryCatalog->bookableServiceIdsForHub((string) $category->slug);

        $query->whereHas('profile', function (Builder $profile) use ($category, $offeringIds) {
            $profile->where('expert_category_id', $category->id);
            if ($offeringIds !== []) {
                $profile->orWhereIn('consultation_service_id', $offeringIds);
            }
        });
    }

    /**
     * @return array{
     *     primary: string,
     *     lines: list<string>,
     *     filter_value: string,
     *     mapping_required: bool,
     *     category_label: ?string,
     *     registration_title: ?string,
     *     published_offering: ?string,
     *     subcategories: list<string>
     * }
     */
    public function summarize(Professional $professional): array
    {
        $professional->loadMissing([
            'profile',
            'professionalServices.service',
            'professionalServices.subServices',
        ]);

        $profile = $professional->profile;
        $registrationTitle = $this->registrationTitle($profile?->specialization);
        $hub = $this->ownedServices->mappedHubCategory($professional);

        if (! $hub) {
            $lines = array_values(array_filter([
                $registrationTitle !== null ? 'Registered title: '.$registrationTitle : null,
            ]));

            return [
                'primary' => self::FILTER_MAPPING_REQUIRED,
                'lines' => $lines,
                'filter_value' => self::FILTER_MAPPING_REQUIRED,
                'mapping_required' => true,
                'category_label' => null,
                'registration_title' => $registrationTitle,
                'published_offering' => null,
                'subcategories' => [],
            ];
        }

        $link = $this->access->canonicalProfessionalService($professional);
        $subcategories = $link?->subServices->pluck('name')->map(fn ($n) => trim((string) $n))->filter()->values()->all() ?? [];
        $hubLabel = $this->categoryCatalog->categoryLabelForHub($hub);

        $lines = [];
        if ($subcategories !== []) {
            $lines[] = 'Subs: '.implode(', ', array_slice($subcategories, 0, 4));
            if (count($subcategories) > 4) {
                $lines[] = '+'.(count($subcategories) - 4).' more';
            }
        } else {
            $lines[] = 'Subcategories not selected';
        }

        if ($registrationTitle !== null && strcasecmp($registrationTitle, $hubLabel) !== 0) {
            $lines[] = 'Display title: '.$registrationTitle;
        }

        return [
            'primary' => $hubLabel,
            'lines' => $lines,
            'filter_value' => $hubLabel,
            'mapping_required' => false,
            'category_label' => $hubLabel,
            'registration_title' => $registrationTitle,
            'published_offering' => null,
            'subcategories' => $subcategories,
        ];
    }

    private function applyMappingRequiredFilter(Builder $query): void
    {
        $requiredIds = [];
        Professional::query()
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($chunk) use (&$requiredIds) {
                $loaded = Professional::query()
                    ->whereIn('id', $chunk->pluck('id'))
                    ->with(['profile', 'professionalServices'])
                    ->get();
                foreach ($loaded as $professional) {
                    if ($this->ownedServices->mappedHubCategory($professional) === null) {
                        $requiredIds[] = $professional->id;
                    }
                }
            });

        $query->whereIn('professionals.id', $requiredIds !== [] ? $requiredIds : [0]);
    }

    private function publishedConsultationOffering(?ProfessionalService $link): ?Service
    {
        if (! $link) {
            return null;
        }

        $service = $link->service;
        if (! $service || ! $service->is_bookable) {
            return null;
        }

        if ($this->catalogue->classifyService($service)['role'] !== 'consultation_offering') {
            return null;
        }

        return $service;
    }

    private function registrationTitle(mixed $specialization): ?string
    {
        $text = trim((string) ($specialization ?? ''));

        return $text !== '' ? $text : null;
    }

    private function registrationTitleMatchesHub(string $title, ExpertCategory $hub, ?Service $offering): bool
    {
        if (strcasecmp($title, $hub->name) === 0) {
            return true;
        }

        if ($offering && strcasecmp($title, (string) $offering->name) === 0) {
            return true;
        }

        return false;
    }
}