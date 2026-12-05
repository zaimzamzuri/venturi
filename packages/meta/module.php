<?php
// Meta (Facebook and Instagram ads): the Pixel in the browser, and the same leads and sales sent from
// this server through the Conversions API, so ad blockers, iOS and closed tabs don't hide them.
// Browser and server events carry the same event id, so Meta counts each one once.
//
// Browser: PageView on every page, ViewContent on sales and landing pages, InitiateCheckout on the
// order form, Lead when a lead form is sent, Purchase on the thank-you page.
// Server (with an access token): Lead and Purchase, plus a Purchase for an upsell taken after the
// sale was already sent.

declare(strict_types=1);

namespace Pkg\Meta;

use Venturi\Db;
use Venturi\Orders;
use Venturi\Publisher;

final class Module extends \Venturi\Module
{
    /** Graph API version for the Conversions API (Meta supports each one for about two years). */
    private const GRAPH = 'https://graph.facebook.com/v26.0';

    public function fields(): array
    {
        return [
            ['key' => 'pixel_id', 'label' => 'Pixel ID', 'type' => 'text', 'required' => true, 'placeholder' => '123456789012345',
                'help' => 'Meta Events Manager › Data sources › your pixel (dataset): the number under its name.'],
            ['key' => 'access_token', 'label' => 'Conversions API access token', 'type' => 'secret',
                'help' => 'Same place › Settings › Conversions API › Generate access token. Without it only the browser pixel runs, and ad blockers and iPhones hide many sales.'],
            ['key' => 'test_code', 'label' => 'Test event code', 'type' => 'text', 'placeholder' => 'TEST12345',
                'help' => 'Only while you check the setup: Events Manager › Test events shows the code. Server events then go to that tab instead of your data. Clear it when you\'re done.'],
        ];
    }

    public function ready(): ?string
    {
        $id = trim($this->setting('pixel_id'));
        if ($id === '') {
            return 'Add your Pixel ID.';
        }
        return preg_match('/^\d{6,20}$/', $id) ? null : 'The Pixel ID is a number (only digits), like 123456789012345.';
    }

    public function boot(): void
    {
        $this->on('page.head', fn(string $html, array $page) => $html . $this->browser($page));
        $this->on('page.csp', function (array $csp, array $page) {
            if ($this->pixel($page['store']) !== '') {
                $csp['script'][] = 'https://connect.facebook.net';
                $csp['connect'][] = 'https://www.facebook.com';
                $csp['connect'][] = 'https://connect.facebook.net';
                $csp['img'][] = 'https://www.facebook.com';
                $csp['frame'][] = 'https://www.facebook.com';
            }
            return $csp;
        });

        $this->handle('send', fn(array $p) => $this->send($p));
        $this->post('/studio/modules/meta/test', fn() => $this->testEvent(), ['auth', 'role:admin']);

        // A sale: sent once the order counts (paid, or placed for cash on delivery). The job waits a
        // little after the payment when upsells follow, so the value includes them.
        $this->on('order.paid', function (array $o, array $store) {
            // A subscription's renewal is paid without an ad click: not a new conversion.
            if (empty($o['subscription_id']) && $this->server($store)) {
                $this->queue('send', ['event' => 'Purchase', 'order' => (int) $o['id'], 'store' => (int) $store['id']]);
            }
        });
        // An upsell taken after the sale was already sent to Meta: a Purchase of its own.
        $this->on('order.upsell', function (array $o, array $item, array $store) {
            if ($this->server($store)) {
                $this->queue('send', ['event' => 'Purchase', 'order' => (int) $o['id'], 'store' => (int) $store['id'],
                    'upsell' => ['name' => (string) $item['name'], 'total' => (int) $item['total_minor'], 'product' => (int) ($item['product_id'] ?? 0), 'n' => count($o['items'])]]);
            }
        });
        // A lead form: the event id comes from the form, so the browser's Lead and this one match.
        $this->on('optin', function (array $c, array $step, array $store) {
            if (!$this->server($store)) {
                return;
            }
            $eid = (string) ($_POST['vt_eid'] ?? '');
            $this->queue('send', ['event' => 'Lead', 'customer' => (int) $c['id'], 'store' => (int) $store['id'], 'step' => (int) $step['id'],
                'eid' => preg_match('/^[a-z0-9-]{6,60}$/i', $eid) ? $eid : 'vt-lead-' . $c['id'] . '-' . $step['id'],
                'ip' => client_ip(), 'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400),
                'fbc' => self::cookie('_vfb'), 'fbp' => self::cookie('_fbp'), 'time' => time()]);
        });
    }

