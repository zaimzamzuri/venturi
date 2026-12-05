<?php
// The backups themselves: the database dump, the zip of pictures and files, sealed copies, and
// putting either back. No library: the dump is Venturi\DbDump's (mysqldump, or the same in PHP),
// then PHP's zip and openssl.
//
// A sealed copy is AES-256-GCM in 1 MiB chunks, with a key made from the passphrase (PBKDF2-SHA256,
// 200,000 rounds). Each chunk has its own nonce and tag, and its number and whether it is the last
// are checked too, so a copy that was changed, cut short or put together in another order doesn't
// open. The first chunk holds a few facts about the copy, this server's APP_KEY among them: with the
// passphrase, a sealed copy brings everything back on a new server, saved payment keys included.

declare(strict_types=1);

namespace Pkg\Backups;

use Venturi\Db;
use Venturi\DbDump;

final class Archive
{
    public const SEALED = '.enc';
    private const MAGIC = "VTBACKUP1\n";
    private const CHUNK = 1048576;
    private const ROUNDS = 200000;
    /** Pictures that can go back into public/media (the web server sends that folder as it is). */
    private const MEDIA = '/\.(webp|jpe?g|png|gif)$/i';
    /** Files kept as they are in the zip: squeezing them again only costs time. */
    private const STORED = '/\.(webp|jpe?g|png|gif|zip|gz|mp4|mov|mp3|m4a|epub|woff2?|pdf|docx|xlsx|pptx)$/i';

    /** Where pictures live (the checks point it at a folder of their own). */
    public static ?string $media = null;

    /** What a files backup holds: [its folder in the zip => the folder here]. */
    public static function folders(): array
    {
        return ['public/media' => self::$media ?? ROOT . '/public/media', 'storage/private' => STORAGE . '/private', 'storage/packages' => STORAGE . '/packages'];
    }

    public static function dir(string $type): string
    {
        return STORAGE . '/backups/' . $type;
    }

    /** A backup's file name as it can be used here (no folders, no hidden files, our kind), or null. */
    public static function safeName(string $type, string $name): ?string
    {
        $name = basename(str_replace('\\', '/', $name));
        if (!in_array($type, ['db', 'files'], true) || $name === '' || $name[0] === '.' || strlen($name) > 120) {
            return null;
        }
        return preg_match($type === 'db' ? '/^[\w.-]+\.sql$/' : '/^[\w.-]+\.zip$/', $name) ? $name : null;
    }

    /**
     * venturi_2026-12-05_10-00-00.sql (UTC), with an optional word after the time; -2, -3... for more in the same
     * second. The number is always above every copy of that second, even one since removed and its name free
     * again, so the newest always sorts first and is never the one pruned.
     */
    public static function newName(string $type, string $word = ''): string
    {
        $base = 'venturi_' . gmdate('Y-m-d_H-i-s') . ($word !== '' ? '_' . $word : '');
        $ext = $type === 'db' ? '.sql' : '.zip';
        $top = 0;
        foreach (glob(self::dir($type) . '/' . $base . '*') ?: [] as $f) {
            if (preg_match('/^' . preg_quote($base, '/') . '(?:-\d+)?' . preg_quote($ext, '/') . '$/', basename($f))) {
                $top = max($top, self::copyNumber(basename($f)));
            }
        }
        return $top === 0 ? $base . $ext : $base . '-' . ($top + 1) . $ext;
    }

    /** When a backup was made, from its name, or null. */
    public static function timeFromName(string $name): ?int
    {
        if (preg_match('/(\d{4}-\d{2}-\d{2})_(\d{2})-(\d{2})-(\d{2})/', $name, $m)) {
            $t = strtotime("$m[1] $m[2]:$m[3]:$m[4] UTC");
            return $t ?: null;
        }
        return null;
    }

    /** The backups here, newest first: [['name', 'size', 'time', 'key' (it carries the key of the server it came from)]]. */
    public static function list(string $type): array
    {
        $out = [];
        foreach (glob(self::dir($type) . '/*') ?: [] as $f) {
            $name = basename($f);
            if (is_file($f) && self::safeName($type, $name) === $name) {
                $out[] = ['name' => $name, 'size' => (int) filesize($f), 'time' => self::timeFromName($name) ?? (int) filemtime($f), 'key' => is_file(self::keyFile($type, $name))];
            }
        }
        // Newest first; two made in the same second by their -2, -3 after the time.
        usort($out, fn($a, $b) => [$b['time'], self::copyNumber($b['name']), $b['name']] <=> [$a['time'], self::copyNumber($a['name']), $a['name']]);
        return $out;
    }

