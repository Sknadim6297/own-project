<?php

/**
 * Isolated Step 10 test account only. Password is for local QA login screenshots.
 */
require dirname(__DIR__).'/public_html/vendor/autoload.php';
$app = require dirname(__DIR__).'/public_html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$email = 'tarot-step10-'.bin2hex(random_bytes(4)).'@example.test';
$password = 'TarotStep10!'.bin2hex(random_bytes(3));

$user = App\Models\User::query()->create([
    'name' => 'Tarot Step10 QA',
    'email' => $email,
    // Plain text — User::setPasswordAttribute hashes once.
    'password' => $password,
    'registration_completed' => true,
    'password_set_at' => now(),
    'email_verified_at' => now(),
]);

if (class_exists(App\Models\CustomerProfile::class)) {
    App\Models\CustomerProfile::query()->firstOrCreate(
        ['user_id' => $user->id],
        ['name' => 'Tarot Step10 QA', 'email' => $email]
    );
}

file_put_contents(
    __DIR__.'/step10-qa-credentials.json',
    json_encode(['email' => $email, 'password' => $password, 'user_id' => $user->id], JSON_PRETTY_PRINT)
);

echo "created user_id={$user->id} email={$email}\n";
echo "credentials written to qa/step10-qa-credentials.json (local QA only)\n";