    // ---- The browser pixel -----------------------------------------------------------------------

    private function browser(array $page): string
    {
        $store = $page['store'];
        $id = $this->pixel($store);
        if ($id === '' || !empty($page['preview'])) {
            return '';
        }
        $kind = (string) ($page['step']['kind'] ?? '');
        $order = $page['order'] ?? null;
        $match = [];
        if (is_array($order)) {
            // Advanced matching on the thank-you page: the buyer's details, hashed here.
            $match = array_filter(['em' => self::hash(self::email($order['email'] ?? '')), 'ph' => self::hash(self::phone((string) ($order['phone'] ?? ''), self::country($order, $store))),
                'external_id' => $order['customer_id'] ? self::hash('c' . $order['customer_id']) : '']);
        }
        $js = "!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};"
            . "if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;"
            . "s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');"
            . 'fbq("init",' . self::js($id) . ($match ? ',' . self::js($match) : '') . ');fbq("track","PageView");';

        if (in_array($kind, ['sales', 'landing', 'checkout'], true)) {
            $data = ['content_name' => (string) $page['step']['name'], 'content_type' => 'product', 'currency' => $store['currency']];
            if ($p = $this->mainProduct($page['step'])) {
                $data = ['content_name' => (string) $p['name'], 'content_ids' => [(string) $p['id']], 'value' => self::major((int) $p['price_minor'], $store['currency'])] + $data;
            }
            $js .= 'fbq("track",' . ($kind === 'checkout' ? '"InitiateCheckout"' : '"ViewContent"') . ',' . self::js($data) . ');';
        }
        if (is_array($order) && in_array($order['status'], ['paid', 'fulfilled', 'awaiting'], true)) {
            $js .= 'fbq("track","Purchase",' . self::js($this->purchaseData($order)) . ',{eventID:' . self::js('vt-order-' . $order['id']) . '});';
        }
        // Lead: when a lead form is sent, with the id the server uses too.
        $js .= 'document.addEventListener("submit",function(e){var f=e.target;if(!f||!f.action||f.action.indexOf("/_v/optin/")<0)return;'
            . 'var i=f.querySelector("input[name=vt_eid]");fbq("track","Lead",{},i?{eventID:i.value}:{});},true);';
        // The chat (page.js sends vt:track): Contact when a buyer opens WhatsApp or email from it,
        // ChatStart and ChatAnswer as custom events. Never what the buyer typed.
        $js .= 'document.addEventListener("vt:track",function(e){var d=e.detail||{};if(!d.name)return;'
            . 'fbq(d.name==="Contact"?"track":"trackCustom",d.name,d.data||{},d.id?{eventID:d.id}:{});});';
        return '<script>' . $js . '</script>';
    }

    // ---- Server events (Conversions API) --------------------------------------------------------

