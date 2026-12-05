<?php
// TikTok ads: the TikTok Pixel in the browser, and the same leads and sales sent from this server
// through the Events API, so ad blockers, iOS and closed tabs don't hide them. Browser and server
// events carry the same event id, so TikTok counts each one once.
//
// Browser: a page view on every page, ViewContent on sales and landing pages, InitiateCheckout on
// the order form, Lead when a lead form is sent, Purchase on the thank-you page.
// Server (with an access token): Lead and Purchase, plus a Purchase for an upsell taken after the
// sale was already sent.

declare(strict_types=1);

namespace Pkg\Tiktok;

use Venturi\Db;
use Venturi\Orders;
use Venturi\Publisher;

final class Module extends \Venturi\Module
{
    private const API = 'https://business-api.tiktok.com/open_api/v1.3/event/track/';

    public function fields(): array
    {
        return [
            ['key' => 'pixel_id', 'label' => 'Pixel ID', 'type' => 'text', 'required' => true, 'placeholder' => 'C4ABCDEFGHIJKLMNOPQR',
                'help' => 'TikTok Ads Manager › Tools › Events › Web events › your pixel: the ID under its name (letters and digits).'],
            ['key' => 'access_token', 'label' => 'Events API access token', 'type' => 'secret',
                'help' => 'Same pixel › Settings › Events API › Generate access token. Without it only the browser pixel runs, and ad blockers and iPhones hide many sales.'],
            ['key' => 'test_code', 'label' => 'Test event code', 'type' => 'text', 'placeholder' => 'TEST12345',
                'help' => 'Only while you check the setup: the pixel\'s Test events tab shows the code. Server events then go there instead of your data. Clear it when you\'re done.'],
        ];
    }

    public function ready(): ?string
    {
        $id = trim($this->setting('pixel_id'));
        if ($id === '') {
            return 'Add your Pixel ID.';
        }
        return preg_match('/^[A-Z0-9]{10,30}$/i', $id) ? null : 'The Pixel ID is letters and digits only, like C4ABCDEFGHIJKLMNOPQR.';
    }

