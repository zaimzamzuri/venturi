<?php
// The database: one PDO connection to MySQL or MariaDB, made on first use. Every query takes
// placeholders (? or :name) for values, never values pasted into the SQL.

declare(strict_types=1);

namespace Venturi;

use PDO;
use PDOStatement;

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            if (defined('VENTURI_CHECKS')) { // tests/run.php: never the shop's own database
                throw new \RuntimeException('A check without a database asked for one.');
            }
            self::$pdo = self::connect(DB_HOST, (int) (defined('DB_PORT') ? DB_PORT : 3306), DB_NAME, DB_USER, DB_PASS);
        }
        return self::$pdo;
    }

    public static function connect(string $host, int $port, string $name, string $user, string $pass): PDO
    {
        $dsn = str_starts_with($host, '/')
            ? "mysql:unix_socket=$host;dbname=$name;charset=utf8mb4"
            : "mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION,ERROR_FOR_DIVISION_BY_ZERO'");
        return $pdo;
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Insert a row (column => value) and return its id. */
    public static function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        self::run($sql, array_values(array_map([self::class, 'scalar'], $row)));
        return (int) self::pdo()->lastInsertId();
    }

    /** Update rows matching $where (with its own placeholders) and return how many changed. */
    public static function update(string $table, array $row, string $where, array $params = []): int
    {
        $set = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($row)));
        return self::run("UPDATE `$table` SET $set WHERE $where", array_merge(array_values(array_map([self::class, 'scalar'], $row)), $params))->rowCount();
    }

    /** Run $fn in a transaction: everything is saved, or nothing is. */
    public static function tx(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        $pdo->beginTransaction();
        try {
            $out = $fn();
            $pdo->commit();
            return $out;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private static function scalar(mixed $v): mixed
    {
        if (is_array($v)) {
            return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (is_bool($v)) {
            return $v ? 1 : 0;
        }
        return $v;
    }

    /** "?, ?, ?" for an IN (...) list of $n values. */
    public static function marks(int $n): string
    {
        return implode(',', array_fill(0, max(1, $n), '?'));
    }
}
