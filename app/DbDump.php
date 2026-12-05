<?php
// The whole database to a .sql file and back: with mysqldump (or mariadb-dump) when the server has
// it, else the same in PHP over Venturi's own connection (some hosts have neither the program nor
// exec). Reading back understands quotes, comments and DELIMITER lines the way the mysql program
// does. Used by the Backups module and `php venturi backup`.

declare(strict_types=1);

namespace Venturi;

use PDO;

final class DbDump
{
    /** Write the database Venturi is connected to into $file, after $head (comment lines). Throws with what went wrong. */
    public static function write(string $file, string $head = ''): void
    {
        $dumpError = 'the server has no mysqldump';
        $db = (string) (Db::value('SELECT DATABASE()') ?: DB_NAME);
        if (self::canRun('exec')) {
            // The connection goes in a private options file, not on the command line: a password with a space
            // or a symbol can't break the command there, and other users can't read it in the process list.
            $opt = fn($v) => '"' . addcslashes((string) $v, "\\\"") . '"';
            $options = (string) tempnam(sys_get_temp_dir(), 'vtdb');
            @chmod($options, 0600);
            file_put_contents($options, "[client]\n" . (str_starts_with((string) DB_HOST, '/') ? 'socket=' . $opt(DB_HOST) : 'host=' . $opt(DB_HOST) . "\nport=" . (int) (defined('DB_PORT') ? DB_PORT : 3306))
                . "\nuser=" . $opt(DB_USER) . "\npassword=" . $opt(DB_PASS) . "\n");
            $raw = $file . '.raw';
            $err = $options . '.err';
            $code = 1;
            foreach (['mysqldump', 'mariadb-dump'] as $tool) {
                $code = 1;
                $lines = [];
                exec($tool . ' --defaults-extra-file=' . escapeshellarg($options) . ' --single-transaction --routines --no-tablespaces --hex-blob --default-character-set=utf8mb4'
                    . ' --result-file=' . escapeshellarg($raw) . ' ' . escapeshellarg($db) . ' 2>' . escapeshellarg($err), $lines, $code);
                if ($code === 0 && is_file($raw) && filesize($raw) > 0) {
                    break;
                }
                $said = trim((string) @file_get_contents($err));
                if ($code !== 127 && !preg_match('/not (found|recognized)/i', $said)) {
                    $dumpError = $said !== '' ? $tool . ': ' . $said : $tool . ' failed';
                    break;
                }
            }
            @unlink($options);
            @unlink($err);
            if ($code === 0 && is_file($raw) && filesize($raw) > 0) {
                self::portableCopy($raw, $file, $head);
                @unlink($raw);
                return;
            }
            @unlink($raw);
        }
        try {
            self::inPhp($file, $head);
        } catch (\Throwable $e) {
            @unlink($file);
            throw new \RuntimeException('The database could not be saved (' . $dumpError . '; in PHP: ' . $e->getMessage() . ').');
        }
    }

