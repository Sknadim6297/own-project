<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\Tarot\TarotDeckCatalog;
use App\Support\Tarot\TarotJourneyReadingContent;

$journey = TarotJourneyReadingContent::cards();
$deck = collect(TarotDeckCatalog::all())->keyBy('card_id');

echo 'journey='.count($journey).PHP_EOL;
echo 'deck='.$deck->count().PHP_EOL;

$missing = [];
foreach ($deck->keys() as $id) {
    if (! isset($journey[$id])) {
        $missing[] = $id;
    }
}
echo 'missing_in_journey='.count($missing).PHP_EOL;
if ($missing !== []) {
    echo implode(',', array_slice($missing, 0, 20)).PHP_EOL;
}

$extra = array_diff(array_keys($journey), $deck->keys()->all());
echo 'extra_in_journey='.count($extra).PHP_EOL;
if ($extra !== []) {
    echo implode(',', array_slice($extra, 0, 20)).PHP_EOL;
}
