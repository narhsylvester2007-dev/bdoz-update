<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/bdoz-additional-' . bin2hex(random_bytes(12));
$files = ['35_auth_patch.sql', '36_api_order_limits.sql', '40_seasonal_pricing.sql', '41_seasonal_music.sql'];
foreach ([$tmp, "$tmp/bin", "$tmp/app", "$tmp/app/Core", "$tmp/database", "$tmp/database/schema"] as $dir) {
    if (!mkdir($dir)) throw new RuntimeException("Cannot create test directory: $dir");
}
$createdFiles = [];
try {
    $copies = ["$root/bin/migrate_additional_tables.php" => "$tmp/bin/migrate_additional_tables.php"];
    foreach ($files as $file) $copies["$root/database/schema/$file"] = "$tmp/database/schema/$file";
    foreach ($copies as $source => $destination) {
        if (!copy($source, $destination)) throw new RuntimeException('Cannot copy test fixture');
        $createdFiles[] = $destination;
    }
    $envFile = "$tmp/app/Core/Env.php";
    $dbFile = "$tmp/app/Core/DB.php";
    $log = "$tmp/statements.log";
    $createdFiles[] = $envFile;
    $createdFiles[] = $dbFile;
    $createdFiles[] = $log;
    file_put_contents($envFile, <<<'PHP'
<?php
namespace App\Core;
final class Env {
    public static function load(string $file): void {}
    public static function get(string $key): string { return 'configured'; }
}
PHP);
    file_put_contents($dbFile, <<<'PHP'
<?php
namespace App\Core;
final class TestResult {
    public function __construct(private string $kind) {}
    public function execute(array $args): void {}
    public function fetchColumn(): string { return 'staging'; }
    public function fetchAll(int $mode): array {
        return $this->kind === 'parents'
            ? (getenv('TEST_MISSING_PARENT') ? ['users'] : ['users', 'bundle_prices'])
            : (getenv('TEST_COLLISION') ? ['seasonal_bundle_prices'] : []);
    }
}
final class TestConnection {
    private int $count = 0;
    public function query(string $sql): TestResult {
        return new TestResult(str_contains($sql, 'information_schema') ? 'parents' : 'database');
    }
    public function prepare(string $sql): TestResult { return new TestResult('targets'); }
    public function exec(string $sql): void {
        if (getenv('TEST_FAIL_AFTER') && ++$this->count > 2) throw new \RuntimeException('simulated failure');
        file_put_contents(getenv('TEST_LOG'), $sql . "\n;\n", FILE_APPEND);
    }
}
final class DB {
    public static function pdo(): TestConnection { return new TestConnection(); }
    public static function driver(): string { return 'mysql'; }
    public static function ident(string $name): string { return '`' . $name . '`'; }
}
PHP);
    putenv('TEST_LOG=' . $log);
    $run = static function (array $args) use ($tmp): array {
        $command = array_merge([PHP_BINARY, "$tmp/bin/migrate_additional_tables.php"], $args);
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start migration');
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), $out . $err];
    };
    $check = static function (bool $ok, string $message): void {
        if (!$ok) throw new RuntimeException($message);
    };
    [$code] = $run(['--database=wrong', '--apply']);
    $check($code !== 0 && !file_exists($log), 'Mismatched target must not execute DDL');
    putenv('TEST_COLLISION=1');
    [$code] = $run(['--database=staging', '--apply']);
    $check($code !== 0 && !file_exists($log), 'Existing target must stop before DDL');
    putenv('TEST_COLLISION');
    putenv('TEST_MISSING_PARENT=1');
    [$code] = $run(['--database=staging', '--apply']);
    $check($code !== 0 && !file_exists($log), 'Missing parent must stop before DDL');
    putenv('TEST_MISSING_PARENT');
    [$code, $out] = $run(['--database=staging']);
    $check($code === 0 && str_contains($out, 'Dry run only') && !file_exists($log), 'Dry run must not execute DDL');
    [$code] = $run(['--database=staging', '--apply']);
    $ddl = file_get_contents($log);
    $check($code === 0 && substr_count($ddl, 'CREATE TABLE ') === 6, 'Must create exactly six tables');
    $check(substr_count($ddl, 'KEY `') === 7 && !preg_match('/^\s*(ALTER|DROP|DELETE|UPDATE|INSERT)\s/im', $ddl), 'Only new tables and inline indexes may be created');
    unlink($log);
    putenv('TEST_FAIL_AFTER=1');
    [$code, $out] = $run(['--database=staging', '--apply']);
    $check($code !== 0 && str_contains($out, 'Already created:') && str_contains($out, 'not transactional'), 'Partial failure must be explicit');
    echo "Additional table migration safety tests passed\n";
} finally {
    foreach ($createdFiles as $file) if (is_file($file) && !unlink($file)) fwrite(STDERR, "Cannot remove test fixture: $file\n");
    foreach (["$tmp/database/schema", "$tmp/database", "$tmp/app/Core", "$tmp/app", "$tmp/bin", $tmp] as $dir) {
        if (is_dir($dir) && !rmdir($dir)) fwrite(STDERR, "Cannot remove test directory: $dir\n");
    }
}
