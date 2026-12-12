<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DB;
use App\Core\Env;
use PDO;

final class DbBackup
{
    private const NAME = '/\Abackup_\d{8}T\d{6}Z_[0-9a-f]{12}\.sql\.gz\z/D';

    public static function directory(): string
    {
        $path = trim((string) Env::get('DB_BACKUP_DIR', ''));
        if ($path === '' || !preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~', $path)) {
            throw new \RuntimeException('DB_BACKUP_DIR must be an absolute private directory.');
        }
        $parent = realpath(dirname($path));
        if ($parent === false || basename($path) === '.' || basename($path) === '..') {
            throw new \RuntimeException('Backup directory parent must exist.');
        }
        $dir = is_dir($path) ? realpath($path) : $parent . DIRECTORY_SEPARATOR . basename($path);
        if ($dir === false || is_link($path)) { throw new \RuntimeException('Invalid backup directory.'); }
        $normalize = static fn(string $s): string => strtolower(rtrim(str_replace('\\', '/', $s), '/'));
        $d = $normalize($dir);
        $home = getenv('HOME') ?: getenv('USERPROFILE') ?: '';
        $protected = [BASE_PATH];
        if ($home !== '') { $protected[] = $home . '/public_html'; }
        if ($d === '' || preg_match('/^[a-z]:$/', $d) || ($home !== '' && $d === $normalize($home))) {
            throw new \RuntimeException('Backup directory must be dedicated and private.');
        }
        foreach ($protected as $root) {
            $r = $normalize(realpath($root) ?: $root);
            if ($d === $r || str_starts_with($d . '/', $r . '/') || str_starts_with($r . '/', $d . '/')) {
                throw new \RuntimeException('Backup directory must be outside the application and public_html.');
            }
        }
        return $dir;
    }

    public static function listing(): array
    {
        $dir = self::directory();
        if (!is_dir($dir)) { return []; }
        $result = [];
        foreach (new \DirectoryIterator($dir) as $entry) {
            $name = $entry->getFilename();
            if (!preg_match(self::NAME, $name) || $entry->isLink() || !$entry->isFile()) { continue; }
            $time = $entry->getMTime();
            $result[] = ['filename' => $name, 'size_mb' => round($entry->getSize() / 1048576, 2), 'created_at' => gmdate('Y-m-d H:i', $time) . ' UTC', 'timestamp' => $time];
        }
        usort($result, static fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);
        return $result;
    }

    public static function open(string $name)
    {
        if (!preg_match(self::NAME, $name)) { return false; }
        $path = self::directory() . DIRECTORY_SEPARATOR . $name;
        if (is_link($path) || !is_file($path)) { return false; }
        $handle = @fopen($path, 'rb');
        if (!$handle) { throw new \RuntimeException('Cannot open backup.'); }
        $stat = fstat($handle);
        $lstat = lstat($path);
        if (!$stat || !$lstat || ($stat['mode'] & 0170000) !== 0100000 || $stat['ino'] !== $lstat['ino'] || $stat['dev'] !== $lstat['dev']) {
            fclose($handle); return false;
        }
        return $handle;
    }

