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
        Jobs::handle('venturi.addresses', fn() => Packages::addressesChanged());
        Jobs::handle('order.paid', fn(array $p) => Orders::afterPaid((int) $p['order_id'], (bool) ($p['first'] ?? true)));
        Jobs::handle('order.placed', fn(array $p) => Orders::afterPlaced((int) $p['order_id']));
        Jobs::handle('daily', fn() => self::daily());
        Jobs::handle('hourly', fn() => Subscriptions::run());
        // Receipts and thank-you pages: "Manage my subscription", and the buyer's account for members-only pages.
        Hooks::on('receipt.links', fn(array $links, array $o = [], array $store = []) => Subscriptions::receiptLinks($links, $o, $store), 5, 'core');

        // After an update: run the new database changes once, on the first request that reaches PHP (an
        // order, Studio, the worker), so no order meets a column that isn't there yet.
        if (Settings::get('schema_version') !== VENTURI_VERSION) {
            self::migrate();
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
        // Subscriptions: renewals charged, reminders sent, late ones tried again or ended.
        $hour = gmdate('Y-m-d H');
        if (Settings::get('hourly_at') !== $hour) {
            Settings::set('hourly_at', $hour);
            Jobs::push('hourly', [], 30);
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
        if ($here === $was || Settings::get('site_url_pinned') === '1' || !Auth::user()) {
            return; // the same, pinned in Settings › System, or not someone signed in
        }
        Settings::set('site_url', $here);
        if ($was !== '') {
            Jobs::push('venturi.addresses');
            foreach (Db::all('SELECT id FROM stores WHERE deleted_at IS NULL') as $s) {
                Jobs::push('publish', ['store_id' => (int) $s['id']]);
            }
        }
    }

    /**
     * The database changes of a new version, one request at a time (the others wait for it, up to 60 s), once their
     * files are all here.
     */
    public static function migrate(): void
    {
        if ((int) Db::value("SELECT GET_LOCK('venturi_migrate', 60)") !== 1) {
            return;
        }
        try {
            Settings::forget();
            if (Settings::get('schema_version') !== VENTURI_VERSION && Migrator::ready()) {
                Migrator::up();
                Settings::set('schema_version', VENTURI_VERSION);
            }
        } finally {
            Db::value("SELECT RELEASE_LOCK('venturi_migrate')");
        }
    }

    /** The changes a visit came too early for (see Migrator::late). The worker looks, every minute. */
    public static function catchUp(): void
    {
        if (!Migrator::late() || (int) Db::value("SELECT GET_LOCK('venturi_migrate', 5)") !== 1) {
            return;
        }
        try {
            Migrator::up(Migrator::late());
        } finally {
            Db::value("SELECT RELEASE_LOCK('venturi_migrate')");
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
        // Renewals wait for their payment until the subscription's grace days are over: never "left at payment".
        Db::run("UPDATE orders SET status = 'abandoned', updated_at = ? WHERE status = 'pending' AND subscription_id IS NULL AND created_at < ?", [now(), gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
        // Cash-on-delivery orders nobody confirmed, when Payments › Cash on delivery says to cancel them.
        $cod = Packages::on('cod') ? Packages::gateway('cod') : null;
        $days = $cod && method_exists($cod, 'cancelAfter') ? $cod->cancelAfter() : 0;
        if ($days > 0) {
            foreach (Db::all("SELECT * FROM orders WHERE status = 'awaiting' AND payment_method = 'cod' AND confirmed_at IS NULL AND fulfillment = 'unfulfilled' AND paid_minor = 0 AND created_at < ? LIMIT 500",
                [gmdate('Y-m-d H:i:s', time() - $days * 86400)]) as $o) {
                Orders::cancel($o);
                if ($o['customer_id']) {
                    Orders::event((int) $o['customer_id'], 'order.cancelled_unconfirmed', ['order' => (int) $o['number'], 'days' => $days]);
                }
            }
        }
        // Modules clear their own old rows here.
        Hooks::fire('daily');
    }

    /** What each logged action reads as. "%s" is the thing it happened to (an order, a page, a person). */
    private const ACTIVITY = [
        'flow.created' => 'Made the flow %s', 'flow.deleted' => 'Deleted the flow %s', 'flow.paused' => 'Paused the flow %s',
        'flow.published' => 'Published the flow %s', 'page.published' => 'Published the page %s',
        'product.created' => 'Added the product %s', 'product.updated' => 'Changed the product %s', 'product.deleted' => 'Deleted the product %s',
        'order.paid' => 'Marked %s as paid', 'order.cancelled' => 'Cancelled %s', 'order.refunded' => 'Refunded %s',
        'order.receipt' => 'Sent the receipt for %s again', 'order.confirmed' => 'Marked %s confirmed', 'order.returned' => 'Marked %s returned', 'order.sent' => 'Marked %s as sent', 'order.booked' => 'Booked a courier for %s', 'order.unsent' => 'Marked %s as not sent',
        'package.installed' => 'Added %s', 'package.updated' => 'Updated %s', 'package.removed' => 'Removed %s',
        'package.on' => 'Turned on %s', 'package.off' => 'Turned off %s',
        'payment.settings' => 'Changed the settings of %s', 'module.settings' => 'Changed the settings of %s',
        'settings.store' => 'Changed the store settings', 'settings.wording' => 'Changed the wording', 'settings.code' => 'Changed the custom code',
        'settings.email' => 'Changed how emails are sent', 'settings.address' => 'Changed the site\'s address',
        'store.created' => 'Added the store %s', 'store.deleted' => 'Deleted the store %s',
        'team.added' => 'Added %s to the team', 'team.updated' => 'Changed %s in the team', 'team.removed' => 'Removed %s from the team',
        'account.updated' => 'Changed their account', 'account.password' => 'Changed their password',
        'account.two_step_on' => 'Turned on two-step sign-in', 'account.two_step_off' => 'Turned off two-step sign-in', 'account.two_step_codes' => 'Made new recovery codes',
        'backup.made' => 'Made a backup', 'backup.downloaded' => 'Downloaded a backup', 'backup.uploaded' => 'Uploaded a backup', 'backup.restored' => 'Restored a backup',
        'team.two_step_off' => 'Turned off two-step sign-in for %s', 'team.two_step_required' => 'Asked everyone to use two-step sign-in', 'team.two_step_optional' => 'Made two-step sign-in up to each person',
        'jobs.retried' => 'Ran failed background jobs again', 'jobs.cleared' => 'Cleared failed background jobs',
        'api.key_created' => 'Made the API key %s', 'api.key_revoked' => 'Revoked the API key %s',
        'webhook.created' => 'Added a webhook to %s', 'webhook.deleted' => 'Removed a webhook to %s',
        'subscription.cancelled' => 'Cancelled the subscription %s',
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
