<?php
// Packages from Studio: upload a zip, switch one on or off, remove an uploaded one, download any.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Core;
use Venturi\PackageForm;
use Venturi\Packages as P;

final class Packages
{
    public function upload(): void
    {
        $f = $_FILES['package'] ?? null;
        $back = input('type') === 'module' ? 'modules' : 'payments';
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err = ($f['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE ? 'The file is larger than this server accepts.' : 'Choose a .zip file first.';
            self::fail($back, $err);
        }
        if (!preg_match('/\.zip$/i', (string) $f['name'])) {
            self::fail($back, 'Upload a .zip file.');
        }
        $r = P::installZip((string) $f['tmp_name']);
        if (!$r['ok']) {
            self::fail($back, $r['error'] . ($r['details'] ? ' ' . implode(' ', array_slice($r['details'], 0, 6)) : ''));
        }
        P::forget();
        try {
            \Venturi\Migrator::up();
        } catch (\Throwable $e) {
            \Venturi\Log::error($e);
            self::fail($back, 'It was uploaded, but its database changes failed: ' . $e->getMessage());
        }
        $p = P::get($r['id']);
        Core::activity($r['updated'] ? 'package.updated' : 'package.installed', 'package:' . $r['id'], ['version' => $p['version'] ?? '']);
        if ($p && $p['enabled']) {
            PackageForm::republish();
        }
        flash('ok', ($p['name'] ?? $r['id']) . ($r['updated'] ? ' was updated to ' . ($p['version'] ?? '') . '.' : ' is installed. Fill in its settings, then turn it on.')
            . ($r['warnings'] ? ' Note: ' . implode(' ', $r['warnings']) : ''));
        redirect(studio_url(($p['type'] ?? 'payment') === 'module' ? 'modules/' . $r['id'] : 'payments/' . $r['id']));
    }

    public function toggle(string $pkg): void
    {
        $p = P::get($pkg);
        if (!$p) {
            abort(404);
        }
        $on = input_bool('on');
        if ($on) {
            $obj = $p['type'] === 'payment' ? P::gateway($pkg) : P::module($pkg);
            if (!$obj) {
                self::fail($p['type'] === 'payment' ? 'payments/' . $pkg : 'modules/' . $pkg, $p['name'] . ' could not be loaded: ' . (P::problems()[$pkg] ?? 'see the error log.'));
            }
            if ($p['type'] === 'module') {
                try {
                    \Venturi\Migrator::up();
                    $obj->enabled();
                } catch (\Throwable $e) {
                    \Venturi\Log::error($e);
                    self::fail('modules/' . $pkg, $p['name'] . ' could not be turned on: ' . $e->getMessage());
                }
            }
        }
        if (!$on && $p['type'] === 'module' && $p['enabled'] && ($obj = P::module($pkg))) {
            try {
                $obj->disabled();
            } catch (\Throwable $e) {
                \Venturi\Log::error($e);
            }
        }
        P::setEnabled($pkg, $on);
        PackageForm::republish();
        Core::activity($on ? 'package.on' : 'package.off', 'package:' . $pkg);
        $msg = $p['name'] . ($on ? ' is on.' : ' is off.');
        if (wants_json()) {
            json_out(['message' => $msg]);
        }
        flash('ok', $msg);
        back($p['type'] === 'payment' ? 'studio/payments' : 'studio/modules');
    }

    public function remove(string $pkg): void
    {
        $p = P::get($pkg);
        if (!$p || $p['builtin']) {
            abort(404);
        }
        $back = $p['type'] === 'module' ? 'modules' : 'payments';
        if ($p['type'] === 'payment' && \Venturi\Db::value("SELECT id FROM orders WHERE payment_method = ? AND status IN ('pending','awaiting') LIMIT 1", [$pkg])) {
            self::fail($back . '/' . $pkg, 'Some orders still wait for a payment through ' . $p['name'] . '. Switch it off instead, and remove it when they are settled.');
        }
        P::remove($pkg);
        PackageForm::republish();
        Core::activity('package.removed', 'package:' . $pkg);
        flash('ok', $p['name'] . ' was removed.');
        redirect(studio_url($back));
    }

    /** Download a package as a zip (to keep a copy, share it, or give it to an AI to change). */
    public function export(string $pkg): void
    {
        $p = P::get($pkg);
        $file = $p ? P::export($pkg) : null;
        if (!$file) {
            abort(404);
        }
        $name = $p['id'] . '-' . preg_replace('/[^0-9A-Za-z.\-]/', '', (string) $p['version']) . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: no-store');
        readfile($file);
        @unlink($file);
        exit;
    }

    private static function fail(string $to, string $message): never
    {
        flash('error', $message);
        redirect(studio_url($to));
    }
}
