<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This command must be run from the CLI.\n");
    exit(1);
}

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php bin\\create_admin.php username email password\n");
    exit(1);
}

$basePath = dirname(__DIR__);
define('BASE_PATH', $basePath);
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use App\Core\DB;
use App\Core\Env;
use App\Services\PasswordHasher;

Env::load(BASE_PATH . '/.env');
$username = trim($argv[1]);
$email = trim($argv[2]);
$password = $argv[3];
if ($username === '' || $email === '' || $password === '') {
    fwrite(STDERR, "Username, email, and password must not be empty.\n");
    exit(1);
}

try {
    $userId = DB::transaction(function () use ($username, $email, $password): int {
        if (DB::one(
            'SELECT id FROM users WHERE LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?) LIMIT 1',
            [$username, $email]
        ) !== null) {
            throw new RuntimeException('A user with that username or email already exists.');
        }

        $now = DB::now();
        $userId = DB::insert('users', [
            'username' => $username,
            'email' => $email,
            'password_hash' => PasswordHasher::hash($password),
            'role' => 'admin',
            'api_key' => bin2hex(random_bytes(32)),
            'purchase_slug' => bin2hex(random_bytes(16)),
            'is_active' => 1,
            'is_approved' => 1,
            'created_at' => $now,
        ]);
        DB::insert('wallets', [
            'user_id' => $userId,
            'balance' => '0.00',
            'commission_balance' => '0.00',
            'updated_at' => $now,
        ]);
        return $userId;
    });
    fwrite(STDOUT, "Created admin user #{$userId}.\n");
} catch (Throwable $e) {
    fwrite(STDERR, 'Admin creation failed: ' . $e->getMessage() . "\n");
    exit(1);
}
