<?php
// What Venturi itself listens for: the jobs it runs and the moments modules can hook into.
//
// Hooks fired by Venturi: docs/MODULES.md lists each one with what it receives.

declare(strict_types=1);

namespace Venturi;

final class Core
{
    public static function boot(): void
    {
        Jobs::handle('mail', [Mailer::class, 'deliver']);
        Jobs::handle('publish', fn(array $p) => Publisher::store((int) $p['store_id']));
        Jobs::handle('order.paid', fn(array $p) => Orders::afterPaid((int) $p['order_id'], (bool) ($p['first'] ?? true)));
        Jobs::handle('order.placed', fn(array $p) => Orders::afterPlaced((int) $p['order_id']));
        Jobs::handle('daily', fn() => self::daily());

        // After an update: run the new database changes once, when someone opens Studio.
        if (PHP_SAPI !== 'cli' && str_starts_with(path(), '/studio') && Settings::get('schema_version') !== VENTURI_VERSION) {
            Migrator::up();
            Settings::set('schema_version', VENTURI_VERSION);
        }

        // Remember this site's address as the Studio sees it: the worker builds email links from it.
        if (PHP_SAPI !== 'cli' && str_starts_with(path(), '/studio')) {
            self::rememberAddress(rtrim(url(), '/'));
        }

        // Published pages carry the page design inside them. When it changes (an update of Venturi),
        // write every page again so buyers get the new design without anyone pressing Publish.
        $design = Publisher::assetVersion('page.js') . '.' . base_convert((string) (@filemtime(ROOT . '/views/page/page.css') ?: 0), 10, 36) . '.' . VENTURI_VERSION;
        if (Settings::get('design_version') !== $design) {
            Settings::set('design_version', $design);
            foreach (Db::all('SELECT id FROM stores WHERE deleted_at IS NULL') as $s) {
                Jobs::push('publish', ['store_id' => (int) $s['id']]);
            }
        }

        // Once a day: tidy up. Pushed by the first request of the day (or `php venturi worker`).
        $today = gmdate('Y-m-d');
        if (Settings::get('daily_at') !== $today) {
            Settings::set('daily_at', $today);
            Jobs::push('daily', [], 60);
        }
    }

    /**
     * Keep the address a signed-in Studio user reached the site at. Only signed in: anyone can send a request
     * with a made-up host name, and the download links in emailed receipts are built from this address.
     * When it changes (a certificate added, so http:// became https://, or a new domain), every store is
     * published again, so the pages' canonical and share links carry the new address.
     */
    public static function rememberAddress(string $here): void
    {
        $was = (string) Settings::get('site_url', '');
        if ($here === $was || !Auth::user()) {
            return;
        }
        Settings::set('site_url', $here);
        if ($was !== '') {
            foreach (Db::all('SELECT id FROM stores WHERE deleted_at IS NULL') as $s) {
                Jobs::push('publish', ['store_id' => (int) $s['id']]);
            }
        }
    }

    public static function daily(): void
    {
        Visits::prune();
        Jobs::prune();
        Db::run('DELETE FROM throttle WHERE reset_at < ?', [time() - 86400]);
        foreach (glob(STORAGE . '/tmp/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - 86400 && !str_ends_with($f, '.lock')) {
                @unlink($f);
            }
        }
        Db::run('DELETE FROM module_log WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
        // Orders left at the payment page for two days are marked abandoned.
        Db::run("UPDATE orders SET status = 'abandoned', updated_at = ? WHERE status = 'pending' AND created_at < ?", [now(), gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
        // Modules clear their own old rows here.
        Hooks::fire('daily');
    }

    /** What each logged action reads as. "%s" is the thing it happened to (an order, a page, a person). */
    private const ACTIVITY = [
        'flow.created' => 'Made the flow %s', 'flow.deleted' => 'Deleted the flow %s', 'flow.paused' => 'Paused the flow %s',
        'flow.published' => 'Published the flow %s', 'page.published' => 'Published the page %s',
        'product.created' => 'Added the product %s', 'product.updated' => 'Changed the product %s', 'product.deleted' => 'Deleted the product %s',
        'order.paid' => 'Marked %s as paid', 'order.cancelled' => 'Cancelled %s', 'order.refunded' => 'Refunded %s',
        'order.receipt' => 'Sent the receipt for %s again', 'order.sent' => 'Marked %s as sent', 'order.unsent' => 'Marked %s as not sent',
        'package.installed' => 'Added %s', 'package.updated' => 'Updated %s', 'package.removed' => 'Removed %s',
        'package.on' => 'Turned on %s', 'package.off' => 'Turned off %s',
        'payment.settings' => 'Changed the settings of %s', 'module.settings' => 'Changed the settings of %s',
        'settings.store' => 'Changed the store settings', 'settings.wording' => 'Changed the wording', 'settings.code' => 'Changed the custom code',
        'settings.email' => 'Changed how emails are sent',
        'store.created' => 'Added the store %s', 'store.deleted' => 'Deleted the store %s',
        'team.added' => 'Added %s to the team', 'team.updated' => 'Changed %s in the team', 'team.removed' => 'Removed %s from the team',
        'account.updated' => 'Changed their account', 'account.password' => 'Changed their password',
        'jobs.retried' => 'Ran failed background jobs again', 'jobs.cleared' => 'Cleared failed background jobs',
        'api.key_created' => 'Made the API key %s', 'api.key_revoked' => 'Revoked the API key %s',
        'webhook.created' => 'Added a webhook to %s', 'webhook.deleted' => 'Removed a webhook to %s',
        'coupon.created' => 'Made the discount code %s', 'coupon.updated' => 'Changed the discount code %s', 'coupon.deleted' => 'Deleted the discount code %s',
    ];

    /** One activity row (action, subject, data) as a sentence anyone can read. */
    public static function activityText(array $a): string
    {
        $data = is_array($a['data'] ?? null) ? $a['data'] : (json_decode((string) ($a['data'] ?? ''), true) ?: []);
        $subject = (string) ($a['subject'] ?? '');
        [$kind, $id] = array_pad(explode(':', $subject, 2), 2, '');
        $what = match ($kind) {
            'order' => 'order #' . (Db::value('SELECT number FROM orders WHERE id = ?', [(int) $id]) ?: $id),
            'package' => (string) (Packages::get($id)['manifest']['name'] ?? $id),
            'user' => (string) (Db::value('SELECT name FROM users WHERE id = ?', [(int) $id]) ?: ($data['name'] ?? 'someone')),
            'store' => (string) (Db::value('SELECT name FROM stores WHERE id = ?', [(int) $id]) ?: ($data['name'] ?? 'a store')),
            default => $subject,
        };
        $text = sprintf(self::ACTIVITY[$a['action']] ?? ($a['action'] . ($subject !== '' ? ' %s' : '')), $what);
        if (isset($data['count'])) {
            $text .= ' (' . (int) $data['count'] . ')';
        }
        return $text;
    }

    /** A line in the activity log (Settings > System). */
    public static function activity(string $action, string $subject = '', array $data = []): void
    {
        try {
            Db::insert('activity', ['user_id' => Auth::user()['id'] ?? null, 'action' => $action, 'subject' => mb_substr($subject, 0, 120),
                'data' => $data ?: null, 'created_at' => now()]);
        } catch (\Throwable $e) {
            Log::error($e);
        }
    }
}
