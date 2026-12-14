<?php

/**
 * QA-only: dump Step 8 journey results JSON for static HTML preview.
 * Not for production deployment.
 */
declare(strict_types=1);

require dirname(__DIR__).'/public_html/vendor/autoload.php';
$app = require dirname(__DIR__).'/public_html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\Tarot\TarotJourneyReflection;

$one = TarotJourneyReflection::build('personal-growth', 'one', [
    [
        'card_id' => 'major_00',
        'is_reversed' => false,
        'position' => 'guidance',
        'position_label' => 'Your card',
        'image_path' => 'frontend/assets/img/tarot/cards/major_00.webp',
    ],
]);

/* Sample chosen to surface Major + suit-repeat + reversed patterns. */
$three = TarotJourneyReflection::build('career-work', 'three', [
    [
        'card_id' => 'major_00',
        'is_reversed' => false,
        'position' => 'situation',
        'position_label' => 'Situation',
        'image_path' => 'frontend/assets/img/tarot/cards/major_00.webp',
    ],
    [
        'card_id' => 'major_01',
        'is_reversed' => true,
        'position' => 'challenge',
        'position_label' => 'Challenge',
        'image_path' => 'frontend/assets/img/tarot/cards/major_01.webp',
    ],
    [
        'card_id' => 'cups_02',
        'is_reversed' => true,
        'position' => 'guidance',
        'position_label' => 'Guidance',
        'image_path' => 'frontend/assets/img/tarot/cards/cups_02.webp',
    ],
]);

file_put_contents(
    __DIR__.'/step8-results-data.json',
    json_encode(['one' => $one, 'three' => $three], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
);

echo "Wrote qa/step8-results-data.json\n";
echo 'one patterns: '.count($one['patterns'])."\n";
echo 'three patterns: '.implode(', ', array_column($three['patterns'], 'title'))."\n";