    public function boot(): void
    {
        $this->on('page.head', fn(string $html, array $page) => $html . $this->browser($page));
        $this->on('page.csp', function (array $csp, array $page) {
            if ($this->pixel($page['store']) !== '') {
                $csp['script'][] = 'https://analytics.tiktok.com';
                $csp['connect'][] = 'https://analytics.tiktok.com';
                // The pixel also reports the visitor's IPv6 address from here, for better matching.
                $csp['connect'][] = 'https://analytics-ipv6.tiktokw.us';
                $csp['img'][] = 'https://analytics.tiktok.com';
            }
            return $csp;
        });

        $this->handle('send', fn(array $p) => $this->send($p));
        $this->post('/studio/modules/tiktok/test', fn() => $this->testEvent(), ['auth', 'role:admin']);

        $this->on('order.paid', function (array $o, array $store) {
            // A subscription's renewal is paid without an ad click: not a new conversion.
            if (empty($o['subscription_id']) && $this->server($store)) {
                $this->queue('send', ['event' => 'Purchase', 'order' => (int) $o['id'], 'store' => (int) $store['id']]);
            }
        });
        $this->on('order.upsell', function (array $o, array $item, array $store) {
            if ($this->server($store)) {
                $this->queue('send', ['event' => 'Purchase', 'order' => (int) $o['id'], 'store' => (int) $store['id'],
                    'upsell' => ['name' => (string) $item['name'], 'total' => (int) $item['total_minor'], 'product' => (int) ($item['product_id'] ?? 0), 'n' => count($o['items'])]]);
            }
        });
        $this->on('optin', function (array $c, array $step, array $store) {
            if (!$this->server($store)) {
                return;
            }
            $eid = (string) ($_POST['vt_eid'] ?? '');
            $this->queue('send', ['event' => 'Lead', 'customer' => (int) $c['id'], 'store' => (int) $store['id'], 'step' => (int) $step['id'],
                'eid' => preg_match('/^[a-z0-9-]{6,60}$/i', $eid) ? $eid : 'vt-lead-' . $c['id'] . '-' . $step['id'],
                'ip' => client_ip(), 'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400),
                'ttclid' => self::cookie('_vtt'), 'ttp' => self::cookie('_ttp'), 'time' => time()]);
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
        $js = '!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie","holdConsent","revokeConsent","grantConsent"],'
            . 'ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);'
            . 'ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},'
            . 'ttq.load=function(e,n){var r="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=r,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};'
            . 'n=d.createElement("script");n.type="text/javascript",n.async=!0,n.src=r+"?sdkid="+e+"&lib="+t;e=d.getElementsByTagName("script")[0];e.parentNode.insertBefore(n,e)};'
            . 'ttq.load(' . self::js($id) . ');ttq.page();}(window,document,"ttq");';

        if (is_array($order)) {
            // The buyer's details on the thank-you page, hashed here, so TikTok can match the sale to an ad.
            $who = array_filter(['email' => self::hash(self::email($order['email'] ?? '')), 'phone_number' => self::hash(self::phone((string) ($order['phone'] ?? ''), self::country($order, $store))),
                'external_id' => $order['customer_id'] ? self::hash('c' . $order['customer_id']) : '']);
            if ($who) {
                $js .= 'ttq.identify(' . self::js($who) . ');';
            }
        }
        if (in_array($kind, ['sales', 'landing', 'checkout'], true)) {
            $data = ['currency' => $store['currency']];
            if ($p = $this->mainProduct($page['step'])) {
                $price = self::major((int) $p['price_minor'], $store['currency']);
                $data += ['value' => $price, 'content_type' => 'product',
                    'contents' => [['content_id' => (string) $p['id'], 'content_type' => 'product', 'content_name' => (string) $p['name'], 'quantity' => 1, 'price' => $price]]];
            }
            $js .= 'ttq.track(' . ($kind === 'checkout' ? '"InitiateCheckout"' : '"ViewContent"') . ',' . self::js($data) . ');';
        }
        if (is_array($order) && in_array($order['status'], ['paid', 'fulfilled', 'awaiting'], true)) {
            $js .= 'ttq.track("Purchase",' . self::js($this->purchaseData($order)) . ',{event_id:' . self::js('vt-order-' . $order['id']) . '});';
        }
        $js .= 'document.addEventListener("submit",function(e){var f=e.target;if(!f||!f.action||f.action.indexOf("/_v/optin/")<0)return;'
            . 'var i=f.querySelector("input[name=vt_eid]");ttq.track("Lead",{},i?{event_id:i.value}:{});},true);';
        // The chat (page.js sends vt:track): Contact when a buyer opens WhatsApp or email from it,
        // ChatStart and ChatAnswer as custom events. Never what the buyer typed.
        $js .= 'document.addEventListener("vt:track",function(e){var d=e.detail||{};if(d.name)ttq.track(d.name,d.data||{},d.id?{event_id:d.id}:{});});';
        return '<script>' . $js . '</script>';
    }

    // ---- Server events (Events API) -------------------------------------------------------------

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
                $sent = Db::value("SELECT id FROM module_log WHERE module = 'tiktok' AND kind = 'Purchase' AND ref = ? AND status = 'ok'", ['order:' . $o['id']]);
                if (!$sent) {
                    return;
                }
                $id = 'vt-up-' . $o['id'] . '-' . (int) $up['n'];
                $props = ['currency' => $o['currency'], 'value' => self::major((int) $up['total'], $o['currency']), 'content_type' => 'product', 'order_id' => (string) $o['number'],
                    'contents' => $up['product'] ? [['content_id' => (string) $up['product'], 'content_type' => 'product', 'content_name' => (string) $up['name'], 'quantity' => 1]] : []];
                $ref = 'upsell:' . $o['id'] . '-' . (int) $up['n'];
                $minor = (int) $up['total'];
            } else {
                $id = 'vt-order-' . $o['id'];
                $props = $this->purchaseData($o);
                $ref = 'order:' . $o['id'];
                $minor = (int) $o['total_minor'];
            }
            $att = (array) $o['attribution'];
            $user = ['email' => self::hash(self::email($o['email'])), 'phone' => self::hash(self::phone((string) $o['phone'], self::country($o, $store))),
                'external_id' => $o['customer_id'] ? self::hash('c' . $o['customer_id']) : '',
                'ttclid' => (string) ($att['ttclid'] ?? ''), 'ttp' => (string) ($att['ttp'] ?? ''),
                'ip' => self::ip((string) $o['ip']), 'user_agent' => (string) $o['user_agent']];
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
            $props = [];
            $user = ['email' => self::hash(self::email((string) $c['email'])), 'phone' => self::hash(self::phone((string) $c['phone'], (string) ($c['country'] ?: $store['country']))),
                'external_id' => self::hash('c' . $c['id']), 'ttclid' => (string) $p['ttclid'], 'ttp' => (string) $p['ttp'],
                'ip' => self::ip((string) $p['ip']), 'user_agent' => (string) $p['ua']];
            $step = Db::one('SELECT slug FROM steps WHERE id = ?', [(int) $p['step']]);
            $url = Publisher::origin($store) . ($step ? Publisher::path($store, $step['slug']) : '/');
            $time = (int) $p['time'];
            $ref = 'lead:' . $c['id'];
            $label = (string) ($c['email'] ?: $c['name']);
        } else {
            return;
        }

