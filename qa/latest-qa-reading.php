<?php

require dirname(__DIR__).'/public_html/vendor/autoload.php';
$app = require dirname(__DIR__).'/public_html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$c = json_decode((string) file_get_contents(__DIR__.'/step10-qa-credentials.json'), true);
$r = App\Models\TarotReading::query()->where('user_id', $c['user_id'])->latest('id')->first();
if (! $r) {
    echo "none\n";
    exit(0);
}
echo 'id='.$r->id.PHP_EOL;
echo 'journey='.(is_array($r->journey_json) ? 'yes' : 'no').PHP_EOL;
echo 'focus='.($r->category ?? '').PHP_EOL;
echo 'spread='.($r->spread_type ?? '').PHP_EOL;
