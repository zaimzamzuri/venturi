<?php
// Backups: the database every day (or week), pictures and files too, kept on this server and, when
// you set it up, copied to S3-compatible storage or an SFTP server, sealed with your passphrase.
// Restore any of them from Studio, with a copy of the database as it is now saved first, so a
// restore can be undone. A sealed copy carries this server's key, so on a new server it brings
// back everything, saved payment keys included.
//
// Backups live in storage/backups/db and storage/backups/files (the web server never sends that
// folder). Archive makes and reads them; Offsite keeps the copies elsewhere.

declare(strict_types=1);

namespace Pkg\Backups;

require_once __DIR__ . '/Archive.php';
require_once __DIR__ . '/Offsite.php';

use Venturi\Auth;
use Venturi\Core;
use Venturi\Db;
use Venturi\Hooks;
use Venturi\Log;
use Venturi\Mailer;
use Venturi\Migrator;
use Venturi\Packages;
use Venturi\Publisher;
use Venturi\Settings;
use Venturi\Throttle;

final class Module extends \Venturi\Module
{
    private const TYPES = ['db' => 'Database', 'files' => 'Pictures and files'];
    /** The file holding APP_KEY (the checks point it at a copy). */
    public static string $configFile = ROOT . '/config.php';

    public function fields(): array
    {
        return [
            ['key' => 'schedule', 'label' => 'Back up on its own', 'type' => 'select', 'default' => 'daily',
                'options' => ['daily' => 'Every day', 'weekly' => 'Every week', 'off' => 'Only when I press Back up now'],
                'help' => 'Your orders, customers, pages, products and settings. Made by the worker, once a day at most.'],
            ['key' => 'files', 'label' => 'Pictures and files', 'type' => 'select', 'default' => 'weekly',
                'options' => ['weekly' => 'Back them up once a week', 'daily' => 'Back them up with every backup', 'off' => 'Don\'t back them up'],
                'help' => 'Your pictures, the files you sell and the packages you uploaded. They can be big: once a week is plenty for most shops.'],
            ['key' => 'keep', 'label' => 'Database backups kept here', 'type' => 'select', 'default' => '14',
                'options' => ['3' => 'The newest 3', '7' => 'The newest 7', '14' => 'The newest 14', '30' => 'The newest 30', '60' => 'The newest 60']],
            ['key' => 'keep_files', 'label' => 'Picture and file backups kept here', 'type' => 'select', 'default' => '3',
                'options' => ['1' => 'The newest 1', '2' => 'The newest 2', '3' => 'The newest 3', '5' => 'The newest 5', '10' => 'The newest 10']],
            ['key' => 'passphrase', 'label' => 'Passphrase for copies', 'type' => 'secret',
                'help' => 'Copies sent off-site, and sealed downloads, are locked with it (AES-256): the storage company can\'t read your orders or customers. Keep it somewhere safe, like a password manager: a sealed copy can\'t be opened without it.'],
            ['key' => 'offsite', 'label' => 'Off-site copies', 'type' => 'select', 'default' => '',
                'options' => ['' => 'Off: backups stay on this server', 's3' => 'S3-compatible storage (Amazon S3, Cloudflare R2, Backblaze B2, Wasabi...)', 'sftp' => 'An SFTP server'],
                'help' => 'A copy of each backup somewhere else, so losing this server doesn\'t lose your backups.'],
            ['key' => 's3_endpoint', 'label' => 'Storage address (optional)', 'type' => 'text', 'when' => 'offsite=s3', 'placeholder' => 'https://<account>.r2.cloudflarestorage.com',
                'help' => 'Empty for Amazon S3. Cloudflare R2, Backblaze B2, Wasabi and others show theirs next to the bucket.'],
            ['key' => 's3_region', 'label' => 'Region (optional)', 'type' => 'text', 'when' => 'offsite=s3', 'placeholder' => 'ap-southeast-1',
                'help' => 'The bucket\'s region, like ap-southeast-1. Empty: us-east-1. Cloudflare R2: auto.'],
            ['key' => 's3_bucket', 'label' => 'Bucket', 'type' => 'text', 'when' => 'offsite=s3', 'placeholder' => 'myshop-backups'],
            ['key' => 's3_folder', 'label' => 'Folder in the bucket (optional)', 'type' => 'text', 'when' => 'offsite=s3', 'default' => 'venturi-backups'],
            ['key' => 's3_key', 'label' => 'Access key ID', 'type' => 'text', 'when' => 'offsite=s3',
                'help' => 'Make a key that can only read, write, list and delete in this bucket.'],
            ['key' => 's3_secret', 'label' => 'Secret access key', 'type' => 'secret', 'when' => 'offsite=s3'],
            ['key' => 'sftp_host', 'label' => 'SFTP server', 'type' => 'text', 'when' => 'offsite=sftp', 'placeholder' => 'backup.example.com'],
            ['key' => 'sftp_port', 'label' => 'Port', 'type' => 'text', 'when' => 'offsite=sftp', 'default' => '22'],
            ['key' => 'sftp_user', 'label' => 'User name', 'type' => 'text', 'when' => 'offsite=sftp'],
            ['key' => 'sftp_password', 'label' => 'Password (optional)', 'type' => 'secret', 'when' => 'offsite=sftp', 'help' => 'Or a private key below.'],
            ['key' => 'sftp_key', 'label' => 'Private key (optional)', 'type' => 'secret', 'multiline' => true, 'when' => 'offsite=sftp', 'placeholder' => "-----BEGIN OPENSSH PRIVATE KEY-----\n...",
                'help' => 'A key without a passphrase of its own, whose public half is in the server\'s authorized_keys for this user.'],
            ['key' => 'sftp_fingerprint', 'label' => 'Server\'s host key fingerprint (optional)', 'type' => 'text', 'when' => 'offsite=sftp', 'placeholder' => 'SHA256:...',
                'help' => 'With it, copies only go to this exact server. On the server: ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub'],
            ['key' => 'sftp_folder', 'label' => 'Folder (optional)', 'type' => 'text', 'when' => 'offsite=sftp', 'default' => 'venturi-backups',
                'help' => 'In the user\'s home folder, or a full path starting with /.'],
            ['key' => 'offsite_keep', 'label' => 'Database copies kept there', 'type' => 'select', 'default' => '30', 'when' => 'offsite',
                'options' => ['7' => 'The newest 7', '14' => 'The newest 14', '30' => 'The newest 30', '90' => 'The newest 90', '365' => 'The newest 365']],
            ['key' => 'offsite_keep_files', 'label' => 'Picture and file copies kept there', 'type' => 'select', 'default' => '8', 'when' => 'offsite',
                'options' => ['2' => 'The newest 2', '4' => 'The newest 4', '8' => 'The newest 8', '12' => 'The newest 12', '52' => 'The newest 52']],
        ];
    }

