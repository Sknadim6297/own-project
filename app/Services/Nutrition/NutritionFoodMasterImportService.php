<?php

namespace App\Services\Nutrition;

use App\Models\NutritionFood;
use App\Models\NutritionFoodServing;
use App\Models\NutritionFoodSideOption;
use App\Models\NutritionImportBatch;
use App\Models\NutritionMealIdea;
use App\Models\NutritionPlateComponent;
use App\Support\Nutrition\NutritionCatalog;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Production importer for YuktiOne Food Master List for Developer.xlsx
 * plus HTML-only side-dish / deep-fried metadata.
 */
class NutritionFoodMasterImportService
{
    private const SOURCE_KEY = 'food_master_2026';

    private const BATCH_SIZE = 200;

    public function __construct(
        private NutritionFoodNormalizer $normalizer,
        private NutritionClientHtmlMetadata $htmlMetadata,
    ) {
    }

    public function workbookPath(): string
    {
        return NutritionCatalog::masterWorkbookPath();
    }

    /**
     * @return array<string, mixed>
     */
    public function run(bool $dryRun = false, string $actor = 'system'): array
    {
        $path = $this->workbookPath();
        if (! is_file($path)) {
            throw new InvalidArgumentException('Food Master workbook not found: '.$path);
        }

        @ini_set('memory_limit', '1024M');
        @set_time_limit(0);

        $checksum = hash_file('sha256', $path);
        if ($checksum === false) {
            throw new InvalidArgumentException('Unable to checksum Food Master workbook.');
        }

        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        $sourceCounts = $this->countSourceRows($spreadsheet);
        $htmlMeta = $this->htmlMetadata->extract();
        $flagged = $this->readFlaggedMap($spreadsheet);
        $deepFried = array_fill_keys($htmlMeta['deep_fried_ids'], true);

        $batch = new NutritionImportBatch([
            'source_key' => self::SOURCE_KEY,
            'source_filename' => NutritionCatalog::MASTER_WORKBOOK['filename'],
            'checksum_sha256' => $checksum,
            'worksheet_name' => 'Foods per 100 g;Measures;Plates;Meal ideas;Flagged items',
            'actor' => $actor,
            'total_rows' => (int) ($sourceCounts['foods'] + $sourceCounts['measures'] + $sourceCounts['plates'] + $sourceCounts['meal_ideas']),
            'status' => 'running',
            'is_dry_run' => $dryRun,
            'started_at' => now(),
            'summary' => [
                'source_counts' => $sourceCounts,
                'html_side_parents' => count($htmlMeta['side_map']),
                'html_deep_fried' => count($htmlMeta['deep_fried_ids']),
                'html_synonym_keys' => count($htmlMeta['search_synonyms']),
            ],
        ]);
        if (! $dryRun) {
            $batch->save();
        }

        $report = [
            'dry_run' => $dryRun,
            'checksum' => $checksum,
            'batch_id' => $dryRun ? null : $batch->id,
            'source_counts' => $sourceCounts,
            'foods' => ['imported' => 0, 'updated' => 0, 'skipped_verified' => 0, 'rejected' => 0],
            'servings' => ['imported' => 0, 'orphaned' => 0, 'rejected' => 0],
            'plates' => ['imported' => 0, 'updated' => 0, 'skipped_verified' => 0],
            'plate_components' => ['imported' => 0, 'unresolved_food_links' => 0],
            'meal_ideas' => ['imported' => 0, 'updated' => 0, 'unresolved_food' => 0, 'rejected' => 0],
            'sides' => ['imported' => 0, 'unresolved' => 0],
            'flagged' => ['applied' => 0, 'missing_food' => 0],
            'deep_fried' => ['applied' => 0, 'missing_food' => 0, 'source_count' => count($htmlMeta['deep_fried_ids'])],
            'search_metadata' => [
                'synonym_dictionary_keys' => count($htmlMeta['search_synonyms']),
                'per_food_synonyms_applied' => 0,
                'note' => 'SYN map is global search metadata, not per-food Excel fields; not written onto food rows.',
            ],
            'publication' => [
                'published' => 0,
                'unpublished_drafts' => 0,
                'needs_verification' => 0,
                'unverified' => 0,
            ],
            'samples' => [
                'rejected_foods' => [],
                'orphaned_measures' => [],
                'unresolved_plate_components' => [],
                'unresolved_sides' => [],
                'missing_flagged' => [],
            ],
        ];

        try {
            if ($dryRun) {
                $report['foods']['would_process'] = $sourceCounts['foods'];
                $report['servings']['would_process'] = $sourceCounts['measures'];
                $report['plates']['would_process'] = $sourceCounts['plates'];
                $report['meal_ideas']['would_process'] = $sourceCounts['meal_ideas'];
                $report['sides']['would_process_links'] = array_sum(array_map('count', $htmlMeta['side_map']));
                $report['status'] = 'dry_run_ok';
            } else {
                // Section-level work with batched writes (avoids one multi-hour global transaction).
                $idMap = $this->importFoodsSheet($spreadsheet, $batch, $flagged, $deepFried, $report);
                $this->importMeasuresSheet($spreadsheet, $idMap, $report);
                $this->importPlatesSheet($spreadsheet, $batch, $idMap, $report);
                $this->importMealIdeasSheet($spreadsheet, $idMap, $report);
                $this->importSideOptions($htmlMeta['side_map'], $idMap, $report);

                $report['publication'] = $this->publicationSnapshot();
                $batch->valid_rows = (int) (
                    $report['foods']['imported'] + $report['foods']['updated']
                    + $report['plates']['imported'] + $report['plates']['updated']
                );
                $batch->imported_drafts = $batch->valid_rows;
                $batch->rejected_rows = (int) (
                    $report['foods']['rejected'] + $report['servings']['rejected'] + $report['meal_ideas']['rejected']
                );
                $batch->skipped_existing = (int) (
                    $report['foods']['skipped_verified'] + $report['plates']['skipped_verified']
                );
                $batch->status = ($report['servings']['orphaned'] > 0 || $report['plate_components']['unresolved_food_links'] > 0)
                    ? 'completed_with_warnings'
                    : 'completed';
                $batch->finished_at = now();
                $batch->summary = array_merge($batch->summary ?? [], ['report' => $this->compactReport($report)]);
                $batch->save();
                $report['status'] = $batch->status;
            }
        } catch (Throwable $e) {
            if (! $dryRun && $batch->exists) {
                $batch->status = 'failed';
                $batch->finished_at = now();
                $batch->summary = array_merge($batch->summary ?? [], ['error' => $e->getMessage()]);
                $batch->save();
            }
            throw $e;
        } finally {
            if (isset($spreadsheet)) {
                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet);
            }
        }

