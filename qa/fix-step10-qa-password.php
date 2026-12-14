<?php

/**
 * Fix Step 10 QA user password if create used bcrypt() (double-hash via mutator).
 */
require dirname(__DIR__).'/public_html/vendor/autoload.php';
$app = require dirname(__DIR__).'/public_html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$path = __DIR__.'/step10-qa-credentials.json';
$c = json_decode((string) file_get_contents($path), true);
if (! is_array($c) || empty($c['user_id']) || empty($c['password'])) {
    fwrite(STDERR, "missing credentials\n");
    exit(1);
}

$user = App\Models\User::query()->find($c['user_id']);
if (! $user) {
    fwrite(STDERR, "user missing\n");
    exit(1);
}

$user->password = $c['password'];
$user->registration_completed = true;
$user->password_set_at = $user->password_set_at ?? now();
$user->email_verified_at = $user->email_verified_at ?? now();
$user->save();

if (class_exists(App\Models\CustomerProfile::class)) {
    App\Models\CustomerProfile::query()->firstOrCreate(
        ['user_id' => $user->id],
        ['name' => 'Tarot Step10 QA', 'email' => $c['email']]
    );
}

$ok = Illuminate\Support\Facades\Hash::check($c['password'], $user->fresh()->password);
echo 'user_id='.$user->id.' hash_ok='.($ok ? 'yes' : 'no').PHP_EOL;