    public function ready(): ?string
    {
        $o = $this->offsite();
        return $o->kind() !== '' ? $o->problem() : null;
    }

    public function boot(): void
    {
        $admin = ['auth', 'role:admin'];
        $owner = ['auth', 'role:owner'];
        $this->post('/studio/modules/backups/run', fn() => $this->runNow(), $admin);
        $this->post('/studio/modules/backups/test', fn() => $this->testNow(), $admin);
        $this->get('/studio/modules/backups/download', fn() => $this->download(), $owner);
        $this->post('/studio/modules/backups/restore', fn() => $this->restoreNow(), $owner);
        $this->post('/studio/modules/backups/delete', fn() => $this->deleteNow(), $owner);
        $this->post('/studio/modules/backups/upload', fn() => $this->upload(), $owner);
        $this->post('/studio/modules/backups/fetch', fn() => $this->fetchNow(), $owner);
        $this->handle('run', fn(array $p) => $this->scheduled());
        $this->on('daily', function () {
            if ($this->due()) {
                $this->queue('run', [], 0, 2);
            }
        });
    }

    // ---- Making backups ------------------------------------------------------------------------------

    /** Off-site copies, with this module's settings. */
    public function offsite(): Offsite
    {
        $c = [];
        foreach ($this->fields() as $f) {
            $c[$f['key']] = $this->setting($f['key']);
        }
        return new Offsite($c);
    }

    /** True when the schedule says a backup is due today. */
    public function due(): bool
    {
        $s = $this->setting('schedule', 'daily');
        $last = (int) (self::status()['db']['ok_at'] ?? 0);
        return $s === 'daily' || ($s === 'weekly' && $last < time() - 6 * 86400 - 43200);
    }

    private function filesDue(): bool
    {
        $f = $this->setting('files', 'weekly');
        return $f === 'daily' || ($f === 'weekly' && (int) (self::status()['files']['ok_at'] ?? 0) < time() - 6 * 86400 - 43200);
    }

    /** The job the daily hook queues. A failed database backup is tried once more later. */
    private function scheduled(): void
    {
        $r = $this->run(null);
        if (isset($r['errors']['db'])) {
            throw new \RuntimeException($r['errors']['db']);
        }
    }