        return $report;
    }

    /**
     * @return array<string, int>
     */
    private function countSourceRows($spreadsheet): array
    {
        return [
            'foods' => $this->countDataRows($spreadsheet->getSheetByName('Foods per 100 g')),
            'measures' => $this->countDataRows($spreadsheet->getSheetByName('Measures')),
            'plates' => $this->countDataRows($spreadsheet->getSheetByName('Plates')),
            'meal_ideas' => $this->countDataRows($spreadsheet->getSheetByName('Meal ideas')),
            'flagged' => $this->countDataRows($spreadsheet->getSheetByName('Flagged items')),
        ];
    }

    private function countDataRows(?Worksheet $sheet): int
    {
        if (! $sheet) {
            return 0;
        }
        $count = 0;
        foreach ($sheet->getRowIterator(2) as $row) {
            $cell = $sheet->getCellByColumnAndRow(1, $row->getRowIndex())->getValue();
            if ($cell === null || trim((string) $cell) === '') {
                continue;
            }
            $count++;
        }

        return $count;
    }

    /**
     * @return array<string, string> client_food_id => flag reason
     */
    private function readFlaggedMap($spreadsheet): array
    {
        $sheet = $spreadsheet->getSheetByName('Flagged items');
        $map = [];
        if (! $sheet) {
            return $map;
        }
        foreach ($sheet->getRowIterator(2) as $row) {
            $r = $row->getRowIndex();
            $id = trim((string) $sheet->getCellByColumnAndRow(1, $r)->getValue());
            if ($id === '') {
                continue;
            }
            $reason = trim((string) $sheet->getCellByColumnAndRow(5, $r)->getValue());
            $map[$id] = $reason !== '' ? $reason : 'Flagged in Food Master workbook';
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $flagged
     * @param  array<string, bool>  $deepFried
     * @param  array<string, mixed>  $report
     * @return array<string, int> client_food_id => nutrition_foods.id
     */
    private function importFoodsSheet($spreadsheet, NutritionImportBatch $batch, array $flagged, array $deepFried, array &$report): array
    {
        $sheet = $spreadsheet->getSheetByName('Foods per 100 g');
        if (! $sheet) {
            throw new InvalidArgumentException('Missing worksheet: Foods per 100 g');
        }

        $idMap = [];
        $buffer = [];

        foreach ($sheet->getRowIterator(2) as $row) {
            $r = $row->getRowIndex();
            $clientId = trim((string) $sheet->getCellByColumnAndRow(1, $r)->getValue());
            if ($clientId === '') {
                continue;
            }

            $typeLabel = trim((string) $sheet->getCellByColumnAndRow(2, $r)->getValue());
            $name = trim((string) $sheet->getCellByColumnAndRow(3, $r)->getValue());
            if ($name === '') {
                $report['foods']['rejected']++;
                if (count($report['samples']['rejected_foods']) < 20) {
                    $report['samples']['rejected_foods'][] = ['id' => $clientId, 'reason' => 'Missing food name'];
                }
                continue;
            }

            $catalogueType = NutritionCatalog::EXCEL_TYPE_MAP[$typeLabel] ?? null;
            if ($catalogueType === null) {
                $report['foods']['rejected']++;
                if (count($report['samples']['rejected_foods']) < 20) {
                    $report['samples']['rejected_foods'][] = ['id' => $clientId, 'reason' => 'Unknown type: '.$typeLabel];
                }
                continue;
            }

            $brand = $this->nullableString($sheet->getCellByColumnAndRow(4, $r)->getValue());
            $group = $this->nullableString($sheet->getCellByColumnAndRow(5, $r)->getValue());
            $kcal = $this->nullableDecimal($sheet->getCellByColumnAndRow(6, $r)->getValue());
            $protein = $this->nullableDecimal($sheet->getCellByColumnAndRow(7, $r)->getValue());
            $carbs = $this->nullableDecimal($sheet->getCellByColumnAndRow(8, $r)->getValue());
            $fat = $this->nullableDecimal($sheet->getCellByColumnAndRow(9, $r)->getValue());
            $fibre = $this->nullableDecimal($sheet->getCellByColumnAndRow(10, $r)->getValue());
            $source = $this->nullableString($sheet->getCellByColumnAndRow(11, $r)->getValue());
            $notes = $this->nullableString($sheet->getCellByColumnAndRow(12, $r)->getValue());

            $isFlagged = isset($flagged[$clientId]);
            $needsFryReview = isset($deepFried[$clientId]);
            $verification = ($isFlagged || $needsFryReview) ? 'needs_verification' : 'unverified';

            $attrs = [
                'client_food_id' => $clientId,
                'name' => $name,
                'normalized_name' => $this->normalizer->normalizeName($name),
                'brand' => $brand,
                'catalogue_type' => $catalogueType,
                'food_group' => $group,
                'preparation_state' => $this->preparationState($catalogueType),
                'reference_basis' => 'per_100g',
                'calories_kcal' => $kcal,
                'protein_g' => $protein,
                'carbs_g' => $carbs,
                'fat_g' => $fat,
                'fibre_g' => $fibre,
                'source_name' => $source,
                'notes' => $notes,
                'source_attribution' => $source,
                'source_license' => $this->licenseFor($catalogueType, $source),
                'verification_status' => $verification,
                'nutrient_completeness' => $this->completeness($kcal, $protein, $carbs, $fat, $fibre),
                'is_flagged' => $isFlagged,
                'flag_reason' => $isFlagged ? $flagged[$clientId] : null,
                'requires_deep_fry_review' => $needsFryReview,
                'is_published' => false,
                'import_batch' => self::SOURCE_KEY,
                'import_row_ref' => 'foods:'.$r,
                'import_identity' => 'master:'.$clientId,
                'nutrition_import_batch_id' => $batch->id,
                // Dietary class not supplied by workbook; HTML name-inference is not imported.
                'is_vegetarian' => null,
            ];

            $buffer[] = $attrs;
            if (count($buffer) >= self::BATCH_SIZE) {
                $this->flushFoodBuffer($buffer, $idMap, $report);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            $this->flushFoodBuffer($buffer, $idMap, $report);
        }

        foreach ($flagged as $fid => $_reason) {
            if (! isset($idMap[$fid])) {
                $report['flagged']['missing_food']++;
                if (count($report['samples']['missing_flagged']) < 20) {
                    $report['samples']['missing_flagged'][] = $fid;
                }
            } else {
                $report['flagged']['applied']++;
            }
        }
        foreach (array_keys($deepFried) as $fid) {
            if (! isset($idMap[$fid])) {
                $report['deep_fried']['missing_food']++;
            } else {
                $report['deep_fried']['applied']++;
            }
        }

        return $idMap;
    }

    /**
     * @param  list<array<string, mixed>>  $buffer
     * @param  array<string, int>  $idMap
     * @param  array<string, mixed>  $report
     */
    private function flushFoodBuffer(array $buffer, array &$idMap, array &$report): void
    {
        $clientIds = array_column($buffer, 'client_food_id');
        $existing = NutritionFood::query()
            ->whereIn('client_food_id', $clientIds)
            ->get()
            ->keyBy('client_food_id');

        foreach ($buffer as $attrs) {
            $clientId = $attrs['client_food_id'];
            /** @var NutritionFood|null $food */
            $food = $existing->get($clientId);
            if ($food) {
                if ($food->verification_status === 'verified' && $food->is_published) {
                    $report['foods']['skipped_verified']++;
                    $idMap[$clientId] = (int) $food->id;
                    continue;
                }
                $food->fill($attrs);
                $food->save();
                $report['foods']['updated']++;
                $idMap[$clientId] = (int) $food->id;
                continue;
            }

            $food = NutritionFood::query()->create($attrs);
            $report['foods']['imported']++;
            $idMap[$clientId] = (int) $food->id;
        }
    }

    /**
     * @param  array<string, int>  $idMap
     * @param  array<string, mixed>  $report
     */
    private function importMeasuresSheet($spreadsheet, array $idMap, array &$report): void
    {
        $sheet = $spreadsheet->getSheetByName('Measures');
        if (! $sheet) {
            throw new InvalidArgumentException('Missing worksheet: Measures');
        }

        // Replace servings for foods present in this master import.
        $foodIds = array_values(array_unique(array_values($idMap)));
        foreach (array_chunk($foodIds, 500) as $chunk) {
            NutritionFoodServing::query()->whereIn('nutrition_food_id', $chunk)->delete();
        }

        $buffer = [];
        $orderByFood = [];

        foreach ($sheet->getRowIterator(2) as $row) {
            $r = $row->getRowIndex();
            $clientId = trim((string) $sheet->getCellByColumnAndRow(1, $r)->getValue());
            if ($clientId === '') {
                continue;
            }

            if (! isset($idMap[$clientId])) {
                // Plate measures are imported with plates; other orphans are reported.
                $type = trim((string) $sheet->getCellByColumnAndRow(3, $r)->getValue());
                if (strcasecmp($type, 'Plate') !== 0) {
                    $report['servings']['orphaned']++;
                    if (count($report['samples']['orphaned_measures']) < 20) {
                        $report['samples']['orphaned_measures'][] = $clientId;
                    }
                }
                continue;
            }

            $label = trim((string) $sheet->getCellByColumnAndRow(4, $r)->getValue());
            if ($label === '') {
                $report['servings']['rejected']++;
                continue;
            }

            $amount = $this->nullableDecimal($sheet->getCellByColumnAndRow(5, $r)->getValue());
            $unitGuess = $this->equivalentUnitFromLabel($label);
            $orderByFood[$clientId] = ($orderByFood[$clientId] ?? 0) + 1;
            $displayOrder = $orderByFood[$clientId];

            $buffer[] = [
                'nutrition_food_id' => $idMap[$clientId],
                'client_food_id' => $clientId,
                'label' => $label,
                'measure_label' => $label,
                'quantity' => 1,
                'unit' => $unitGuess ?? 'serving',
                'grams_equivalent' => $unitGuess === 'g' ? $amount : null,
                'equivalent_amount' => $amount,
                'equivalent_unit' => $unitGuess,
                'is_default' => $displayOrder === 1,
                'calories_kcal' => $this->nullableDecimal($sheet->getCellByColumnAndRow(6, $r)->getValue()),
                'protein_g' => $this->nullableDecimal($sheet->getCellByColumnAndRow(7, $r)->getValue()),
                'carbs_g' => $this->nullableDecimal($sheet->getCellByColumnAndRow(8, $r)->getValue()),
                'fat_g' => $this->nullableDecimal($sheet->getCellByColumnAndRow(9, $r)->getValue()),
                'fibre_g' => $this->nullableDecimal($sheet->getCellByColumnAndRow(10, $r)->getValue()),
                'source_type' => trim((string) $sheet->getCellByColumnAndRow(3, $r)->getValue()) ?: null,
                'source_metadata' => null,
                'display_order' => $displayOrder,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (count($buffer) >= self::BATCH_SIZE) {
                NutritionFoodServing::query()->insert($buffer);
                $report['servings']['imported'] += count($buffer);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            NutritionFoodServing::query()->insert($buffer);
            $report['servings']['imported'] += count($buffer);
        }
    }

    /**
     * @param  array<string, int>  $idMap
     * @param  array<string, mixed>  $report
     */
    private function importPlatesSheet($spreadsheet, NutritionImportBatch $batch, array &$idMap, array &$report): void
    {
        $sheet = $spreadsheet->getSheetByName('Plates');
        if (! $sheet) {
            throw new InvalidArgumentException('Missing worksheet: Plates');
        }

        $nameIndex = $this->buildNameIndex($idMap);

        foreach ($sheet->getRowIterator(2) as $row) {
            $r = $row->getRowIndex();
            $clientId = trim((string) $sheet->getCellByColumnAndRow(1, $r)->getValue());
            if ($clientId === '') {
                continue;
            }

            $name = trim((string) $sheet->getCellByColumnAndRow(2, $r)->getValue());
            $kcal = $this->nullableDecimal($sheet->getCellByColumnAndRow(3, $r)->getValue());
            $protein = $this->nullableDecimal($sheet->getCellByColumnAndRow(4, $r)->getValue());
            $carbs = $this->nullableDecimal($sheet->getCellByColumnAndRow(5, $r)->getValue());
            $fat = $this->nullableDecimal($sheet->getCellByColumnAndRow(6, $r)->getValue());
            $fibre = $this->nullableDecimal($sheet->getCellByColumnAndRow(7, $r)->getValue());
            $composition = $this->nullableString($sheet->getCellByColumnAndRow(8, $r)->getValue());

            $attrs = [
                'client_food_id' => $clientId,
                'name' => $name,
                'normalized_name' => $this->normalizer->normalizeName($name),
                'brand' => null,
                'catalogue_type' => 'complete_plate',
                'food_group' => 'Plates',
                'preparation_state' => 'cooked',
                'reference_basis' => 'per_serving',
                'calories_kcal' => $kcal,
                'protein_g' => $protein,
                'carbs_g' => $carbs,
                'fat_g' => $fat,
                'fibre_g' => $fibre,
                'source_name' => 'YuktiOne complete plate composition',
                'notes' => null,
                'source_attribution' => 'Client Food Master — Plates worksheet (composed dish totals)',
                'source_license' => null,
                'verification_status' => 'unverified',
                'nutrient_completeness' => $this->completeness($kcal, $protein, $carbs, $fat, $fibre),
                'is_flagged' => false,
                'flag_reason' => null,
                'requires_deep_fry_review' => false,
                'plate_composition_text' => $composition,
                'is_published' => false,
                'import_batch' => self::SOURCE_KEY,
                'import_row_ref' => 'plates:'.$r,
                'import_identity' => 'master:'.$clientId,
                'nutrition_import_batch_id' => $batch->id,
                'is_vegetarian' => null,
            ];

            $food = NutritionFood::query()->where('client_food_id', $clientId)->first();
            if ($food && $food->verification_status === 'verified' && $food->is_published) {
                $report['plates']['skipped_verified']++;
                $idMap[$clientId] = (int) $food->id;
            } elseif ($food) {
                $food->fill($attrs);
                $food->save();
                $report['plates']['updated']++;
                $idMap[$clientId] = (int) $food->id;
            } else {
                $food = NutritionFood::query()->create($attrs);
                $report['plates']['imported']++;
                $idMap[$clientId] = (int) $food->id;
            }

            $plateId = $idMap[$clientId];

            // Plate measure (1 plate) with plate nutrient totals — do not double-count components.
            NutritionFoodServing::query()
                ->where('nutrition_food_id', $plateId)
                ->delete();
            NutritionFoodServing::query()->create([
                'nutrition_food_id' => $plateId,
                'client_food_id' => $clientId,
                'label' => '1 plate',
                'measure_label' => '1 plate',
                'quantity' => 1,
                'unit' => 'plate',
                'grams_equivalent' => null,
                'equivalent_amount' => null,
                'equivalent_unit' => null,
                'is_default' => true,
                'calories_kcal' => $kcal,
                'protein_g' => $protein,
                'carbs_g' => $carbs,
                'fat_g' => $fat,
                'fibre_g' => $fibre,
                'source_type' => 'Plate',
                'display_order' => 1,
            ]);
            $report['servings']['imported']++;

            NutritionPlateComponent::query()->where('plate_food_id', $plateId)->delete();
            $lines = preg_split('/\r\n|\r|\n/', (string) $composition) ?: [];
            $order = 0;
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $order++;
                [$qtyText, $componentName, $grams] = $this->parsePlateLine($line);
                $componentClientId = null;
                $componentFoodId = null;
                if ($componentName) {
                    $key = mb_strtolower($componentName);
                    if (isset($nameIndex[$key])) {
                        $componentClientId = $nameIndex[$key]['client_food_id'];
                        $componentFoodId = $nameIndex[$key]['id'];
                    } else {
                        $report['plate_components']['unresolved_food_links']++;
                        if (count($report['samples']['unresolved_plate_components']) < 30) {
                            $report['samples']['unresolved_plate_components'][] = [
                                'plate' => $clientId,
                                'component' => $componentName,
                                'line' => $line,
                            ];
                        }
                    }
                }

                NutritionPlateComponent::query()->create([
                    'plate_food_id' => $plateId,
                    'plate_client_food_id' => $clientId,
                    'component_food_id' => $componentFoodId,
                    'component_client_food_id' => $componentClientId,
                    'component_name' => $componentName,
                    'quantity_text' => $qtyText,
                    'quantity' => null,
                    'unit' => null,
                    'grams_equivalent' => $grams,
                    'line_text' => $line,
                    'display_order' => $order,
                ]);
                $report['plate_components']['imported']++;
            }
        }
    }

    /**
     * @param  array<string, int>  $idMap
     * @return array<string, array{id:int, client_food_id:string}>
     */
    private function buildNameIndex(array $idMap): array
    {
        $index = [];
        NutritionFood::query()
            ->whereIn('id', array_values($idMap))
            ->get(['id', 'client_food_id', 'name'])
            ->each(function (NutritionFood $food) use (&$index) {
                $key = mb_strtolower(trim((string) $food->name));
                // First wins — do not invent disambiguation.
                if ($key !== '' && ! isset($index[$key])) {
                    $index[$key] = [
                        'id' => (int) $food->id,
                        'client_food_id' => (string) $food->client_food_id,
                    ];
                }
            });

        return $index;
    }

    /**
     * @return array{0:?string,1:?string,2:?float}
     */
    private function parsePlateLine(string $line): array
    {
        $qtyText = null;
        $name = null;
        if (str_contains($line, '—')) {
            [$left, $right] = array_map('trim', explode('—', $line, 2));
            $qtyText = $left !== '' ? $left : null;
            $name = $right !== '' ? $right : null;
        } elseif (str_contains($line, ' - ')) {
            [$left, $right] = array_map('trim', explode(' - ', $line, 2));
            $qtyText = $left !== '' ? $left : null;
            $name = $right !== '' ? $right : null;
        } else {
            $qtyText = $line;
        }

        $grams = null;
        if ($qtyText && preg_match('/\(([0-9]+(?:\.[0-9]+)?)\s*g\)/i', $qtyText, $m)) {
            $grams = (float) $m[1];
        }

        return [$qtyText, $name, $grams];
    }

    /**
     * @param  array<string, int>  $idMap
     * @param  array<string, mixed>  $report
     */
    private function importMealIdeasSheet($spreadsheet, array $idMap, array &$report): void
    {
        $sheet = $spreadsheet->getSheetByName('Meal ideas');
        if (! $sheet) {
            throw new InvalidArgumentException('Missing worksheet: Meal ideas');
        }

        NutritionMealIdea::query()->delete();

        $buffer = [];
        $order = 0;
        foreach ($sheet->getRowIterator(2) as $row) {
            $r = $row->getRowIndex();
            $mealLabel = trim((string) $sheet->getCellByColumnAndRow(1, $r)->getValue());
            $cuisine = trim((string) $sheet->getCellByColumnAndRow(2, $r)->getValue());
            $clientId = trim((string) $sheet->getCellByColumnAndRow(3, $r)->getValue());
            if ($mealLabel === '' || $cuisine === '' || $clientId === '') {
                continue;
            }

            $mealType = NutritionCatalog::mealTypeFromWorkbook($mealLabel);
            if ($mealType === null) {
                $report['meal_ideas']['rejected']++;
                continue;
            }

            $order++;
            $foodId = $idMap[$clientId] ?? null;
            if ($foodId === null) {
                $report['meal_ideas']['unresolved_food']++;
            }

            $buffer[] = [
                'meal_type' => $mealType,
                'cuisine' => $cuisine,
                'client_food_id' => $clientId,
                'nutrition_food_id' => $foodId,
                'food_name' => $this->nullableString($sheet->getCellByColumnAndRow(4, $r)->getValue()),
                'default_measure' => $this->nullableString($sheet->getCellByColumnAndRow(5, $r)->getValue()),
                'calories_kcal' => $this->nullableDecimal($sheet->getCellByColumnAndRow(6, $r)->getValue()),
                'display_order' => $order,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (count($buffer) >= self::BATCH_SIZE) {
                NutritionMealIdea::query()->insert($buffer);
                $report['meal_ideas']['imported'] += count($buffer);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            NutritionMealIdea::query()->insert($buffer);
            $report['meal_ideas']['imported'] += count($buffer);
        }
    }

    /**
     * @param  array<string, list<string>>  $sideMap
     * @param  array<string, int>  $idMap
     * @param  array<string, mixed>  $report
     */
    private function importSideOptions(array $sideMap, array $idMap, array &$report): void
    {
        NutritionFoodSideOption::query()->delete();

        foreach ($sideMap as $foodClientId => $sideIds) {
            if (! isset($idMap[$foodClientId])) {
                $report['sides']['unresolved']++;
                if (count($report['samples']['unresolved_sides']) < 20) {
                    $report['samples']['unresolved_sides'][] = ['food' => $foodClientId, 'reason' => 'main food missing'];
                }
                continue;
            }

            $order = 0;
            foreach ($sideIds as $sideClientId) {
                $order++;
                if (! isset($idMap[$sideClientId])) {
                    $report['sides']['unresolved']++;
                    if (count($report['samples']['unresolved_sides']) < 20) {
                        $report['samples']['unresolved_sides'][] = [
                            'food' => $foodClientId,
                            'side' => $sideClientId,
                            'reason' => 'side food missing',
                        ];
                    }
                    // Still store client id relationship for later resolution.
                    NutritionFoodSideOption::query()->create([
                        'nutrition_food_id' => $idMap[$foodClientId],
                        'food_client_food_id' => $foodClientId,
                        'side_food_id' => null,
                        'side_client_food_id' => $sideClientId,
                        'display_order' => $order,
                    ]);
                    $report['sides']['imported']++;
                    continue;
                }

                NutritionFoodSideOption::query()->create([
                    'nutrition_food_id' => $idMap[$foodClientId],
                    'food_client_food_id' => $foodClientId,
                    'side_food_id' => $idMap[$sideClientId],
                    'side_client_food_id' => $sideClientId,
                    'display_order' => $order,
                ]);
                $report['sides']['imported']++;
            }
        }
    }

    /**
     * @return array<string, int>
     */
    private function publicationSnapshot(): array
    {
        return [
            'published' => (int) NutritionFood::query()->where('is_published', true)->count(),
            'unpublished_drafts' => (int) NutritionFood::query()->where('is_published', false)->count(),
            'needs_verification' => (int) NutritionFood::query()->where('verification_status', 'needs_verification')->count(),
            'unverified' => (int) NutritionFood::query()->where('verification_status', 'unverified')->count(),
            'flagged' => (int) NutritionFood::query()->where('is_flagged', true)->count(),
            'deep_fry_review' => (int) NutritionFood::query()->where('requires_deep_fry_review', true)->count(),
            'complete_plates' => (int) NutritionFood::query()->where('catalogue_type', 'complete_plate')->count(),
            'servings' => (int) NutritionFoodServing::query()->count(),
            'meal_ideas' => (int) NutritionMealIdea::query()->count(),
            'plate_components' => (int) NutritionPlateComponent::query()->count(),
            'side_options' => (int) NutritionFoodSideOption::query()->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function compactReport(array $report): array
    {
        unset($report['samples']);

        return $report;
    }

    private function preparationState(string $catalogueType): string
    {
        return match ($catalogueType) {
            'packaged_off', 'brand_checked' => 'packaged',
            'raw_ifct_full', 'raw_household' => 'raw',
            'home_dish', 'common_food', 'complete_plate' => 'cooked',
            default => 'unknown',
        };
    }

    private function licenseFor(string $catalogueType, ?string $source): ?string
    {
        if ($catalogueType === 'packaged_off') {
            return 'ODbL';
        }
        if ($catalogueType === 'raw_ifct_full' || ($source && str_contains(mb_strtolower($source), 'ifct'))) {
            return 'IFCT';
        }
        if ($catalogueType === 'home_dish' || ($source && str_contains(mb_strtolower($source), 'indb'))) {
            return 'INDB';
        }

        return null;
    }

    private function completeness(?string $kcal, ?string $protein, ?string $carbs, ?string $fat, ?string $fibre): string
    {
        $macros = [$kcal, $protein, $carbs, $fat];
        $present = 0;
        foreach ($macros as $value) {
            if ($value !== null) {
                $present++;
            }
        }
        if ($present === 0) {
            return 'incomplete';
        }
        if ($present === 4 && $fibre !== null) {
            return 'complete';
        }
        if ($present === 4) {
            return 'macros_present';
        }

        return 'incomplete';
    }

    private function equivalentUnitFromLabel(string $label): ?string
    {
        if (preg_match('/\bml\b/i', $label)) {
            return 'ml';
        }
        if (preg_match('/\bg\b/i', $label) || preg_match('/gram/i', $label)) {
            return 'g';
        }

        return null;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function nullableDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            return null;
        }

        // Preserve source numeric value as decimal string; do not coerce blank to 0.
        return (string) (0 + $value);
    }
}