        $body = ['event_source' => 'web', 'event_source_id' => $this->pixel($store), 'data' => [array_filter([
            'event' => $event, 'event_time' => min(time(), $time), 'event_id' => $id,
            'user' => array_filter($user, fn($v) => $v !== ''), 'properties' => $props ?: null, 'page' => ['url' => $url]])]];
        $test = trim($this->setting('test_code', '', $store));
        if ($test !== '') {
            $body['test_event_code'] = $test;
        }
        $r = $this->call($store, $body);
        $this->record($event, $ref, $label . ($test !== '' ? ' (test)' : ''), $r, (int) $store['id']);
    }

    private function purchaseData(array $o): array
    {
        $contents = [];
        foreach ($o['items'] as $i) {
            if ($i['product_id']) {
                $contents[] = ['content_id' => (string) $i['product_id'], 'content_type' => 'product', 'content_name' => (string) $i['name'],
                    'quantity' => (int) $i['qty'], 'price' => self::major((int) $i['unit_minor'], $o['currency'])];
            }
        }
        return ['currency' => $o['currency'], 'value' => self::major((int) $o['total_minor'], $o['currency']), 'content_type' => 'product',
            'contents' => $contents, 'order_id' => (string) $o['number']];
    }

    /** POST to the Events API. Network trouble and TikTok's own outages are tried again later. */
    private function call(array $store, array $body): array
    {
        $r = $this->http('POST', self::API, ['Access-Token: ' . trim($this->setting('access_token', '', $store))], $body);
        if ($r['status'] >= 500 || $r['status'] === 429) {
            throw new \RuntimeException('TikTok answered ' . $r['status'] . '; trying again later.');
        }
        return $r;
    }

    private function record(string $event, string $ref, string $label, array $r, int $storeId): void
    {
        // TikTok answers 200 with "code": 0 when it took the event; any other code says what's wrong.
        if ($r['status'] === 200 && isset($r['json']['code']) && (int) $r['json']['code'] === 0) {
            $this->remember($event, 'ok', $label, $ref, $storeId);
            return;
        }
        $msg = (string) ($r['json']['message'] ?? ('HTTP ' . $r['status']));
        $this->remember($event, 'failed', $label . ': ' . mb_substr($msg, 0, 300), $ref, $storeId);
    }

    // ---- Studio -----------------------------------------------------------------------------------

    public function panel(): string
    {
        $store = current_store();
        $pixel = $this->pixel($store);
        $server = $this->server($store);
        $test = trim($this->setting('test_code'));
        $rows = $this->recent(15, (int) $store['id']);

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
            $h .= '<form method="post" action="' . e(studio_url('modules/tiktok/test')) . '" class="row" style="margin-top:14px">' . csrf_field()
                . '<button class="btn sm" type="submit"' . ($test === '' ? ' disabled title="Add a test event code first"' : '') . '>' . icon('bolt', 'sm') . 'Send a test event</button>'
                . '<span class="small muted">' . ($test === '' ? 'Add a test event code first, so it doesn\'t count as a real visit.' : 'Then look in the pixel\'s Test events tab.') . '</span></form>';
        }
        $h .= '</div></section>';

        $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Sent from the server</h2><div class="sub">The latest leads and sales sent to TikTok for ' . e($store['name']) . '.</div></div></div>';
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

    private function testEvent(): void
    {
        $store = current_store();
        $test = trim($this->setting('test_code'));
        if (!$this->server($store) || $test === '') {
            flash('error', 'Add the access token and a test event code first.');
            redirect(studio_url('modules/tiktok'));
        }
        $body = ['event_source' => 'web', 'event_source_id' => $this->pixel($store), 'test_event_code' => $test, 'data' => [[
            'event' => 'ViewContent', 'event_time' => time(), 'event_id' => 'vt-test-' . bin2hex(random_bytes(6)),
            'user' => array_filter(['ip' => self::ip(client_ip()), 'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400), 'external_id' => self::hash('studio-test')]),
            'page' => ['url' => Publisher::origin($store) . '/']]]];
        try {
            $r = $this->call($store, $body);
        } catch (\Throwable $e) {
            flash('error', 'TikTok couldn\'t be reached: ' . $e->getMessage());
            redirect(studio_url('modules/tiktok'));
        }
        $this->record('Test', 'test', 'Test view', $r, (int) $store['id']);
        $ok = $r['status'] === 200 && (int) ($r['json']['code'] ?? -1) === 0;
        flash($ok ? 'ok' : 'error', $ok ? 'TikTok received the test event. It shows in the pixel\'s Test events tab within a minute.'
            : 'TikTok said: ' . (string) ($r['json']['message'] ?? 'HTTP ' . $r['status']));
        redirect(studio_url('modules/tiktok'));
    }

    // ---- Helpers ----------------------------------------------------------------------------------

    private function pixel(array $store): string
    {
        $id = trim($this->setting('pixel_id', '', $store));
        return preg_match('/^[A-Z0-9]{10,30}$/i', $id) ? $id : '';
    }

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

    /** E.164 with the plus (TikTok hashes "+60123456789"): a local "012-345 6789" gets the buyer's or the store's code. */
    private static function phone(string $v, string $country): string
    {
        $d = \Venturi\Countries::intl($v, $country);
        return strlen($d) >= 8 ? '+' . $d : '';
    }

    /** The buyer's country from the order's address, else the store's (for a local phone number). */
    private static function country(array $o, array $store): string
    {
        $a = is_array($o['address'] ?? null) ? $o['address'] : json_col($o['address'] ?? null);
        return (string) (($a['country'] ?? '') ?: ($store['country'] ?? ''));
    }

    private static function ip(string $v): string
    {
        return $v !== '0.0.0.0' && filter_var($v, FILTER_VALIDATE_IP) ? $v : '';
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

    private static function js(mixed $v): string
    {
        return (string) json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
