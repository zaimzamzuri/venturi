<?php
// The settings form of a package (payment method or module): built from its fields(), plus what
// Venturi adds to every payment method (Test mode, the name and line buyers see at checkout).

declare(strict_types=1);

namespace Venturi;

final class PackageForm
{
    /** Every field shown for a package, in order, with Venturi's own fields added. */
    public static function fields(array $p, object $obj): array
    {
        $out = [];
        // A payment method's test switch and checkout wording are Venturi's own: those keys are kept.
        $kept = $p['type'] === 'payment' ? ['test_mode', 'label', 'hint'] : [];
        foreach ((array) $obj->fields() as $f) {
            if (!is_array($f) || !preg_match('/^[a-z][a-z0-9_]{0,39}$/', (string) ($f['key'] ?? '')) || in_array($f['key'], $kept, true)) {
                continue;
            }
            $f['type'] = in_array($f['type'] ?? 'text', ['text', 'secret', 'textarea', 'toggle', 'select'], true) ? ($f['type'] ?? 'text') : 'text';
            $out[] = $f;
        }
        if ($p['type'] === 'payment' && !$p['offline'] && $p['id'] !== 'test-pay') {
            $out[] = ['key' => 'test_mode', 'label' => 'Test mode', 'type' => 'toggle', 'default' => '0',
                'help' => 'Payments go to the service\'s sandbox with its test keys: no real money moves. Turn it off before taking real orders.'];
        }
        return $out;
    }

    /** Checkout wording every payment method has: [key => [label, default, help]]. */
    public static function wording(array $p, array $store): array
    {
        $c = (array) ($p['manifest']['checkout'] ?? []);
        $loc = (string) ($store['locale'] ?? 'en');
        return [
            'label' => ['Name on the order form', (string) ($c['labels'][$loc] ?? $c['label'] ?? $p['name']), 'What buyers pick, like "Card or online banking".'],
            'hint' => ['Small line under it', (string) ($c['hints'][$loc] ?? $c['hint'] ?? ''), 'Optional, like "Visa, Mastercard, FPX". Leave it empty for none.'],
        ];
    }

    /**
     * Save the posted form. Secrets left empty keep their saved value. Returns [field key => error]
     * (empty when saved).
     */
    public static function save(array $p, object $obj, array $in, ?int $storeId = null): array
    {
        $all = Packages::settings($p['id']);
        $perStore = $storeId !== null && ($p['manifest']['scope'] ?? '') === 'store';
        $old = $perStore ? (array) ($all['_stores'][$storeId] ?? []) : $all;
        $new = [];
        $errors = [];
        foreach (self::fields($p, $obj) as $f) {
            $k = $f['key'];
            $v = $in[$k] ?? null;
            switch ($f['type']) {
                case 'toggle':
                    $new[$k] = !empty($v) ? '1' : '0';
                    break;
                case 'secret':
                    $v = trim(str_replace("\r\n", "\n", (string) $v));
                    $new[$k] = $v === '' ? (string) ($old[$k] ?? '') : mb_substr($v, 0, empty($f['multiline']) ? 4000 : 16000);
                    break;
                case 'select':
                    $opts = (array) ($f['options'] ?? []);
                    $new[$k] = array_key_exists((string) $v, $opts) ? (string) $v : (string) ($f['default'] ?? array_key_first($opts) ?? '');
                    break;
                case 'textarea':
                    $new[$k] = mb_substr(str_replace("\r\n", "\n", trim((string) $v)), 0, 8000);
                    break;
                default:
                    $new[$k] = mb_substr(trim((string) $v), 0, 1000);
            }
        }
        if ($p['type'] === 'payment') {
            foreach (['label' => 60, 'hint' => 120] as $k => $max) {
                $new[$k] = mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
            }
        }
        // Clearing a secret on purpose: a "clear" box next to it.
        foreach ((array) ($in['_clear'] ?? []) as $k => $on) {
            if ($on && array_key_exists($k, $new)) {
                $new[$k] = '';
            }
        }
        if (!$errors) {
            if ($perStore) {
                $all['_stores'][$storeId] = $new;
                $new = $all;
            } elseif (isset($all['_stores'])) {
                $new['_stores'] = $all['_stores'];
            }
            Packages::saveSettings($p['id'], $new);
        }
        return $errors;
    }

    /** Push every store's pages out again (the order form lists payment methods by name). */
    public static function republish(): void
    {
        foreach (Db::all('SELECT id FROM stores WHERE deleted_at IS NULL') as $s) {
            Jobs::push('publish', ['store_id' => (int) $s['id']]);
        }
    }
}