    private function send(array $p): void
    {
        $store = Publisher::loadStore((int) $p['store']);
        if (!$store || !$this->server($store)) {
            return;
        }
        $event = (string) $p['event'];
        if ($event === 'Purchase') {
            $o = Orders::find((int) $p['order']);
            if (!$o) {
                return;
            }
            $up = $p['upsell'] ?? null;
            if ($up) {
                // Only when the sale itself already went out; otherwise that Purchase includes this upsell.
                $sent = Db::value("SELECT id FROM module_log WHERE module = 'meta' AND kind = 'Purchase' AND ref = ? AND status = 'ok'", ['order:' . $o['id']]);
                if (!$sent) {
                    return;
                }
                $id = 'vt-up-' . $o['id'] . '-' . (int) $up['n'];
                $data = ['currency' => $o['currency'], 'value' => self::major((int) $up['total'], $o['currency']), 'content_type' => 'product',
                    'content_ids' => $up['product'] ? [(string) $up['product']] : [], 'order_id' => (string) $o['number']];
                $ref = 'upsell:' . $o['id'] . '-' . (int) $up['n'];
                $minor = (int) $up['total'];
            } else {
                $id = 'vt-order-' . $o['id'];
                $data = $this->purchaseData($o);
                $ref = 'order:' . $o['id'];
                $minor = (int) $o['total_minor'];
            }
            $att = (array) $o['attribution'];
            $addr = (array) $o['address'];
            [$fn, $ln] = self::names((string) $o['name']);
            $user = [
                'em' => [self::hash(self::email($o['email']))], 'ph' => [self::hash(self::phone((string) $o['phone'], self::country($o, $store)))],
                'fn' => [self::hash($fn)], 'ln' => [self::hash($ln)],
                'ct' => [self::hash(self::squash($addr['city'] ?? ''))], 'st' => [self::hash(self::squash($addr['state'] ?? ''))],
                'zp' => [self::hash(self::squash($addr['postcode'] ?? ''))], 'country' => [self::hash(strtolower((string) ($addr['country'] ?? '')))],
                'external_id' => [$o['customer_id'] ? self::hash('c' . $o['customer_id']) : ''],
                'client_ip_address' => self::ip((string) $o['ip']), 'client_user_agent' => (string) $o['user_agent'],
                'fbc' => (string) ($att['fbc'] ?? ''), 'fbp' => (string) ($att['fbp'] ?? ''),
            ];
            $step = $o['checkout_step_id'] ? Db::one('SELECT slug FROM steps WHERE id = ?', [$o['checkout_step_id']]) : null;
            $url = Publisher::origin($store) . ($step ? Publisher::path($store, $step['slug']) : '/');
            $time = strtotime(($o['paid_at'] ?: $o['created_at']) . ' UTC') ?: time();
            $label = ($up ? 'Upsell on order #' : 'Order #') . $o['number'] . ' · ' . money($minor, $o['currency']);
        } elseif ($event === 'Lead') {
            $c = Db::one('SELECT * FROM customers WHERE id = ?', [(int) $p['customer']]);
            if (!$c) {
                return;
            }
            $id = (string) $p['eid'];
            $data = [];
            [$fn, $ln] = self::names((string) $c['name']);
            $user = [
                'em' => [self::hash(self::email((string) $c['email']))], 'ph' => [self::hash(self::phone((string) $c['phone'], (string) ($c['country'] ?: $store['country'])))],
                'fn' => [self::hash($fn)], 'ln' => [self::hash($ln)], 'external_id' => [self::hash('c' . $c['id'])],
                'client_ip_address' => self::ip((string) $p['ip']), 'client_user_agent' => (string) $p['ua'],
                'fbc' => (string) $p['fbc'], 'fbp' => (string) $p['fbp'],
            ];
            $step = Db::one('SELECT slug FROM steps WHERE id = ?', [(int) $p['step']]);
            $url = Publisher::origin($store) . ($step ? Publisher::path($store, $step['slug']) : '/');
            $time = (int) $p['time'];
            $ref = 'lead:' . $c['id'];
            $label = (string) ($c['email'] ?: $c['name']);
        } else {
            return;
        }

        // Leave out what's empty: Meta rejects empty hashes.
        $user = array_filter(array_map(fn($v) => is_array($v) ? array_values(array_filter($v)) : $v, $user), fn($v) => $v !== '' && $v !== []);
        $body = ['data' => [array_filter(['event_name' => $event, 'event_time' => min(time(), $time), 'event_id' => $id, 'action_source' => 'website',
            'event_source_url' => $url, 'user_data' => $user, 'custom_data' => $data ?: null])], 'access_token' => $this->setting('access_token', '', $store)];
        $test = trim($this->setting('test_code', '', $store));
        if ($test !== '') {
            $body['test_event_code'] = $test;
        }
        $r = $this->capi($this->pixel($store), $body);
        $this->record($event, $ref, $label . ($test !== '' ? ' (test)' : ''), $r, (int) $store['id']);
    }

    /** The custom data of a Purchase: value, currency and what was bought. */
    private function purchaseData(array $o): array
    {
        $ids = [];
        $contents = [];
        foreach ($o['items'] as $i) {
            if ($i['product_id']) {
                $ids[] = (string) $i['product_id'];
                $contents[] = ['id' => (string) $i['product_id'], 'quantity' => (int) $i['qty'], 'item_price' => self::major((int) $i['unit_minor'], $o['currency'])];
            }
        }
        return ['currency' => $o['currency'], 'value' => self::major((int) $o['total_minor'], $o['currency']), 'content_type' => 'product',
            'content_ids' => $ids, 'contents' => $contents, 'num_items' => array_sum(array_map(fn($i) => (int) $i['qty'], $o['items'])), 'order_id' => (string) $o['number']];
    }