    /**
     * Which backup of its second a name is: 1 for venturi_2026-12-05_10-00-07.sql, 2 for ..._10-00-07-2.sql
     * (made in the same second), 3 for ..._10-00-07_uploaded-3.sql. Only a number after the whole
     * time and its word counts, never the seconds themselves.
     */
    public static function copyNumber(string $name): int
    {
        return preg_match('/_\d{2}-\d{2}-\d{2}(?:_[a-z-]*[a-z])?-(\d+)\.(?:sql|zip)(?:\.enc)?$/', $name, $m) ? (int) $m[1] : 1;
    }

    /** Remove a backup here (and the key kept with it). */
    public static function remove(string $type, string $name): void
    {
        @unlink(self::dir($type) . '/' . $name);
        @unlink(self::keyFile($type, $name));
    }

    // ---- The key of the server a backup came from --------------------------------------------------

    /** A short sign of an APP_KEY, written in each dump: a restore can tell whether the backup's secrets open here. */
    public static function keySign(string $key): string
    {
        return substr(hash('sha256', "venturi-backup\0" . $key), 0, 16);
    }

    /** Where a backup brought back from a sealed copy keeps its server's key (when it isn't this one's). */
    public static function keyFile(string $type, string $name): string
    {
        return self::dir($type) . '/.' . $name . '.key';
    }

    public static function keepKey(string $type, string $name, string $key): void
    {
        if (preg_match('#^[A-Za-z0-9+/=]{40,100}$#', $key)) {
            file_put_contents(self::keyFile($type, $name), $key);
            @chmod(self::keyFile($type, $name), 0600);
        }
    }

    /** The key sign a dump was written with, from its first lines ('' when it has none). */
    public static function signOf(string $file): string
    {
        $fh = @fopen($file, 'rb');
        if (!$fh) {
            return '';
        }
        for ($i = 0; $i < 6 && ($line = fgets($fh)) !== false; $i++) {
            if (preg_match('/^-- Key: ([a-f0-9]{16})\s*$/', $line, $m)) {
                fclose($fh);
                return $m[1];
            }
        }
        fclose($fh);
        return '';
    }

    // ---- The database dump -------------------------------------------------------------------------

    /** Dump the database to $file (mysqldump when the server has it, else PHP), with the backup's head lines. Throws with what went wrong. */
    public static function dumpDatabase(string $file): void
    {
        DbDump::write($file, '-- Venturi ' . VENTURI_VERSION . " database backup\n-- Made: " . gmdate('Y-m-d H:i:s') . " UTC\n-- Key: " . self::keySign((string) APP_KEY) . "\n");
    }

    /** Whether a .sql file is a database backup of a Venturi site: its stores, steps and packages tables. */
    public static function looksLikeOurs(string $file): bool
    {
        $fh = @fopen($file, 'rb');
        if (!$fh) {
            return false;
        }
        $seen = [];
        while (($line = fgets($fh)) !== false && count($seen) < 3) {
            if (preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?`(stores|steps|packages)`/i', $line, $m)) {
                $seen[strtolower($m[1])] = true;
            }
        }
        fclose($fh);
        return count($seen) === 3;
    }

    // ---- Putting the database back -----------------------------------------------------------------

    /**
     * Replace the database with the backup in $file (a .sql already checked): first a copy of the database as
     * it is now ($safety), then every table goes and the backup's come in. If the backup can't be read in, the
     * copy goes back. Returns how many statements ran.
     */
    public static function restore(string $file, string $safety): int
    {
        @set_time_limit(0);
        ignore_user_abort(true);
        self::dumpDatabase($safety);
        $pdo = Db::pdo();
        try {
            DbDump::dropAll($pdo);
            return DbDump::read($file, $pdo);
        } catch (\Throwable $e) {
            try {
                DbDump::dropAll($pdo);
                DbDump::read($safety, $pdo);
            } catch (\Throwable $e2) {
                throw new \RuntimeException('The backup could not be read in (' . $e->getMessage() . '), and putting the database back as it was failed too ('
                    . $e2->getMessage() . '). Restore ' . basename($safety) . ' from this page, or with a MySQL tool.');
            }
            throw new \RuntimeException('The backup could not be read in, so nothing changed: ' . $e->getMessage());
        } finally {
            // As Venturi connects (a dump may have changed them for its own statements).
            $pdo->exec("SET FOREIGN_KEY_CHECKS=1, time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION,ERROR_FOR_DIVISION_BY_ZERO'");
        }
    }