    public static function create(): string
    {
        $dir = self::directory();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) { throw new \RuntimeException('Cannot create backup directory.'); }
        @chmod($dir, 0700);
        $lockPath = $dir . DIRECTORY_SEPARATOR . '.backup.lock';
        if (is_link($lockPath)) { throw new \RuntimeException('Invalid lock file.'); }
        $lock = fopen($lockPath, 'c+b');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { throw new \RuntimeException('Another backup is already running.'); }
        $name = 'backup_' . gmdate('Ymd\THis\Z') . '_' . bin2hex(random_bytes(6)) . '.sql.gz';
        $staging = $dir . DIRECTORY_SEPARATOR . '.backup-' . bin2hex(random_bytes(12));
        try {
            $out = gzopen($staging, 'wb9');
            if (!$out) { throw new \RuntimeException('Cannot create backup.'); }
            try {
                if (!self::mysqlDump($out)) { self::pdoDump($out); }
            } finally { gzclose($out); }
            @chmod($staging, 0600);
            if (!rename($staging, $dir . DIRECTORY_SEPARATOR . $name)) { throw new \RuntimeException('Cannot publish backup.'); }
            foreach (self::listing() as $old) {
                if ($old['timestamp'] < time() - 30 * 86400) { @unlink($dir . DIRECTORY_SEPARATOR . $old['filename']); }
            }
            return $name;
        } finally {
            if (is_file($staging)) { @unlink($staging); }
            flock($lock, LOCK_UN); fclose($lock);
        }
    }

    private static function mysqlDump($out): bool
    {
        if (DB::driver() !== 'mysql' || !function_exists('proc_open')) { return false; }
        $url = preg_replace('~^mysql\+\w+://~', 'mysql://', (string) Env::get('DATABASE_URL', ''));
        $cfg = parse_url($url);
        if (!$cfg || empty($cfg['host']) || empty($cfg['user']) || empty($cfg['path']) || isset($cfg['query']) || isset($cfg['fragment'])) { return false; }
        $program = null;
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $part) {
            foreach (['mysqldump', 'mysqldump.exe'] as $candidate) {
                if (is_file($part . DIRECTORY_SEPARATOR . $candidate)) { $program = $part . DIRECTORY_SEPARATOR . $candidate; break 2; }
            }
        }
        if ($program === null) { return false; }
        $cmd = [$program, '--single-transaction', '--quick', '--default-character-set=utf8mb4', '--routines', '--triggers', '--events', '--host=' . $cfg['host'], '--port=' . ($cfg['port'] ?? 3306), '--user=' . rawurldecode($cfg['user']), '--', rawurldecode(ltrim($cfg['path'], '/'))];
        $env = getenv(); $env['MYSQL_PWD'] = rawurldecode($cfg['pass'] ?? '');
        $pipes = [];
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', 'php://stderr', 'w']], $pipes, null, $env, ['bypass_shell' => true]);
        if (!is_resource($proc)) { throw new \RuntimeException('Cannot start mysqldump.'); }
        fclose($pipes[0]); $bytes = 0;
        while (!feof($pipes[1])) { $chunk = fread($pipes[1], 65536); if ($chunk === false) { break; } $bytes += strlen($chunk); if ($chunk !== '' && gzwrite($out, $chunk) !== strlen($chunk)) { throw new \RuntimeException('Backup write failed.'); } }
        fclose($pipes[1]);
        if (proc_close($proc) !== 0 || !$bytes) { throw new \RuntimeException('mysqldump failed.'); }
        return true;
    }

    private static function pdoDump($out): void
    {
        $pdo = DB::pdo(); $sqlite = DB::driver() === 'sqlite';
        $write = static function (string $s) use ($out): void { if (gzwrite($out, $s) !== strlen($s)) { throw new \RuntimeException('Backup write failed.'); } };
        $pdo->beginTransaction();
        try {
            if ($sqlite) {
                $objects = $pdo->query("SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 0 ELSE 1 END, name")->fetchAll(PDO::FETCH_ASSOC);
                $tables = array_values(array_filter($objects, static fn($x) => $x['type'] === 'table'));
            } else {
                $tables = [];
                foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $row) {
                    if ($row[1] !== 'BASE TABLE') { continue; }
                    $table = (string) $row[0];
                    $schema = $pdo->query('SHOW CREATE TABLE ' . DB::ident($table))->fetch(PDO::FETCH_NUM);
                    $tables[] = ['name' => $table, 'sql' => $schema[1]];
                }
                $objects = [];
            }
            $write("-- BDOZ PDO backup, UTC " . gmdate('c') . "\n" . ($sqlite ? "PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n" : "SET FOREIGN_KEY_CHECKS=0;\n"));
            foreach ($tables as $table) {
                $name = $table['name']; $quoted = DB::ident($name);
                $write('DROP TABLE IF EXISTS ' . $quoted . ";\n" . $table['sql'] . ";\n");
                $rows = $pdo->query('SELECT * FROM ' . $quoted);
                while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                    $columns = implode(',', array_map([DB::class, 'ident'], array_keys($row)));
                    $values = implode(',', array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row)));
                    $write('INSERT INTO ' . $quoted . ' (' . $columns . ') VALUES (' . $values . ");\n");
                }
            }
            foreach ($objects as $object) { if ($object['type'] !== 'table') { $write($object['sql'] . ";\n"); } }
            $write($sqlite ? "COMMIT;\nPRAGMA foreign_keys=ON;\n" : "SET FOREIGN_KEY_CHECKS=1;\n");
            $pdo->commit();
        } catch (\Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    }
}