    /** POST to the Conversions API. Network trouble and Meta's own outages are tried again later. */
    private function capi(string $pixel, array $body): array
    {
        $r = $this->http('POST', self::GRAPH . '/' . rawurlencode($pixel) . '/events', [], $body);
        if ($r['status'] >= 500 || $r['status'] === 429) {
            throw new \RuntimeException('Meta answered ' . $r['status'] . '; trying again later.');
        }
        return $r;
    }

    private function record(string $event, string $ref, string $label, array $r, int $storeId): void
    {
        if ($r['status'] === 200 && (int) ($r['json']['events_received'] ?? 0) > 0) {
            $this->remember($event, 'ok', $label, $ref, $storeId);
            return;
        }
        $msg = (string) ($r['json']['error']['error_user_msg'] ?? $r['json']['error']['message'] ?? ('HTTP ' . $r['status']));
        $this->remember($event, 'failed', $label . ': ' . mb_substr($msg, 0, 300), $ref, $storeId);
    }

    // ---- Studio -----------------------------------------------------------------------------------

    public function panel(): string
    {
        $store = current_store();
        $sid = (int) $store['id'];
        $pixel = $this->pixel($store);
        $server = $this->server($store);
        $test = trim($this->setting('test_code'));
        $rows = $this->recent(15, $sid);

        $h = '<section class="card"><div class="card-head"><div><h2 class="h3">How it\'s set up</h2><div class="sub">For ' . e($store['name']) . '</div></div></div><div class="card-body"><ul class="ticks syschecks">';
        $h .= '<li class="' . ($pixel ? '' : 'opt') . '">' . icon($pixel ? 'check' : 'info', 'sm') . '<span><b>Browser pixel</b> <span class="muted">'
            . ($pixel ? 'on every published page (page views, views of the offer, the order form, leads and sales)' : 'add the Pixel ID above') . '</span></span></li>';
        $h .= '<li class="' . ($server ? '' : 'opt') . '">' . icon($server ? 'check' : 'info', 'sm') . '<span><b>Server events</b> <span class="muted">'
            . ($server ? 'leads and sales also go straight from this server, so blockers can\'t hide them' : 'add an access token above to send leads and sales from the server too') . '</span></span></li>';
        if ($test !== '') {
            $h .= '<li class="opt">' . icon('info', 'sm') . '<span><b>Test mode</b> <span class="muted">server events go to Test events (code ' . e($test) . '). Clear the code when you\'re done.</span></span></li>';
        }
        $h .= '</ul>';
        if ($server) {
            $h .= '<form method="post" action="' . e(studio_url('modules/meta/test')) . '" class="row" style="margin-top:14px">' . csrf_field()
                . '<button class="btn sm" type="submit"' . ($test === '' ? ' disabled title="Add a test event code first"' : '') . '>' . icon('bolt', 'sm') . 'Send a test event</button>'
                . '<span class="small muted">' . ($test === '' ? 'Add a test event code first, so it doesn\'t count as a real visit.' : 'Then look in Events Manager › Test events.') . '</span></form>';
        }
        $h .= '</div></section>';

        $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Sent from the server</h2><div class="sub">The latest leads and sales sent to Meta for ' . e($store['name']) . '.</div></div></div>';
        if (!$rows) {
            $h .= '<div class="card-body"><p class="small muted">' . ($server ? 'Nothing yet. Leads and sales show here as they come in.' : 'Server events are off.') . '</p></div>';
        } else {
            $h .= '<div class="rows">';
            foreach ($rows as $r) {
                $pill = $r['status'] === 'ok' ? '<span class="pill ok">Sent</span>' : ($r['status'] === 'failed' ? '<span class="pill bad">Failed</span>' : '<span class="pill">Skipped</span>');
                $h .= '<div class="r"><span class="tag">' . e($r['kind']) . '</span><span class="grow small">' . e($r['detail']) . '</span>' . $pill
                    . '<span class="small muted nowrap">' . time_ago($r['created_at']) . '</span></div>';
            }
            $h .= '</div>';
        }
        return $h . '</section>';
    }

