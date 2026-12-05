<?php
// Flows and their steps: what each kind of step is, where a buyer goes next, and the templates
// a new flow can start from.

declare(strict_types=1);

namespace Venturi;

final class Flow
{
    /** Step kinds: label, icon, short help, whether its page is made fresh for each buyer. */
    public const KINDS = [
        'landing'  => ['Landing page', 'landing', 'Where your ads send people.', false],
        'sales'    => ['Sales page', 'megaphone', 'The long story that sells.', false],
        'optin'    => ['Lead form', 'optin', 'Collects a name and email or phone.', false],
        'checkout' => ['Checkout', 'checkout', 'The order form and payment.', false],
        'upsell'   => ['Upsell', 'upsell', 'One click to add a better offer.', false],
        'downsell' => ['Downsell', 'downsell', 'A smaller offer if they said no.', false],
        'thankyou' => ['Thank you', 'thanks', 'The order, and what happens next.', true],
        'page'     => ['Page', 'page', 'Any other page.', false],
    ];

    /** True for a page made fresh on each visit: a thank-you page (the buyer's order), a members-only page. */
    public static function dynamic(array $step): bool
    {
        return !empty(self::KINDS[$step['kind'] ?? ''][3]) || Members::isMembersPage($step);
    }

    public static function kindLabel(string $kind): string
    {
        return self::KINDS[$kind][0] ?? ucfirst($kind);
    }