    // ---- Pictures and files ------------------------------------------------------------------------

    /** Zip the pictures, the files sold as digital products and uploaded packages into $file. Returns how many files. */
    public static function zipFiles(string $file): int
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException("PHP's zip extension isn't on, so pictures and files can't be backed up. Ask your host to turn on zip.");
        }
        $zip = new \ZipArchive();
        $part = $file . '.part';
        if ($zip->open($part, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("can't write $file");
        }
        $n = 0;
        foreach (self::folders() as $as => $dir) {
            $real = is_dir($dir) ? realpath($dir) : false;
            if ($real === false) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($real, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $path = $f->isFile() ? $f->getRealPath() : false;
                if ($path === false || !str_starts_with($path, $real . DIRECTORY_SEPARATOR)) {
                    continue; // a folder, or a link that leads out
                }
                $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($real) + 1));
                if (preg_match('#(^|/)\.#', $rel)) {
                    continue; // hidden files and work files
                }
                $entry = $as . '/' . $rel;
                $zip->addFile($path, $entry);
                if (preg_match(self::STORED, $rel)) {
                    $zip->setCompressionName($entry, \ZipArchive::CM_STORE);
                }
                $n++;
            }
        }
        $zip->addFromString('venturi-backup.json', (string) json_encode(['venturi' => VENTURI_VERSION, 'made' => gmdate('c'), 'files' => $n, 'folders' => array_keys(self::folders())], JSON_UNESCAPED_SLASHES));
        if (!$zip->close() || !is_file($part)) {
            @unlink($part);
            throw new \RuntimeException("the zip couldn't be written (is the disk full?)");
        }
        rename($part, $file);
        return $n;
    }

    /** Whether a zip is a files backup of a Venturi site. */
    public static function isFilesBackup(string $file): bool
    {
        if (!class_exists('ZipArchive')) {
            return false;
        }
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
            return false;
        }
        $ok = $zip->locateName('venturi-backup.json') !== false;
        $zip->close();
        return $ok;
    }

    /**
     * Put the files of a files backup back where they were (files here with the same name are replaced; others
     * stay). Only into the backup's folders, only pictures into public/media. Returns [put back, left out].
     */
    public static function restoreFiles(string $file): array
    {
        @set_time_limit(0);
        ignore_user_abort(true);
        if (!self::isFilesBackup($file)) {
            throw new \RuntimeException("This zip isn't a files backup of a Venturi site.");
        }
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::RDONLY);
        $done = 0;
        $left = 0;
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if ($name === 'venturi-backup.json' || str_ends_with($name, '/')) {
                    continue;
                }
                $to = self::target($name);
                if ($to === null) {
                    $left++;
                    continue;
                }
                if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0775, true)) {
                    throw new \RuntimeException("can't write to " . dirname($name));
                }
                $in = $zip->getStream($name);
                $tmp = dirname($to) . '/.' . basename($to) . '.part';
                $out = $in ? fopen($tmp, 'wb') : false;
                if (!$in || !$out) {
                    throw new \RuntimeException("can't put back $name");
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
                rename($tmp, $to);
                $done++;
            }
        } finally {
            $zip->close();
        }
        return [$done, $left];
    }

    /** Where a file of a files backup goes here, or null when it doesn't belong (path tricks, a script among pictures). */
    public static function target(string $name): ?string
    {
        if ($name === '' || strlen($name) > 400 || str_contains($name, '\\') || str_contains($name, "\0") || str_contains($name, ':')) {
            return null;
        }
        foreach (explode('/', $name) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..' || $seg[0] === '.') {
                return null;
            }
        }
        foreach (self::folders() as $as => $dir) {
            if (str_starts_with($name, $as . '/')) {
                $rel = substr($name, strlen($as) + 1);
                if ($as === 'public/media' && !preg_match(self::MEDIA, $rel)) {
                    return null;
                }
                return $dir . '/' . $rel;
            }
        }
        return null;
    }

    // ---- Sealing a copy with a passphrase ----------------------------------------------------------

    /** Seal $from into $to. $facts (the server's key, the version...) travel sealed in the first chunk. */
    public static function seal(string $from, string $to, string $passphrase, array $facts = []): void
    {
        $in = fopen($from, 'rb');
        $out = fopen($to, 'wb');
        if (!$in || !$out) {
            throw new \RuntimeException("can't seal $from");
        }
        $salt = random_bytes(16);
        $key = hash_pbkdf2('sha256', $passphrase, $salt, self::ROUNDS, 32, true);
        fwrite($out, self::MAGIC . $salt);
        $put = function (string $plain, int $i, int $last) use ($out, $key, $salt) {
            $nonce = random_bytes(12);
            $tag = '';
            $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, self::MAGIC . $salt . pack('NC', $i, $last), 16);
            if ($ct === false) {
                throw new \RuntimeException('openssl could not seal the copy');
            }
            fwrite($out, pack('NC', strlen($ct), $last) . $nonce . $tag . $ct);
        };
        try {
            $put((string) json_encode($facts + ['venturi' => VENTURI_VERSION, 'name' => basename($from)], JSON_UNESCAPED_SLASHES), 0, 0);
            $i = 1;
            $cur = (string) fread($in, self::CHUNK);
            while (true) {
                $next = feof($in) ? '' : (string) fread($in, self::CHUNK);
                $last = $next === '' ? 1 : 0;
                $put($cur, $i, $last);
                if ($last) {
                    break;
                }
                $cur = $next;
                $i++;
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** Open a sealed copy into $to. Returns the facts sealed with it. Throws when the passphrase is wrong or the copy was changed. */
    public static function open(string $from, string $to, string $passphrase): array
    {
        $in = fopen($from, 'rb');
        if (!$in) {
            throw new \RuntimeException("can't read $from");
        }
        $head = (string) fread($in, strlen(self::MAGIC) + 16);
        if (strlen($head) !== strlen(self::MAGIC) + 16 || !str_starts_with($head, self::MAGIC)) {
            fclose($in);
            throw new \RuntimeException("This file isn't a sealed Venturi backup.");
        }
        $salt = substr($head, strlen(self::MAGIC));
        $key = hash_pbkdf2('sha256', $passphrase, $salt, self::ROUNDS, 32, true);
        $out = fopen($to, 'wb');
        $facts = [];
        try {
            for ($i = 0, $done = false; !$done; $i++) {
                $h = (string) fread($in, 5 + 12 + 16);
                if (strlen($h) < 33) {
                    throw new \RuntimeException('This copy is cut short: it may not have finished uploading.');
                }
                ['n' => $len, 'last' => $last] = unpack('Nn/Clast', substr($h, 0, 5));
                if ($len > self::CHUNK + 16 || ($i === 0 && $last === 1)) {
                    throw new \RuntimeException('This copy is damaged.');
                }
                $ct = $len > 0 ? (string) fread($in, $len) : '';
                if (strlen($ct) !== $len) {
                    throw new \RuntimeException('This copy is cut short: it may not have finished uploading.');
                }
                $pt = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($h, 5, 12), substr($h, 17, 16), self::MAGIC . $salt . pack('NC', $i, $last));
                if ($pt === false) {
                    throw new \RuntimeException($i === 0 ? "The passphrase doesn't open this copy." : 'This copy was changed or is damaged.');
                }
                if ($i === 0) {
                    $facts = (array) json_decode($pt, true);
                } else {
                    fwrite($out, $pt);
                }
                $done = $last === 1;
            }
            if (fread($in, 1) !== '') {
                throw new \RuntimeException('This copy was changed or is damaged.');
            }
        } catch (\Throwable $e) {
            fclose($out);
            @unlink($to);
            throw $e;
        } finally {
            fclose($in);
        }
        fclose($out);
        return $facts;
    }

    public static function isSealed(string $file): bool
    {
        $fh = @fopen($file, 'rb');
        if (!$fh) {
            return false;
        }
        $head = (string) fread($fh, strlen(self::MAGIC));
        fclose($fh);
        return $head === self::MAGIC;
    }
}