    /** A PageView with the test code, to check the token and the pixel from Studio. */
    private function testEvent(): void
    {
        $store = current_store();
        $test = trim($this->setting('test_code'));
        if (!$this->server($store) || $test === '') {
            flash('error', 'Add the access token and a test event code first.');
            redirect(studio_url('modules/meta'));
        }
        $body = ['data' => [['event_name' => 'PageView', 'event_time' => time(), 'event_id' => 'vt-test-' . bin2hex(random_bytes(6)), 'action_source' => 'website',
            'event_source_url' => Publisher::origin($store) . '/', 'user_data' => ['client_ip_address' => client_ip(), 'client_user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400),
                'external_id' => [self::hash('studio-test')]]]], 'access_token' => $this->setting('access_token'), 'test_event_code' => $test];
        try {
            $r = $this->http('POST', self::GRAPH . '/' . rawurlencode($this->pixel($store)) . '/events', [], $body);
        } catch (\Throwable $e) {
            flash('error', 'Meta couldn\'t be reached: ' . $e->getMessage());
            redirect(studio_url('modules/meta'));
        }
        $this->record('Test', 'test', 'Test page view', $r, (int) $store['id']);
        $ok = $r['status'] === 200 && (int) ($r['json']['events_received'] ?? 0) > 0;
        flash($ok ? 'ok' : 'error', $ok ? 'Meta received the test event. It shows in Events Manager › Test events within a minute.'
            : 'Meta said: ' . (string) ($r['json']['error']['error_user_msg'] ?? $r['json']['error']['message'] ?? 'HTTP ' . $r['status']));
        redirect(studio_url('modules/meta'));
    }

    // ---- Helpers ----------------------------------------------------------------------------------

    private function pixel(array $store): string
    {
        $id = trim($this->setting('pixel_id', '', $store));
        return preg_match('/^\d{6,20}$/', $id) ? $id : '';
    }

    /** Server events are on for this store: a pixel and an access token. */
    private function server(array $store): bool
    {
        return $this->pixel($store) !== '' && trim($this->setting('access_token', '', $store)) !== '';
    }

    private static function hash(string $v): string
    {
        return $v === '' ? '' : hash('sha256', $v);
    }

    private static function email(string $v): string
    {
        $v = strtolower(trim($v));
        return filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : '';
    }

    /** Digits with the country code and no + ("60123456789"): a local "012-345 6789" gets the buyer's or the store's code. */
    private static function phone(string $v, string $country): string
    {
        $d = \Venturi\Countries::intl($v, $country);
        return strlen($d) >= 8 ? $d : '';
    }

    /** The buyer's country from the order's address, else the store's (for a local phone number). */
    private static function country(array $o, array $store): string
    {
        $a = is_array($o['address'] ?? null) ? $o['address'] : json_col($o['address'] ?? null);
        return (string) (($a['country'] ?? '') ?: ($store['country'] ?? ''));
    }

    /** First and last name, lower case, letters only. */
    private static function names(string $name): array
    {
        $parts = preg_split('/\s+/u', trim(mb_strtolower($name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $clean = fn(string $s) => (string) preg_replace('/[^\p{L}]/u', '', $s);
        return [$clean($parts[0] ?? ''), count($parts) > 1 ? $clean((string) end($parts)) : ''];
    }

    /** A real IP address, or nothing (Meta refuses 0.0.0.0 and junk). */
    private static function ip(string $v): string
    {
        return $v !== '0.0.0.0' && filter_var($v, FILTER_VALIDATE_IP) ? $v : '';
    }

    private static function squash(string $v): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower(trim($v)));
    }

    private static function major(int $minor, string $currency): float
    {
        return round($minor / 10 ** \Venturi\Money::decimals($currency), 3);
    }

    private static function cookie(string $name): string
    {
        $v = (string) ($_COOKIE[$name] ?? '');
        return strlen($v) < 300 && preg_match('/^[\w\-.]+$/', $v) ? $v : '';
    }

    /** JSON safe to put inside a <script> on the page. */
    private static function js(mixed $v): string
    {
        return (string) json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
