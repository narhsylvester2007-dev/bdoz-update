<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;

/**
 * Thin PDO wrapper. DATABASE_URL accepts the same value the Flask app used:
 *   mysql+pymysql://user:pass@host[:port]/dbname   (or mysql://...)
 *   sqlite:///path/to/file.sqlite                    (local development)
 * Timestamps are stored in UTC; use DB::now() for "current time" values.
 */
final class DB
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect((string) Env::get('DATABASE_URL', 'sqlite:///storage/dev.sqlite'));
        }
        return self::$pdo;
    }

    private static function connect(string $url): PDO
    {
        $opts = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if (str_starts_with($url, 'sqlite:')) {
            $path = preg_replace('#^sqlite:/{2,3}#', '', $url);
            if (!preg_match('#^([A-Za-z]:|/)#', (string) $path)) {
                $path = BASE_PATH . '/' . $path;
            }
            $pdo = new PDO('sqlite:' . $path, null, null, $opts);
            $pdo->exec('PRAGMA foreign_keys = ON');
            return $pdo;
        }
        $parts = parse_url(preg_replace('#^mysql\+\w+://#', 'mysql://', $url));
        if (!$parts || empty($parts['host'])) {
            throw new \RuntimeException('DATABASE_URL is not a valid MySQL or SQLite URL.');
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $parts['host'],
            $parts['port'] ?? 3306,
            ltrim($parts['path'] ?? '', '/')
        );
        $pdo = new PDO($dsn, urldecode($parts['user'] ?? ''), urldecode($parts['pass'] ?? ''), $opts);
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }

    public static function driver(): string
    {
        return (string) self::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    public static function q(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(string $sql, array $params = []): array
    {
        return self::q($sql, $params)->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::q($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function val(string $sql, array $params = []): mixed
    {
        $v = self::q($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function exec(string $sql, array $params = []): int
    {
        return self::q($sql, $params)->rowCount();
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            self::ident($table),
            implode(', ', array_map([self::class, 'ident'], $cols)),
            implode(', ', array_fill(0, count($cols), '?'))
        );
        self::q($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $set = implode(', ', array_map(fn($c) => self::ident($c) . ' = ?', array_keys($data)));
        return self::exec(
            sprintf('UPDATE %s SET %s WHERE %s', self::ident($table), $set, $where),
            array_merge(array_values($data), $params)
        );
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Quote an identifier; `key`/`value` etc. are reserved words in MySQL. */
    public static function ident(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException('Invalid identifier: ' . $name);
        }
        return '`' . $name . '`';
    }
}
