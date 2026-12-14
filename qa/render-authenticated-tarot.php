<?php

/**
 * Step 10: render authenticated Tarot Blade views with a logged-in user.
 * Avoids browser login; uses View composition against production blades/CSS.
 */
declare(strict_types=1);

require dirname(__DIR__).'/public_html/vendor/autoload.php';
$app = require dirname(__DIR__).'/public_html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use App\Services\ExpertsDiscovery;
use App\Services\TarotDraft;
use App\Support\Tarot\TarotCatalog;
use App\Support\Tarot\TarotLibrary;
use App\Support\Tarot\TarotUi;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;

$outDir = __DIR__.'/auth-snapshots';
if (! is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}

$email = 'tarot-step10-render@example.test';
$user = User::query()->firstOrCreate(
    ['email' => $email],
    ['name' => 'Tarot Render QA', 'password' => bcrypt(bin2hex(random_bytes(8)))]
);
if (class_exists(App\Models\CustomerProfile::class)) {
    App\Models\CustomerProfile::query()->firstOrCreate(
        ['user_id' => $user->id],
        ['name' => 'Tarot Render QA', 'email' => $email]
    );
}

Auth::guard('user')->login($user);
app()->instance('request', Illuminate\Http\Request::create('/tools/tarot/category', 'GET'));

$draft = app(TarotDraft::class);
$draft->startFresh();
$draft->rememberCategory('career-work');
$draft->rememberQuestion('');
$draft->rememberSpread('three', false);

function wrap(string $bodyHtml, string $title): string
{
    $css = '/public_html/public/frontend/assets/css/yuktione-tarot.css';

    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        .'<meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<title>'.$title.'</title>'
        .'<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=DM+Sans:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">'
        .'<link rel="stylesheet" href="'.$css.'">'
        .'<style>body{margin:0;background:#fff8fb}</style></head><body>'
        .$bodyHtml
        .'<script src="/public_html/public/frontend/assets/js/yuktione-tarot.js" defer></script>'
        .'</body></html>';
}

function dumpView(string $name, array $data, string $file, string $title): void
{
    $html = View::make($name, $data)->render();
    // Strip layout dependency: views extend layouts — if so, still take content.
    file_put_contents($file, $html);
    echo basename($file).' bytes='.strlen($html).PHP_EOL;
}

try {
    dumpView('frontend.sections.tarot.category', [
        'categories' => TarotCatalog::categories(),
        'selected' => 'career-work',
        'disclaimer' => TarotCatalog::disclaimer(),
    ], $outDir.'/01-category.html', 'Category');
} catch (Throwable $e) {
    echo 'category fail: '.$e->getMessage().PHP_EOL;
}

try {
    dumpView('frontend.sections.tarot.library', [
        'cards' => TarotLibrary::cards(),
        'filters' => TarotLibrary::FILTERS,
        'backUrl' => '/tools/tarot/category',
    ], $outDir.'/04-library.html', 'Library');
} catch (Throwable $e) {
    echo 'library fail: '.$e->getMessage().PHP_EOL;
}

try {
    dumpView('frontend.sections.tarot.history', [
        'readings' => new Illuminate\Pagination\LengthAwarePaginator([], 0, 8),
    ], $outDir.'/05-history.html', 'History');
} catch (Throwable $e) {
    echo 'history fail: '.$e->getMessage().PHP_EOL;
}

// Lightweight partial-only snapshots for parity review (avoid full layout assets).
$partial = View::make('frontend.sections.tarot.partials.action-bar', [
    'reading' => [
        'share_text' => TarotLibrary::shareText('Career & Work', ['The Fool', 'The Magician'], 'A theme.'),
        'completion_key' => 'demo',
        'cards' => [],
    ],
    'discovery' => ['url' => '/professionals?category=astrology-tarot', 'label' => 'Talk to a tarot expert'],
    'savedReadingId' => null,
])->render();
file_put_contents($outDir.'/06-action-bar.partial.html', wrap($partial, 'Action bar'));
echo "06-action-bar.partial.html bytes=".strlen($partial).PHP_EOL;

file_put_contents($outDir.'/README.txt', "Authenticated Blade renders for Step 10. Serve via qa static server; CSS paths assume /public_html/public.\n");
echo "done library_count=".count(TarotLibrary::cards()).PHP_EOL;
