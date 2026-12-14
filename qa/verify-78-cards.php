<?php

declare(strict_types=1);

require dirname(__DIR__).'/public_html/vendor/autoload.php';
$app = require dirname(__DIR__).'/public_html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\Tarot\TarotJourneyReadingContent;
use App\Support\Tarot\TarotLibrary;

$cards = TarotLibrary::cards();
$issues = [];
if (count($cards) !== 78) {
    $issues[] = 'count='.count($cards).' expected 78';
}
$ids = [];
foreach ($cards as $i => $c) {
    $id = $c['card_id'];
    if (isset($ids[$id])) {
        $issues[] = "duplicate id $id";
    }
    $ids[$id] = true;
    $path = dirname(__DIR__).'/public_html/public/'.$c['image_path'];
    if (! is_file($path)) {
        $issues[] = "missing artwork $id -> {$c['image_path']}";
    }
    $src = TarotJourneyReadingContent::forCard($id);
    if ($src === null) {
        $issues[] = "missing journey content $id";
        continue;
    }
    if ($src['name'] !== $c['name']) {
        $issues[] = "name mismatch $id";
    }
    if ($src['line'] !== $c['line'] || $src['action'] !== $c['action']) {
        $issues[] = "line/action mismatch $id";
    }
    if ($src['keywords'] !== $c['keywords']) {
        $issues[] = "keywords mismatch $id";
    }
}
$back = dirname(__DIR__).'/public_html/public/frontend/assets/img/tarot/card-back.svg';
if (! is_file($back)) {
    $issues[] = 'missing card-back.svg';
}

$out = [
    'count' => count($cards),
    'unique_ids' => count($ids),
    'first' => $cards[0]['card_id'] ?? null,
    'last' => $cards[77]['card_id'] ?? null,
    'issues' => $issues,
    'ok' => $issues === [],
];
file_put_contents(__DIR__.'/step10-card-audit.json', json_encode($out, JSON_PRETTY_PRINT));
echo json_encode($out, JSON_PRETTY_PRINT), PHP_EOL;