    /** The same in PHP: every table's structure and rows, streamed so it stays light on memory. */
    public static function inPhp(string $file, string $head = ''): void
    {
        $pdo = Db::pdo();
        $fh = fopen($file, 'wb');
        if (!$fh) {
            throw new \RuntimeException("can't write $file");
        }
        fwrite($fh, $head . "-- Written by Venturi in PHP\n\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");
        $buffered = defined('\Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $tables = array_map(fn($r) => (string) $r[0], $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM));
        foreach ($tables as $table) {
            $q = '`' . str_replace('`', '``', $table) . '`';
            $create = $pdo->query("SHOW CREATE TABLE $q")->fetch(PDO::FETCH_NUM)[1] ?? null;
            if (!$create) {
                continue;
            }
            fwrite($fh, "DROP TABLE IF EXISTS $q;\n" . self::portable((string) $create) . ";\n\n");
            $cols = '(`' . implode('`, `', array_map(fn($c) => str_replace('`', '``', (string) $c), $pdo->query("SHOW COLUMNS FROM $q")->fetchAll(PDO::FETCH_COLUMN))) . '`)';
            // Rows a few hundred at a time: quicker to read back than one statement per row.
            $pdo->setAttribute($buffered, false);
            try {
                $batch = [];
                $size = 0;
                foreach ($pdo->query("SELECT * FROM $q", PDO::FETCH_NUM) as $row) {
                    $v = '(' . implode(', ', array_map(fn($x) => $x === null ? 'NULL' : (is_int($x) ? (string) $x : $pdo->quote((string) $x)), $row)) . ')';
                    $batch[] = $v;
                    $size += strlen($v);
                    if (count($batch) >= 200 || $size > 512000) {
                        fwrite($fh, "INSERT INTO $q $cols VALUES\n" . implode(",\n", $batch) . ";\n");
                        $batch = [];
                        $size = 0;
                    }
                }
                if ($batch) {
                    fwrite($fh, "INSERT INTO $q $cols VALUES\n" . implode(",\n", $batch) . ";\n");
                }
            } finally {
                $pdo->setAttribute($buffered, true);
            }
            fwrite($fh, "\n");
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);
        if (filesize($file) < 64) {
            throw new \RuntimeException('the dump came out empty');
        }
    }

    /** MySQL 8's own collations as ones every MySQL and MariaDB knows, so a dump goes back anywhere. */
    public static function portable(string $sql): string
    {
        return (string) preg_replace('/utf8mb4_0900_\w+/', 'utf8mb4_unicode_ci', strtr($sql, ['utf8mb4_0900_as_cs' => 'utf8mb4_bin', 'utf8mb4_0900_bin' => 'utf8mb4_bin']));
    }

    private static function portableCopy(string $from, string $to, string $head): void
    {
        $in = fopen($from, 'rb');
        $out = fopen($to, 'wb');
        if (!$in || !$out) {
            throw new \RuntimeException("can't write $to");
        }
        fwrite($out, $head);
        while (($line = fgets($in)) !== false) {
            fwrite($out, self::portable($line));
        }
        fclose($in);
        fclose($out);
    }

    /** Remove every table and view of the database Venturi is connected to. */
    public static function dropAll(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$name, $type]) {
            $pdo->exec(($type === 'VIEW' ? 'DROP VIEW IF EXISTS `' : 'DROP TABLE IF EXISTS `') . str_replace('`', '``', (string) $name) . '`');
        }
    }

    /**
     * Run the statements of a .sql file one by one, the way the mysql program reads them: quotes, comments and
     * DELIMITER lines are understood, so a ; inside a text or a comment doesn't end a statement. MySQL's
     * /*! ... *\/ parts are sent, other comments aren't. Returns how many ran.
     */
    public static function read(string $file, PDO $pdo): int
    {
        $fh = fopen($file, 'rb');
        if (!$fh) {
            throw new \RuntimeException("can't read $file");
        }
        $delim = ';';
        $sql = '';
        $real = false; // the statement has more than spaces and comments
        $state = '';   // '' | ' | " | ` | * (a comment) | ! (a /*! part)
        $count = 0;
        $run = function () use (&$sql, &$real, &$count, $pdo) {
            if ($real) {
                try {
                    $pdo->exec($sql);
                } catch (\PDOException $e) {
                    throw new \RuntimeException($e->getMessage() . ' in: ' . mb_strimwidth(trim($sql), 0, 160, '…'));
                }
                $count++;
            }
            $sql = '';
            $real = false;
        };
        while (($line = fgets($fh)) !== false) {
            if ($state === '' && !$real && preg_match('/^\s*DELIMITER\s+(\S+)/i', $line, $m)) {
                $delim = $m[1];
                $sql = '';
                continue;
            }
            $n = strlen($line);
            $i = 0;
            while ($i < $n) {
                if ($state === '') {
                    $j = $i + strcspn($line, "'\"`-#/" . $delim[0], $i);
                    if ($j > $i) {
                        $part = substr($line, $i, $j - $i);
                        $sql .= $part;
                        $real = $real || trim($part) !== '';
                        $i = $j;
                        continue;
                    }
                    if (substr_compare($line, $delim, $i, strlen($delim)) === 0) {
                        $run();
                        $i += strlen($delim);
                        continue;
                    }
                    $c = $line[$i];
                    if ($c === "'" || $c === '"' || $c === '`') {
                        $state = $c;
                        $sql .= $c;
                        $real = true;
                        $i++;
                    } elseif ($c === '#' || ($c === '-' && substr($line, $i, 2) === '--' && ($i + 2 >= $n || ctype_space($line[$i + 2])))) {
                        $sql .= "\n";
                        $i = $n;
                    } elseif ($c === '/' && substr($line, $i, 3) === '/*!') {
                        $state = '!';
                        $sql .= '/*!';
                        $real = true;
                        $i += 3;
                    } elseif ($c === '/' && substr($line, $i, 2) === '/*') {
                        $state = '*';
                        $i += 2;
                    } else {
                        $sql .= $c;
                        $real = true;
                        $i++;
                    }
                    continue;
                }
                if ($state === '*' || $state === '!') {
                    $j = strpos($line, '*/', $i);
                    if ($j === false) {
                        if ($state === '!') {
                            $sql .= substr($line, $i);
                        }
                        $i = $n;
                    } else {
                        if ($state === '!') {
                            $sql .= substr($line, $i, $j + 2 - $i);
                        }
                        $i = $j + 2;
                        $state = '';
                    }
                    continue;
                }
                // Inside a quoted text or name: up to its closing quote, past backslash escapes.
                $j = $i + strcspn($line, $state === '`' ? '`' : $state . '\\', $i);
                $sql .= substr($line, $i, $j - $i);
                if ($j >= $n) {
                    $i = $n;
                } elseif ($line[$j] === '\\') {
                    $sql .= substr($line, $j, 2);
                    $i = $j + 2;
                } else {
                    $sql .= $state;
                    $i = $j + 1;
                    $state = '';
                }
            }
        }
        fclose($fh);
        if ($state === '\'' || $state === '"' || $state === '`') {
            throw new \RuntimeException('the file ends inside a quoted text: it may be cut short');
        }
        if (trim($sql) !== '') {
            $run();
        }
        return $count;
    }

    /** True when PHP may call $fn (it exists and isn't in disable_functions). */
    public static function canRun(string $fn): bool
    {
        if (!function_exists($fn)) {
            return false;
        }
        $off = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
        return !in_array(strtolower($fn), $off, true);
    }
}
