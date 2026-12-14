<?php

/**
 * Step 10: authenticated HTTP dump of Tarot pages via Laravel kernel + session cookie.
 */
require dirname(__DIR__).'/public_html/vendor/autoload.php';
$app = require dirname(__DIR__).'/public_html/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$c = json_decode((string) file_get_contents(__DIR__.'/step10-qa-credentials.json'), true);
$user = App\Models\User::query()->find($c['user_id'] ?? 0);
if (! $user) {
    fwrite(STDERR, "QA user missing\n");
    exit(1);
}

$outDir = __DIR__.'/auth-snapshots';
if (! is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}

// Bootstrap session via acting login on a request.
$loginReq = Illuminate\Http\Request::create('/login', 'GET');
$loginReq->setLaravelSession($app['session']->driver());
$app->instance('request', $loginReq);
Illuminate\Support\Facades\Auth::guard('user')->login($user);
$session = $loginReq->session();
$session->regenerate();
$session->save();
$cookieName = config('session.cookie');
$sessionId = $session->getId();

$paths = [
    '01-category-http.html' => '/tarot-reflection',
    '04-library-http.html' => '/tarot-reflection/library',
    '05-history-http.html' => '/tarot-reflection/history',
];

// Discover actual routes
$routeHints = [
    'tarot.category',
    'tarot.library',
    'tarot.history',
    'frontend.tarot.category',
    'frontend.tarot.library',
    'frontend.tarot.history',
];
foreach ($routeHints as $name) {
    try {
        echo "route {$name}=".route($name, [], false).PHP_EOL;
    } catch (Throwable $e) {
        // skip
    }
}

$cookie = new Symfony\Component\HttpFoundation\Cookie($cookieName, $sessionId);

foreach ($paths as $file => $uri) {
    $req = Illuminate\Http\Request::create($uri, 'GET');
    $req->cookies->set($cookieName, $sessionId);
    $req->setLaravelSession($app['session']->driver());
    $req->session()->setId($sessionId);
    $req->session()->start();
    Illuminate\Support\Facades\Auth::guard('user')->login($user);

    try {
        $res = $kernel->handle($req);
        $body = $res->getContent();
        $code = $res->getStatusCode();
        file_put_contents($outDir.'/'.$file, $body);
        echo "{$file} status={$code} bytes=".strlen((string) $body).PHP_EOL;
        if ($code >= 300 && $code < 400) {
            echo '  location='.$res->headers->get('Location').PHP_EOL;
        }
        $kernel->terminate($req, $res);
    } catch (Throwable $e) {
        echo "{$file} fail: ".$e->getMessage().PHP_EOL;
    }
}

echo "done\n";