    /** Every product id a step's settings point at. */
    public static function productIds(array $settings): array
    {
        $ids = array_map('intval', (array) ($settings['products'] ?? []));
        foreach (['product', 'bump'] as $k) {
            if (!empty($settings[$k])) {
                $ids[] = (int) $settings[$k];
            }
        }
        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Where a step leads. $how: 'next' (the step after it), 'accept' / 'decline' (upsells: a yes
     * skips the downsell that follows). Returns the step row, or null at the end.
     */
    public static function nextStep(array $step, string $how = 'next'): ?array
    {
        $s = json_col($step['settings'] ?? null);
        $explicit = $s[$how === 'decline' ? 'decline_to' : ($how === 'accept' ? 'accept_to' : 'next_to')] ?? null;
        if ($explicit && ctype_digit((string) $explicit)) {
            $row = Db::one('SELECT * FROM steps WHERE id = ? AND flow_id = ? AND deleted_at IS NULL', [(int) $explicit, $step['flow_id']]);
            if ($row) {
                return $row;
            }
        }
        $after = Db::all('SELECT * FROM steps WHERE flow_id = ? AND position > ? AND deleted_at IS NULL ORDER BY position', [$step['flow_id'], $step['position']]);
        if ($how === 'accept' || ($how === 'next' && $step['kind'] === 'downsell')) {
            // After a yes (or after a downsell either way), skip downsells that follow.
            while ($after && $after[0]['kind'] === 'downsell') {
                array_shift($after);
            }
        }
        return $after[0] ?? null;
    }

    /** The thank-you step of a flow (the last one if there is none). */
    public static function thankYou(int $flowId): ?array
    {
        return Db::one("SELECT * FROM steps WHERE flow_id = ? AND deleted_at IS NULL ORDER BY kind = 'thankyou' DESC, position DESC LIMIT 1", [$flowId]);
    }

    /** A slug not used by another live step of the store. */
    public static function freeSlug(int $storeId, string $want, ?int $exceptStep = null): string
    {
        $base = slugify($want, 80);
        if (in_array(explode('/', $base)[0], self::RESERVED, true)) {
            $base .= '-page';
        }
        $slug = $base;
        for ($i = 2; Db::value('SELECT id FROM steps WHERE store_id = ? AND slug = ? AND deleted_at IS NULL' . ($exceptStep ? ' AND id <> ' . (int) $exceptStep : ''), [$storeId, $slug]); $i++) {
            $slug = $base . '-' . $i;
        }
        return $slug;
    }

    public const RESERVED = ['studio', '_v', 'api', 'assets', 'media', 'install', 'index.php', 'favicon.ico', 'robots.txt', 'sitemap.xml'];

    // ---- Templates ------------------------------------------------------------------------------

    /** Templates: id => [name, description, step kinds, accent of its picture]. */
    public const TEMPLATES = [
        'sales'   => ['Sales page and checkout', 'A page that sells, a checkout, a thank-you page. The classic.', ['sales', 'checkout', 'thankyou']],
        'chat'    => ['Chat sales page', 'The offer as a chat, full screen on phones: buyers tap or type questions, get answers at once, then order.', ['sales', 'checkout', 'thankyou']],
        'upsell'  => ['Checkout with upsells', 'Sell, then offer one more thing with one click (and a smaller one if they say no).', ['sales', 'checkout', 'upsell', 'downsell', 'thankyou']],
        'cod'     => ['One-page order form', 'Everything on one page: the offer and the order form. Great with cash on delivery.', ['checkout', 'thankyou']],
        'lead'    => ['Lead magnet', 'Give something free for a name and email or phone, then make an offer.', ['optin', 'thankyou']],
        'webinar' => ['Event sign-up', 'A sign-up page for a class or webinar, and a confirmation page.', ['optin', 'thankyou']],
        'blank'   => ['Start empty', 'One empty page. Add the steps you want.', ['page']],
    ];

    /** Create a flow from a template. Returns the flow id. */
    public static function create(array $store, string $name, string $template, ?array $product): int
    {
        $template = isset(self::TEMPLATES[$template]) ? $template : 'blank';
        return Db::tx(function () use ($store, $name, $template, $product) {
            $fid = Db::insert('flows', ['store_id' => $store['id'], 'name' => $name, 'status' => 'draft', 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
            $base = slugify($name, 40);
            $pid = $product ? (int) $product['id'] : null;
            foreach (self::TEMPLATES[$template][2] as $i => $kind) {
                $suffix = ['sales' => '', 'landing' => '', 'optin' => '', 'page' => '', 'checkout' => $template === 'cod' ? '' : '-order',
                    'upsell' => '-special', 'downsell' => '-one-more', 'thankyou' => '-thanks'][$kind];
                $settings = match ($kind) {
                    'checkout' => ['products' => $pid ? [$pid] : [], 'bump' => null, 'phone' => 'required', 'email' => $template === 'cod' ? 'optional' : 'required', 'address' => 'auto', 'coupons' => false],
                    'upsell', 'downsell' => ['product' => null],
                    'optin' => ['phone' => $template === 'webinar' ? 'optional' : 'off', 'tags' => $template === 'webinar' ? 'webinar' : 'lead'],
                    default => [],
                };
                $sid = Db::insert('steps', ['flow_id' => $fid, 'store_id' => $store['id'], 'kind' => $kind, 'name' => self::kindLabel($kind),
                    'slug' => self::freeSlug((int) $store['id'], $base . $suffix), 'position' => $i, 'settings' => $settings, 'created_at' => now(), 'updated_at' => now()]);
                Db::insert('variants', ['step_id' => $sid, 'name' => 'A', 'weight' => 100, 'active' => 1,
                    'doc' => json_encode(Templates::doc($kind, $template, $store, $product), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'created_at' => now(), 'updated_at' => now()]);
            }
            return $fid;
        });
    }

    /** Add a step to a flow at $position (others move along). */
    public static function addStep(array $flow, string $kind, int $position, array $store): int
    {
        $kind = isset(self::KINDS[$kind]) ? $kind : 'page';
        Db::run('UPDATE steps SET position = position + 1 WHERE flow_id = ? AND position >= ? AND deleted_at IS NULL', [$flow['id'], $position]);
        $settings = match ($kind) {
            'checkout' => ['products' => [], 'bump' => null, 'phone' => 'required', 'address' => 'auto', 'coupons' => false],
            'upsell', 'downsell' => ['product' => null],
            'optin' => ['phone' => 'off', 'tags' => 'lead'],
            default => [],
        };
        $sid = Db::insert('steps', ['flow_id' => $flow['id'], 'store_id' => $flow['store_id'], 'kind' => $kind, 'name' => self::kindLabel($kind),
            'slug' => self::freeSlug((int) $flow['store_id'], slugify($flow['name'], 40) . '-' . $kind), 'position' => $position, 'settings' => $settings,
            'created_at' => now(), 'updated_at' => now()]);
        Db::insert('variants', ['step_id' => $sid, 'name' => 'A', 'weight' => 100, 'active' => 1,
            'doc' => json_encode(Templates::doc($kind, 'add', $store, null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'created_at' => now(), 'updated_at' => now()]);
        self::renumber((int) $flow['id']);
        return $sid;
    }

    public static function renumber(int $flowId): void
    {
        foreach (Db::all('SELECT id FROM steps WHERE flow_id = ? AND deleted_at IS NULL ORDER BY position, id', [$flowId]) as $i => $r) {
            Db::update('steps', ['position' => $i], 'id = ?', [$r['id']]);
        }
    }
}
