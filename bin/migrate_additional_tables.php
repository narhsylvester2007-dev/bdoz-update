<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$database = null;
$apply = false;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--database=') && $database === null) {
        $database = substr($arg, strlen('--database='));
    } elseif ($arg === '--apply' && !$apply) {
        $apply = true;
    } else {
        fwrite(STDERR, "Usage: php bin/migrate_additional_tables.php --database=DATABASE_NAME [--apply]\n");
        exit(1);
    }
}
if ($database === null || $database === '') {
    fwrite(STDERR, "Specify the exact target with --database=DATABASE_NAME. Omit --apply for a dry run.\n");
    exit(1);
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Core/Env.php';
require BASE_PATH . '/app/Core/DB.php';

use App\Core\DB;
use App\Core\Env;

$expected = [
    'phone_lookup_hits', 'phone_lookup_cache', 'api_order_hits',
    'seasonal_bundle_prices', 'ussd_order_quotes', 'seasonal_music_tracks',
];
$files = ['35_auth_patch.sql', '36_api_order_limits.sql', '40_seasonal_pricing.sql', '41_seasonal_music.sql'];
$tables = [];
$indexes = [];

try {
    foreach ($files as $file) {
        $path = BASE_PATH . '/database/schema/' . $file;
        $sql = file_get_contents($path);
        if ($sql === false) throw new RuntimeException("Cannot read schema file: $file");
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement === '') continue;
            if (preg_match('/^CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+([a-z_][a-z0-9_]*)\s*\(/i', $statement, $match)) {
                $name = strtolower($match[1]);
                if (!in_array($name, $expected, true) || isset($tables[$name])) {
                    throw new RuntimeException("Unexpected or duplicate table in $file: $name");
                }
                $tables[$name] = preg_replace('/^CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+/i', 'CREATE TABLE ', $statement, 1);
            } elseif (preg_match('/^CREATE\s+(UNIQUE\s+)?INDEX\s+IF\s+NOT\s+EXISTS\s+([a-z_][a-z0-9_]*)\s+ON\s+([a-z_][a-z0-9_]*)\s*\(([a-z0-9_,`\s]+)\)$/i', $statement, $match)) {
                $name = strtolower($match[3]);
                if (!in_array($name, $expected, true)) throw new RuntimeException("Unexpected index target in $file: $name");
                $indexes[$name][] = (!empty($match[1]) ? 'UNIQUE ' : '') . 'KEY ' . DB::ident($match[2]) . ' (' . $match[4] . ')';
            } else {
                throw new RuntimeException("Unexpected schema statement in $file");
            }
        }
    }
    $actual = array_keys($tables);
    sort($actual);
    $required = $expected;
    sort($required);
    if ($actual !== $required) throw new RuntimeException('Schema files do not contain exactly the expected tables');
    foreach ($indexes as $name => $tableIndexes) {
        $tables[$name] = preg_replace('/\)\s*$/', ",\n    " . implode(",\n    ", $tableIndexes) . "\n)", $tables[$name], 1, $count);
        if ($count !== 1) throw new RuntimeException("Invalid CREATE TABLE statement for $name");
    }

    Env::load(BASE_PATH . '/.env');
    if (!Env::get('DATABASE_URL')) throw new RuntimeException('DATABASE_URL must be configured explicitly');
    $pdo = DB::pdo();
    if (DB::driver() !== 'mysql') throw new RuntimeException('This migration requires MySQL or MariaDB');
    $selected = $pdo->query('SELECT DATABASE()')->fetchColumn();
    if (!is_string($selected) || $selected !== $database) {
        throw new RuntimeException('Selected database does not match --database; no tables were changed');
    }
    $placeholders = implode(', ', array_fill(0, count($expected), '?'));
    $query = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($placeholders)");
    $query->execute($expected);
    $existing = $query->fetchAll(PDO::FETCH_COLUMN);
    if ($existing) {
        throw new RuntimeException('These target tables already exist and require review: ' . implode(', ', $existing));
    }
    $parents = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('users', 'bundle_prices') AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    if (count($parents) !== 2) throw new RuntimeException('Existing users and bundle_prices tables are required');

    echo "Target database: $selected\n";
    echo "Tables to create: " . implode(', ', array_keys($tables)) . "\n";
    if (!$apply) {
        echo "Dry run only. No tables were changed.\n";
        exit(0);
    }

    $created = [];
    foreach ($tables as $name => $statement) {
        $pdo->exec($statement);
        $created[] = $name;
        echo "Created $name\n";
    }
    echo "Done. Existing tables and records were not modified.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Migration stopped: " . $e->getMessage() . "\n");
    if (!empty($created)) {
        fwrite(STDERR, "Already created: " . implode(', ', $created) . ". MySQL/MariaDB DDL is not transactional; review before retrying.\n");
    }
    exit(1);
}
