<?php
/**
 * Database — thin static PDO wrapper.
 *
 * Table names in SQL are written as {name} and expanded to the configured
 * prefix, e.g. "SELECT * FROM {users} WHERE id = ?" → "cn_users".
 * Always pass values as bound parameters; never interpolate user input.
 *
 * Helpers:
 *   DB::all($sql, $params)            → array of assoc rows
 *   DB::one($sql, $params)            → single row or null
 *   DB::value($sql, $params)          → first column of first row
 *   DB::insert('table', [...])        → new id
 *   DB::update('table', [...], 'id = ?', [$id])
 *   DB::delete('table', 'id = ?', [$id])
 */
namespace App;

use PDO;

class DB
{
    private static ?PDO $pdo = null;
    private static string $prefix = '';

    /** Open the connection from the 'db' block of config.php. */
    public static function connect(array $cfg): void
    {
        self::$prefix = $cfg['prefix'] ?? '';
        $driver = $cfg['driver'] ?? 'mysql';

        if ($driver === 'sqlite') {
            // Development/testing only — production installs use MySQL.
            self::$pdo = new PDO('sqlite:' . $cfg['name']);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
        } else {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $cfg['host'], (int)($cfg['port'] ?? 3306), $cfg['name']
            );
            self::$pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4, time_zone = '+00:00'",
            ]);
        }
        self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        self::$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }

    public static function pdo(): PDO
    {
        return self::$pdo;
    }

    /** Expand {table} placeholders to prefixed names. */
    public static function sql(string $sql): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', fn($m) => self::$prefix . $m[1], $sql);
    }

    public static function table(string $name): string
    {
        return self::$prefix . $name;
    }

    public static function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::$pdo->prepare(self::sql($sql));
        $stmt->execute(array_values($params));
        return $stmt;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = [])
    {
        $v = self::query($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            self::table($table),
            implode(', ', $cols),
            implode(', ', array_fill(0, count($cols), '?'))
        );
        $stmt = self::$pdo->prepare($sql);
        $stmt->execute(array_values($data));
        return (int)self::$pdo->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($data)));
        $stmt = self::$pdo->prepare(sprintf('UPDATE %s SET %s WHERE %s', self::table($table), $set, $where));
        $stmt->execute(array_merge(array_values($data), array_values($whereParams)));
        return $stmt->rowCount();
    }

    public static function delete(string $table, string $where, array $params = []): int
    {
        $stmt = self::$pdo->prepare(sprintf('DELETE FROM %s WHERE %s', self::table($table), $where));
        $stmt->execute(array_values($params));
        return $stmt->rowCount();
    }

    /** Build "?, ?, ?" for an IN() list. */
    public static function in(array $values): string
    {
        return implode(', ', array_fill(0, max(1, count($values)), '?'));
    }

    public static function transaction(callable $fn)
    {
        self::$pdo->beginTransaction();
        try {
            $result = $fn();
            self::$pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            self::$pdo->rollBack();
            throw $e;
        }
    }
}
