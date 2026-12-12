<?php
declare(strict_types=1);

// php tests/smoke.php  — boots the app on a throwaway SQLite DB and requests every parameterless GET route.
define('BASE_PATH', dirname(__DIR__));
spl_autoload_register(function (string $c): void {
    if (str_starts_with($c, 'App\\')) {
        $f = BASE_PATH . '/app/' . str_replace('\\', '/', substr($c, 4)) . '.php';
        if (is_file($f)) {
            require $f;
        }
    }
});

use App\Core\{App, Auth, DB, Request, Router, Settings};
use App\Services\PasswordHasher;

$dbName = 'smoke_' . bin2hex(random_bytes(16)) . '.sqlite';
$db = BASE_PATH . '/storage/' . $dbName;
register_shutdown_function(static function () use ($db): void {
    $pdo = new ReflectionProperty(DB::class, 'pdo');
    $pdo->setAccessible(true);
    $pdo->setValue(null, null);
    if (is_file($db) && !unlink($db)) {
        fwrite(STDERR, "Could not remove smoke test database: $db\n");
    }
});
putenv('DATABASE_URL=sqlite:///storage/' . $dbName);
putenv('APP_DEBUG=true');
putenv('POLL_SECRET=smoke-test-secret');
putenv('ELSBEE_API_KEY=');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_HOST'] = 'localhost';

exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/bin/migrate.php') . ' 2>&1', $migrationOutput, $migrationStatus);
if ($migrationStatus !== 0) {
    throw new RuntimeException("Smoke test database migration failed:\n" . implode("\n", $migrationOutput));
}

App::boot();

$now = DB::now();
foreach ([['admin1', 'admin'], ['agent1', 'agent'], ['sub1', 'subagent']] as [$u, $role]) {
    $id = DB::insert('users', [
        'username' => $u, 'email' => "$u@example.com", 'password_hash' => PasswordHasher::hash('Passw0rd!x'),
        'role' => $role, 'api_key' => bin2hex(random_bytes(32)), 'purchase_slug' => bin2hex(random_bytes(16)),
        'is_active' => 1, 'is_approved' => 1, 'created_at' => $now,
    ]);
    try {
        DB::insert('wallets', ['user_id' => $id, 'balance' => 100, 'created_at' => $now]);
    } catch (Throwable) {
    }
}

$ref = new ReflectionProperty(Router::class, 'routes');
$ref->setAccessible(true);
$routes = $ref->getValue(App::$router);

$only = $argv[1] ?? null;
$summary = [];
$messages = [];
$failures = 0;
foreach ([['admin1', 'admin'], ['agent1', 'agent'], [null, 'guest']] as [$uname, $label]) {
    Auth::logout();
    if ($uname !== null) {
        Auth::login(DB::one('SELECT * FROM users WHERE username = ?', [$uname]));
    }
    $ok = $bad = 0;
    foreach ($routes as $r) {
        if ($r['method'] !== 'GET' || str_contains($r['regex'], '(?P<')) {
            continue;
        }
        $path = stripslashes(trim($r['regex'], '#^$'));
        $path = str_replace('\\', '', $path);
        if ($only && !str_contains($path, $only)) {
            continue;
        }
        $req = new Request('GET', $path, [], [], [], $_SERVER);
        try {
            ob_start();
            $res = App::$router->dispatch($req);
            ob_end_clean();
            $code = $res->status;
        } catch (Throwable $e) {
            ob_end_clean();
            $code = 599;
            $messages[] = "  EXC [$label] $path: " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
        }
        if ($code >= 500) {
            $bad++;
            $failures++;
            if ($code !== 599) {
                $messages[] = "  HTTP $code [$label] $path";
            }
        } else {
            $ok++;
        }
    }
    $summary[] = "$label ok=$ok bad=$bad";
}
if ($only === null || str_contains('/webhook/poll', $only)) {
    foreach ([
        ['', 503, 'Polling is not configured'],
        ['smoke-test-secret', 401, 'Unauthorized'],
    ] as [$secret, $expectedStatus, $expectedError]) {
        putenv('POLL_SECRET=' . $secret);
        $response = App::$router->dispatch(new Request('GET', '/webhook/poll', [], [], [], $_SERVER));
        $body = json_decode($response->body, true);
        if ($response->status !== $expectedStatus || ($body['error'] ?? null) !== $expectedError) {
            $messages[] = "  Unexpected poll response: expected HTTP $expectedStatus ($expectedError), got HTTP {$response->status}";
            $failures++;
        }
    }
    Settings::set('poll_last_run', (string) time());
    $response = App::$router->dispatch(new Request('GET', '/webhook/poll', ['secret' => 'smoke-test-secret'], [], [], $_SERVER));
    $body = json_decode($response->body, true);
    if ($response->status !== 200 || ($body['skipped'] ?? null) !== true || ($body['reason'] ?? null) !== 'cooldown') {
        $messages[] = "  Unexpected authorized poll cooldown response: HTTP {$response->status}";
        $failures++;
    }
}
if ($messages) {
    echo implode("\n", $messages) . "\n";
}
echo implode(' | ', $summary) . "\n";
exit($failures ? 1 : 0);