    /**
     * Make a backup now: the database, pictures and files when $files says so (null: when they're due), the
     * old ones removed, and a copy off-site when that's set up. Returns ['made' => [type => name],
     * 'errors' => [type => message], 'offsite' => [type => copy name or error]].
     */
    public function run(?bool $files): array
    {
        @set_time_limit(0);
        ignore_user_abort(true);
        @mkdir(STORAGE . '/backups', 0775, true);
        $lock = fopen(STORAGE . '/backups/.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return ['made' => [], 'errors' => ['db' => 'A backup is being made right now. Try again in a minute.'], 'offsite' => []];
        }
        $out = ['made' => [], 'errors' => [], 'offsite' => []];
        try {
            $files ??= $this->filesDue();
            foreach (['db', 'files'] as $type) {
                if ($type === 'files' && !$files) {
                    continue;
                }
                @mkdir(Archive::dir($type), 0775, true);
                $name = Archive::newName($type);
                $path = Archive::dir($type) . '/' . $name;
                $t = microtime(true);
                try {
                    if ($type === 'db') {
                        Archive::dumpDatabase($path);
                        $detail = '';
                    } else {
                        $n = Archive::zipFiles($path);
                        $detail = number_format($n) . ' file' . ($n === 1 ? '' : 's');
                    }
                    $out['made'][$type] = $name;
                    self::setStatus($type, ['ok' => true, 'ok_at' => time(), 'file' => $name, 'size' => (int) filesize($path), 'error' => null]);
                    $this->remember('backup', 'ok', self::TYPES[$type] . ': ' . $name . ' (' . self::size((int) filesize($path)) . ($detail !== '' ? ', ' . $detail : '') . ', ' . round(microtime(true) - $t, 1) . ' s)', $name);
                } catch (\Throwable $e) {
                    @unlink($path);
                    $out['errors'][$type] = $e->getMessage();
                    self::setStatus($type, ['ok' => false, 'file' => $name, 'error' => $e->getMessage()]);
                    $this->failed($type, 'The backup', $e->getMessage());
                }
            }
            $this->prune($out['made']);
            $o = $this->offsite();
            if ($o->kind() !== '') {
                foreach ($out['made'] as $type => $name) {
                    try {
                        $sent = $o->send(Archive::dir($type) . '/' . $name, $type, self::facts());
                        $out['offsite'][$type] = $sent;
                        self::setStatus('offsite_' . $type, ['ok' => true, 'file' => $sent, 'where' => $o->where(), 'error' => null]);
                        $this->remember('offsite', 'ok', self::TYPES[$type] . ': copied to ' . $o->where() . ' as ' . $sent, $name);
                    } catch (\Throwable $e) {
                        $out['offsite'][$type] = $e->getMessage();
                        $out['errors']['offsite_' . $type] = $e->getMessage();
                        self::setStatus('offsite_' . $type, ['ok' => false, 'file' => $name, 'where' => $o->where(), 'error' => $e->getMessage()]);
                        $this->failed($type, 'The off-site copy', $e->getMessage());
                    }
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $out;
    }

    /** What travels sealed in each copy: this server's key, so the copy opens everything on a new server. */
    private static function facts(): array
    {
        return ['key' => (string) APP_KEY, 'site' => (string) Settings::get('site_url', '')];
    }

    /** Keep the newest backups of each kind here, as many as the settings say. */
    /**
     * Keep only the newest backups here. The ones this run just made always stay, counted in what's kept:
     * one can share its second with older copies (saved before a restore) or sort below a dated upload.
     */
    private function prune(array $made = []): void
    {
        foreach (['db' => (int) $this->setting('keep', '14'), 'files' => (int) $this->setting('keep_files', '3')] as $type => $keep) {
            $fresh = (string) ($made[$type] ?? '');
            $rest = array_values(array_filter(Archive::list($type), fn($b) => $b['name'] !== $fresh));
            foreach (array_slice($rest, max(1, $keep) - ($fresh !== '' ? 1 : 0)) as $old) {
                Archive::remove($type, $old['name']);
            }
        }
    }

    /** A backup or copy that failed: the module's log, the error log, the backup.failed hook, and an email to the owner (once a day). */
    private function failed(string $type, string $step, string $error): void
    {
        $this->remember($type === 'db' ? 'backup' : 'files', 'failed', $step . ' of ' . strtolower(self::TYPES[$type]) . ' failed: ' . $error);
        Log::warning('Backups: ' . $step . ' of ' . strtolower(self::TYPES[$type]) . ' failed: ' . $error);
        Hooks::fire('backup.failed', $type, $step, $error);
        $s = self::status();
        if (($s['mailed'] ?? '') === gmdate('Y-m-d')) {
            return;
        }
        self::setStatus('mailed', gmdate('Y-m-d'));
        try {
            $owner = Db::one("SELECT email FROM users WHERE role = 'owner' AND disabled_at IS NULL ORDER BY id LIMIT 1");
            $sid = (int) Db::value('SELECT id FROM stores WHERE deleted_at IS NULL ORDER BY id LIMIT 1');
            $store = $sid ? Publisher::loadStore($sid) : null;
            $to = (string) ($owner['email'] ?? '') ?: (string) ($store['email'] ?? '');
            if ($to !== '' && $store) {
                $link = rtrim((string) Settings::get('site_url', ''), '/') . '/studio/modules/backups';
                Mailer::queue($to, 'A backup failed', Mailer::layout($store, 'A backup failed',
                    '<p>' . e($step . ' of ' . strtolower(self::TYPES[$type]) . ' failed:') . '</p><p><b>' . e($error) . '</b></p><p>Open <a href="' . e($link) . '">Studio › Modules › Backups</a> to see what happened and to try again.</p>'));
            }
        } catch (\Throwable $e) {
            Log::error($e);
        }
    }

    // ---- Studio actions ------------------------------------------------------------------------------

    private function back(string $type, string $message, string $anchor = ''): never
    {
        flash($type, $message);
        redirect(studio_url('modules/backups') . $anchor);
    }

    private function runNow(): never
    {
        $files = $this->setting('files', 'weekly') !== 'off' && input_bool('files');
        $r = $this->run($files);
        Core::activity('backup.made', 'package:backups');
        if (isset($r['errors']['db']) || isset($r['errors']['files'])) {
            $this->back('error', 'The backup failed: ' . ($r['errors']['db'] ?? $r['errors']['files']));
        }
        $msg = 'Backed up: ' . implode(' and ', array_map(fn($t) => strtolower(self::TYPES[$t]), array_keys($r['made']))) . '.';
        foreach ($r['offsite'] as $type => $sent) {
            if (isset($r['errors']['offsite_' . $type])) {
                $this->back('error', $msg . ' But the off-site copy failed: ' . $sent);
            }
        }
        $this->back('ok', $msg . ($r['offsite'] ? ' A copy went to ' . $this->offsite()->where() . '.' : ''));
    }

    private function testNow(): never
    {
        $o = $this->offsite();
        if ($o->kind() === '') {
            $this->back('error', 'Pick where off-site copies go first, and save.');
        }
        $problem = $o->test();
        $this->back($problem === null ? 'ok' : 'error', $problem === null ? 'It works: Venturi sent a test file to ' . $o->where() . ', read it back and deleted it.' : $problem, '#offsite');
    }

    /** [type, name, full path] of the backup a form or link names, or a 404. */
    private static function picked(): array
    {
        $type = (string) input('type');
        $name = Archive::safeName($type, (string) input('name'));
        $path = $name !== null ? Archive::dir($type) . '/' . $name : '';
        if ($name === null || !is_file($path)) {
            abort(404);
        }
        return [$type, $name, $path];
    }

    private function download(): never
    {
        [$type, $name, $path] = self::picked();
        $sealed = input_bool('sealed');
        $pass = $this->setting('passphrase');
        if ($sealed && $pass === '') {
            $this->back('error', 'Add a passphrase in the settings first: sealed downloads are locked with it.');
        }
        $send = $path;
        if ($sealed) {
            @mkdir(STORAGE . '/tmp', 0775, true);
            $send = STORAGE . '/tmp/' . bin2hex(random_bytes(8)) . '.enc';
            Archive::seal($path, $send, $pass, self::facts());
            $name .= Archive::SEALED;
        }
        Core::activity('backup.downloaded', 'package:backups');
        @set_time_limit(0);
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($send));
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($send);
        if ($sealed) {
            @unlink($send);
        }
        exit;
    }

    private function deleteNow(): never
    {
        [$type, $name] = self::picked();
        Archive::remove($type, $name);
        $this->back('ok', $name . ' deleted from this server.');
    }

    private function restoreNow(): never
    {
        [$type, $name, $path] = self::picked();
        $me = Auth::user();
        $key = 'restore:' . (int) $me['id'];
        if (Throttle::tooMany($key, 5, 900)) {
            $this->back('error', 'Too many tries. Wait 15 minutes, then try again.');
        }
        if (strtoupper(trim((string) input('confirm'))) !== 'RESTORE' || !password_verify((string) input('password'), (string) $me['password'])) {
            Throttle::hit($key, 900);
            $this->back('error', 'Nothing was restored: type RESTORE and your password to go ahead.');
        }
        Throttle::clear($key);
        try {
            if ($type === 'files') {
                [$done, $left] = Archive::restoreFiles($path);
                Core::activity('backup.restored', 'package:backups');
                $this->back('ok', 'Restored ' . number_format($done) . ' picture' . ($done === 1 ? '' : 's') . ' and file' . ($done === 1 ? '' : 's') . ' from ' . $name . '.'
                    . ($left ? ' ' . $left . ' left out: they didn\'t belong where they would have gone.' : ''));
            }
            $this->back('ok', $this->restoreDb($path, $name));
        } catch (\Throwable $e) {
            Log::error($e);
            $this->back('error', $e->getMessage());
        }
    }

    /** Put a database backup back, then everything that hangs on it. Returns what to tell the owner. */
    public function restoreDb(string $path, string $name): string
    {
        if (!Archive::looksLikeOurs($path)) {
            throw new \RuntimeException("$name isn't a database backup of a Venturi site, so nothing changed.");
        }
        $was = (string) APP_KEY;
        $safety = Archive::newName('db', 'before-restore');
        @mkdir(Archive::dir('db'), 0775, true);
        Archive::restore($path, Archive::dir('db') . '/' . $safety);
        // The backup's own database now: its settings, its modules, its newer tables still to come.
        Settings::forget();
        Packages::forget();
        Migrator::up();
        Settings::set('schema_version', VENTURI_VERSION);
        Settings::set('packages_rev', token(8)); // every process loads the modules again
        $note = '';
        $sign = Archive::signOf($path);
        if ($sign !== '' && $sign !== Archive::keySign($was)) {
            $keyFile = Archive::keyFile('db', $name);
            $old = is_file($keyFile) ? trim((string) file_get_contents($keyFile)) : '';
            if ($old !== '' && Archive::keySign($old) === $sign) {
                Archive::keepKey('db', $safety, $was); // undoing this restore needs today's key back
                $note = self::switchKey($old)
                    ? ' This server now uses the key of the server the backup came from (in config.php), so its saved payment keys work. Sign in again with an account from the backup.'
                    : ' The backup came from a server with another key, and config.php can\'t be changed from here. Put this line in config.php in place of the APP_KEY line, or the saved payment keys won\'t open: define(\'APP_KEY\', \'' . $old . '\');';
            } else {
                $note = ' This backup came from a server with another key (APP_KEY in its config.php), so the payment keys and other secrets saved there can\'t be opened here: copy that server\'s APP_KEY into this config.php, or type the keys again in Payments and Modules. A sealed copy (off-site, or a sealed download) carries the key: restore one of those to skip this.';
            }
        }
        $this->afterRestore();
        Core::activity('backup.restored', 'package:backups');
        return 'Restored the database from ' . $name . '. The database as it was is saved as ' . $safety . ': restore that to undo.' . $note;
    }

    /** Write a new APP_KEY into config.php. False when config.php can't be written. */
    private static function switchKey(string $key): bool
    {
        $file = self::$configFile;
        $c = (string) @file_get_contents($file);
        if (!preg_match('#^[A-Za-z0-9+/=]{40,100}$#', $key) || !is_writable($file) || !preg_match("/define\\(\\s*'APP_KEY'\\s*,\\s*'[^']*'\\s*\\)\\s*;/", $c)) {
            return false;
        }
        $new = (string) preg_replace("/define\\(\\s*'APP_KEY'\\s*,\\s*'[^']*'\\s*\\)\\s*;/", "define('APP_KEY', '" . $key . "');", $c, 1);
        if (@file_put_contents($file . '.new', $new) === false || !@rename($file . '.new', $file)) {
            @unlink($file . '.new');
            return false;
        }
        @chmod($file, 0640);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
        return true;
    }

    /** After a database restore: the pages, the modules' files and the routes as the backup has them. */
    private function afterRestore(): void
    {
        // Modules on in the backup set up what they keep outside the database (the affiliate codes file);
        // modules off in it remove theirs.
        foreach (Packages::ofType('module') as $id => $p) {
            try {
                $m = Packages::module($id);
                $p['enabled'] ? $m?->enabled() : $m?->disabled();
            } catch (\Throwable $e) {
                Log::error($e);
            }
        }
        try {
            $stores = Db::all('SELECT id FROM stores WHERE deleted_at IS NULL');
            foreach ($stores as $s) {
                Publisher::store((int) $s['id']);
            }
            Publisher::map();
        } catch (\Throwable $e) {
            Log::error($e);
        }
    }

    private function upload(): never
    {
        $f = $_FILES['backup'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            $err = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
            $this->back('error', in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'That file is bigger than this server takes (' . ini_get('upload_max_filesize') . '). Bring it back from the off-site copies, or ask your host to raise upload_max_filesize.'
                : 'Pick a backup file to upload.', '#upload');
        }
        @mkdir(STORAGE . '/tmp', 0775, true);
        $tmp = STORAGE . '/tmp/' . bin2hex(random_bytes(8)) . '.up';
        move_uploaded_file((string) $f['tmp_name'], $tmp);
        $facts = [];
        try {
            if (Archive::isSealed($tmp)) {
                $pass = (string) input('passphrase') !== '' ? (string) input('passphrase') : $this->setting('passphrase');
                if ($pass === '') {
                    throw new \RuntimeException('This copy is sealed: type its passphrase.');
                }
                $facts = Archive::open($tmp, $tmp . '.open', $pass);
                rename($tmp . '.open', $tmp);
            }
            $head = (string) file_get_contents($tmp, false, null, 0, 4);
            $type = $head === "PK\x03\x04" ? 'files' : 'db';
            if ($type === 'files' ? !Archive::isFilesBackup($tmp) : !Archive::looksLikeOurs($tmp)) {
                throw new \RuntimeException('That file isn\'t a Venturi backup (a database .sql or a pictures-and-files .zip, sealed or not).');
            }
            $orig = preg_replace('/\.enc$/', '', (string) $f['name']);
            $name = Archive::safeName($type, (string) $orig);
            if ($name === null || is_file(Archive::dir($type) . '/' . $name)) {
                $name = Archive::newName($type, 'uploaded');
            }
            @mkdir(Archive::dir($type), 0775, true);
            rename($tmp, Archive::dir($type) . '/' . $name);
            if (($facts['key'] ?? '') !== (string) APP_KEY) {
                Archive::keepKey($type, $name, (string) ($facts['key'] ?? ''));
            }
        } catch (\Throwable $e) {
            $this->back('error', $e->getMessage(), '#upload');
        } finally {
            @unlink($tmp);
            @unlink($tmp . '.open');
        }
        Core::activity('backup.uploaded', 'package:backups');
        $this->back('ok', 'Uploaded ' . $name . '. Restore it from the list when you\'re ready.');
    }

    private function fetchNow(): never
    {
        $type = (string) input('type');
        if (!isset(self::TYPES[$type])) {
            abort(404);
        }
        try {
            $name = $this->offsite()->fetch($type, (string) input('name'));
        } catch (\Throwable $e) {
            $this->back('error', $e->getMessage(), '#offsite');
        }
        $this->back('ok', 'Brought ' . $name . ' back to this server. Restore it from the list when you\'re ready.');
    }

    // ---- The panel in Studio -------------------------------------------------------------------------

    public function panel(): string
    {
        $owner = Auth::can('owner');
        $s = self::status();
        $o = $this->offsite();
        $pass = $this->setting('passphrase') !== '';
        $filesOn = $this->setting('files', 'weekly') !== 'off';
        $h = '';

        // Warnings first.
        if ($o->kind() !== '' && !$pass) {
            $h .= '<div class="notice warn">' . icon('alert') . '<div>Off-site copies leave unsealed: anyone who can open the storage can read your orders and customers. Add a passphrase in the settings above.</div></div>';
        }
        if ($o->kind() === '') {
            $h .= '<div class="notice info">' . icon('info') . '<div>Backups stay on this server only. If the server is lost, so are they: add off-site copies in the settings above (Cloudflare R2 and Backblaze B2 cost little for a shop\'s backups).</div></div>';
        }

        // The last backups.
        $line = function (string $type) use ($s): string {
            $x = $s[$type] ?? null;
            if (!$x) {
                return '<span class="muted">None yet</span>';
            }
            if (empty($x['ok'])) {
                return '<span class="pill bad">Failed</span> ' . e((string) $x['error']);
            }
            return e(self::ago((int) $x['ok_at'])) . ' · ' . e(self::size((int) ($x['size'] ?? 0)));
        };
        $off = function (string $type) use ($s): string {
            $x = $s['offsite_' . $type] ?? null;
            if (!$x) {
                return '';
            }
            return '<span class="sub">' . (!empty($x['ok']) ? 'Copied to ' . e((string) $x['where']) . (isset($x['at']) ? ', ' . e(self::ago((int) $x['at'])) : '')
                : '<span class="pill bad">Off-site copy failed</span> ' . e((string) $x['error'])) . '</span>';
        };
        $sched = ['daily' => 'Every day', 'weekly' => 'Every week', 'off' => 'Only when you press Back up now'][$this->setting('schedule', 'daily')] ?? 'Every day';
        $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Backups</h2><div class="sub">' . e($sched)
            . ($filesOn ? ', pictures and files ' . ($this->setting('files', 'weekly') === 'daily' ? 'with each' : 'once a week') : ', the database only') . '. Kept in storage/backups on this server'
            . ($o->kind() !== '' ? ', with a copy in ' . e($o->where()) . ($pass ? ', sealed' : '') : '') . '.</div></div></div>'
            . '<div class="rows"><div class="r"><span class="grow"><span class="title">Database</span><span class="sub">' . $line('db') . '</span>' . $off('db') . '</span></div>'
            . '<div class="r"><span class="grow"><span class="title">Pictures and files</span><span class="sub">' . ($filesOn ? $line('files') : '<span class="muted">Not backed up (see the settings above)</span>') . '</span>' . $off('files') . '</span></div></div>'
            . '<form class="card-foot" method="post" action="' . e(studio_url('modules/backups/run')) . '">' . csrf_field()
            . ($filesOn ? '<label class="row small"><input type="checkbox" name="files" value="1"' . ($this->filesDue() ? ' checked' : '') . '> With pictures and files</label>' : '')
            . '<span class="grow"></span><button class="btn primary" type="submit">' . icon('download') . 'Back up now</button></form></section>';

        // The backups here.
        $h .= '<section class="card" id="here"><div class="card-head"><div><h2 class="h3">On this server</h2><div class="sub">'
            . ($owner ? 'Restoring the database saves the database as it is now first, so you can undo it. ' . ($pass ? 'A sealed download is locked with your passphrase and carries this server\'s key: keep it as a full copy.' : 'Add a passphrase to download sealed copies.')
                : 'Only the owner can download and restore backups.') . '</div></div></div>';
        $any = false;
        foreach (self::TYPES as $type => $label) {
            $list = Archive::list($type);
            if (!$list) {
                continue;
            }
            $any = true;
            $h .= '<div class="rows">';
            foreach ($list as $b) {
                $u = fn(array $q) => e(studio_url('modules/backups/download') . '?' . http_build_query(['type' => $type, 'name' => $b['name']] + $q));
                $h .= '<div class="r"><span class="grow"><span class="title mono small">' . e($b['name']) . '</span>'
                    . '<span class="sub">' . e($label) . ' · ' . e(self::size($b['size'])) . ' · ' . e(self::ago($b['time']))
                    . (str_contains($b['name'], 'before-restore') ? ' · saved before a restore' : '') . ($b['key'] ? ' · carries the key of the server it came from' : '') . '</span></span>';
                if ($owner) {
                    $h .= '<span class="row" style="gap:6px;flex-wrap:wrap;justify-content:flex-end">'
                        . '<a class="btn sm ghost" href="' . $u([]) . '">' . icon('download', 'sm') . 'Download</a>'
                        . ($pass ? '<a class="btn sm ghost" href="' . $u(['sealed' => 1]) . '">Sealed</a>' : '')
                        . '<button class="btn sm" type="button" data-open="bk-restore" data-set="' . e((string) json_encode(['type' => $type, 'name' => $b['name']])) . '">Restore</button>'
                        . '<form method="post" action="' . e(studio_url('modules/backups/delete')) . '" data-confirm="Delete ' . e($b['name']) . ' from this server?" data-confirm-ok="Delete">' . csrf_field()
                        . '<input type="hidden" name="type" value="' . e($type) . '"><input type="hidden" name="name" value="' . e($b['name']) . '">'
                        . '<button class="btn sm ghost icon" type="submit" aria-label="Delete ' . e($b['name']) . '">' . icon('trash', 'sm') . '</button></form></span>';
                }
                $h .= '</div>';
            }
            $h .= '</div>';
        }
        if (!$any) {
            $h .= '<div class="card-body muted">No backups on this server yet. Press Back up now, or wait for the first one.</div>';
        }
        $h .= '</section>';

        // Off-site copies.
        if ($o->kind() !== '') {
            $h .= '<section class="card" id="offsite"><div class="card-head"><div><h2 class="h3">Off-site copies</h2><div class="sub">In ' . e($o->where()) . '. The newest ' . $o->keep('db') . ' database and ' . $o->keep('files') . ' picture and file copies are kept there.</div></div>'
                . '<form method="post" action="' . e(studio_url('modules/backups/test')) . '">' . csrf_field() . '<button class="btn sm" type="submit">Test the connection</button></form></div>';
            if (input_bool('copies')) {
                try {
                    $rows = '';
                    foreach (self::TYPES as $type => $label) {
                        foreach ($o->list($type) as $c) {
                            $rows .= '<div class="r"><span class="grow"><span class="title mono small">' . e($c['name']) . '</span><span class="sub">' . e($label) . ' · ' . e(self::size($c['size'])) . ' · ' . e(self::ago($c['time'])) . ($c['sealed'] ? ' · sealed' : '') . '</span></span>'
                                . ($owner ? '<form method="post" action="' . e(studio_url('modules/backups/fetch')) . '">' . csrf_field() . '<input type="hidden" name="type" value="' . e($type) . '"><input type="hidden" name="name" value="' . e($c['name']) . '">'
                                    . '<button class="btn sm ghost" type="submit">Bring back</button></form>' : '') . '</div>';
                        }
                    }
                    $h .= $rows !== '' ? '<div class="rows">' . $rows . '</div>' : '<div class="card-body muted">No copies there yet.</div>';
                } catch (\Throwable $e) {
                    $h .= '<div class="card-body"><div class="notice bad">' . icon('alert') . '<div>' . e($e->getMessage()) . '</div></div></div>';
                }
            } else {
                $h .= '<div class="card-body"><a class="btn sm ghost" href="' . e(studio_url('modules/backups') . '?copies=1#offsite') . '">Show the copies there</a>'
                    . ($owner ? ' <span class="help">Bring one back to restore it here, on this server or a new one.</span>' : '') . '</div>';
            }
            $h .= '</section>';
        }

        if ($owner) {
            // Upload one.
            $h .= '<form class="card" id="upload" method="post" enctype="multipart/form-data" action="' . e(studio_url('modules/backups/upload')) . '">' . csrf_field()
                . '<div class="card-head"><div><h2 class="h3">Upload a backup</h2><div class="sub">A database .sql or a pictures-and-files .zip from Venturi, sealed (.enc) or not, from this server or another. It joins the list above; nothing changes until you restore it. This server takes files up to ' . e((string) ini_get('upload_max_filesize')) . '.</div></div></div>'
                . '<div class="card-body form-grid"><div class="field"><label for="bk-file">Backup file</label><input class="input" id="bk-file" name="backup" type="file" required accept=".sql,.zip,.enc"></div>'
                . '<div class="field"><label for="bk-pass">Its passphrase <span class="muted">(optional)</span></label><input class="input" id="bk-pass" name="passphrase" type="password" autocomplete="off"><span class="help">Only for a sealed copy locked with another passphrase than the one saved above.</span></div></div>'
                . '<div class="card-foot"><button class="btn" type="submit">' . icon('upload') . 'Upload</button></div></form>';

            // The restore dialog (filled in by the button pressed).
            $h .= '<dialog id="bk-restore" aria-labelledby="bk-restore-h"><form method="post" action="' . e(studio_url('modules/backups/restore')) . '" class="dlg" autocomplete="off">' . csrf_field()
                . '<input type="hidden" name="type" value=""><input type="hidden" name="name" value="">'
                . '<div class="dlg-head"><div><h2 id="bk-restore-h">Restore this backup?</h2><p>A database backup replaces everything: orders, customers, pages, products, settings and accounts go back to how they were then, and the shop pauses for the seconds it takes. The database as it is now is saved first, so you can undo it. A pictures-and-files backup puts its files back, replacing files with the same name.</p></div>'
                . '<button type="button" class="btn ghost icon sm" data-close aria-label="Close">' . icon('x') . '</button></div>'
                . '<div class="dlg-body form-grid"><div class="field"><label for="bk-confirm">Type RESTORE</label><input class="input mono" id="bk-confirm" name="confirm" required autocomplete="off" spellcheck="false"></div>'
                . '<div class="field"><label for="bk-pw">Your password</label><input class="input" id="bk-pw" name="password" type="password" required autocomplete="current-password"></div></div>'
                . '<div class="dlg-foot"><span class="grow"></span><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn danger" type="submit">Restore</button></div></form></dialog>';
        }

        // What happened lately.
        $recent = $this->recent(12);
        if ($recent) {
            $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Lately</h2></div></div><div class="rows">';
            foreach ($recent as $r) {
                $h .= '<div class="r"><span class="grow">' . e($r['detail']) . '<span class="sub">' . time_ago($r['created_at']) . '</span></span><span class="pill ' . ($r['status'] === 'ok' ? 'ok' : 'bad') . '">' . ($r['status'] === 'ok' ? 'Done' : 'Failed') . '</span></div>';
            }
            $h .= '</div></section>';
        }
        return $h;
    }

    // ---- Small things --------------------------------------------------------------------------------

    /** What happened last, kept next to the backups: ['db' => [...], 'files' => [...], 'offsite_db' => [...], ...]. */
    public static function status(): array
    {
        $s = json_decode((string) @file_get_contents(STORAGE . '/backups/.status.json'), true);
        return is_array($s) ? $s : [];
    }

    private static function setStatus(string $key, array|string $value): void
    {
        $all = self::status();
        $all[$key] = is_array($value) ? $value + ['at' => time()] + (array) ($all[$key] ?? []) : $value;
        if (is_array($value) && empty($value['ok'])) {
            $all[$key]['ok_at'] = (int) ($all[$key]['ok_at'] ?? 0); // keep when the last one worked
        }
        @mkdir(STORAGE . '/backups', 0775, true);
        @file_put_contents(STORAGE . '/backups/.status.json', json_encode($all, JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    public static function size(int $bytes): string
    {
        foreach (['GB' => 1073741824, 'MB' => 1048576, 'KB' => 1024] as $unit => $n) {
            if ($bytes >= $n) {
                return rtrim(rtrim(number_format($bytes / $n, 1), '0'), '.') . ' ' . $unit;
            }
        }
        return $bytes . ' bytes';
    }

    private static function ago(int $t): string
    {
        return time_ago(gmdate('Y-m-d H:i:s', $t));
    }
}
