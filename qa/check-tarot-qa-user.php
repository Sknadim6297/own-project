<?php

require dirname(__DIR__).'/public_html/vendor/autoload.php';
$app = require dirname(__DIR__).'/public_html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Models\User::query()->where('email', 'tarot-qa@example.com')->first();
if (! $user) {
    echo "missing\n";
    exit(1);
}

echo 'id='.$user->id.PHP_EOL;
echo 'hash_ok='.(Illuminate\Support\Facades\Hash::check('TarotQa!234', $user->password) ? 'yes' : 'no').PHP_EOL;
echo 'has_profile='.(App\Models\CustomerProfile::query()->where('user_id', $user->id)->exists() ? 'yes' : 'no').PHP_EOL;
