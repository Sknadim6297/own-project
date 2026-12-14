<?php

require dirname(__DIR__).'/public_html/vendor/autoload.php';
$app = require dirname(__DIR__).'/public_html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Models\User::query()->firstOrCreate(
    ['email' => 'tarot-qa@example.com'],
    ['name' => 'Tarot QA', 'password' => bcrypt('TarotQa!234')]
);

echo 'user_id='.$user->id.PHP_EOL;
