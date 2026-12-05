<?php
// Webhooks: tell other apps the moment something happens (a new order, a sale, a refund, a lead).
// Each endpoint gets a POST with JSON, signed the Standard Webhooks way (standardwebhooks.com):
// headers webhook-id, webhook-timestamp and webhook-signature ("v1," + base64 HMAC-SHA256 of
// "id.timestamp.body", keyed with the endpoint's secret), so the receiver can prove it came from here.
//
// Sending happens in the background. A failed delivery is tried again by the job queue (1 min,
// 5 min, 30 min, 2 h, 6 h later: six tries in all), then marked failed. Addresses inside a private
// network are refused when saved and again before every send, and the connection goes to the very
// address that was checked (no second lookup a DNS trick could change).

declare(strict_types=1);

namespace Pkg\Webhooks;

use Venturi\Core;
use Venturi\Crypto;
use Venturi\Db;
use Venturi\Http;
use Venturi\Orders;
use Venturi\Publisher;
use Venturi\Subscriptions;

final class Module extends \Venturi\Module
{
    /** Event => what it means, in plain words. */
    public const EVENTS = [
        'order.created' => 'New order, before it\'s paid',
        'order.paid' => 'Sale: an order is paid',
        'order.upsell' => 'Upsell added to an order',
        'order.status' => 'Order status changes',
        'order.refunded' => 'Order refunded',
        'contact.created' => 'New contact',
        'lead.created' => 'Lead form sent',
        'subscription.started' => 'Subscription or payment plan started',
        'subscription.renewed' => 'Subscription renewed (paid)',
        'subscription.failed' => 'Subscription payment declined or late',
        'subscription.cancelled' => 'Subscription cancelled',
        'subscription.ended' => 'Subscription ended',
    ];

    private const TRIES = 6;       // the job queue gives each job six tries
    private const TIMEOUT = 10;    // seconds an endpoint has to answer
    private const PAGE = 'modules/webhooks';

    public function ready(): ?string
    {
        return Db::value('SELECT id FROM webhooks LIMIT 1') ? null : 'Add your first webhook below.';
    }

    public function boot(): void
    {
        $this->on('checkout.started', fn($o, $store = null) => $this->event('order.created', $store, Orders::export($o)));
        $this->on('order.paid', fn($o, $store = null) => $this->event('order.paid', $store, Orders::export($o)));
        $this->on('order.upsell', fn($o, $item = [], $store = null) => $this->event('order.upsell', $store, Orders::export($o) + ['item' => self::item((array) $item)]));
        $this->on('order.status', fn($o, $from = '', $to = '') => $this->event('order.status', null, Orders::export($o) + ['status_from' => (string) $from, 'status_to' => (string) $to]));
        $this->on('order.refunded', fn($o, $amount = 0, $store = null) => $this->event('order.refunded', $store, Orders::export($o) + ['refund_amount' => (int) $amount]));
        $this->on('contact.created', fn($c, $store = null) => $this->event('contact.created', $store, Orders::exportContact($c)));
        $this->on('optin', fn($c, $step = [], $store = null) => $this->event('lead.created', $store, Orders::exportContact($c) + ['form' => [
            'step_id' => isset($step['id']) ? (int) $step['id'] : null, 'flow_id' => isset($step['flow_id']) ? (int) $step['flow_id'] : null, 'name' => (string) ($step['name'] ?? '')]]));

        foreach (['started', 'cancelled', 'ended'] as $k) {
            $this->on('subscription.' . $k, fn($s, $store = null) => $this->event('subscription.' . $k, $store, ['subscription' => Subscriptions::export((array) $s, $store)]));
        }
        $this->on('subscription.renewed', fn($s, $o = [], $store = null) => $this->event('subscription.renewed', $store, ['subscription' => Subscriptions::export((array) $s, $store), 'order' => Orders::export((array) $o)]));
        $this->on('subscription.failed', fn($s, $reason = '', $store = null) => $this->event('subscription.failed', $store, ['subscription' => Subscriptions::export((array) $s, $store), 'reason' => (string) $reason]));

        $this->handle('deliver', fn(array $p) => $this->deliver((int) ($p['id'] ?? 0), 'job'));
        $this->on('daily', fn() => self::prune());

        $admin = ['auth', 'role:admin'];
        $this->post('/studio/modules/webhooks/add', fn() => $this->add(), $admin);
        $this->post('/studio/modules/webhooks/{id}/toggle', fn(string $id) => $this->toggle((int) $id), $admin);
        $this->post('/studio/modules/webhooks/{id}/test', fn(string $id) => $this->test((int) $id), $admin);
        $this->post('/studio/modules/webhooks/{id}/delete', fn(string $id) => $this->delete((int) $id), $admin);
        $this->post('/studio/modules/webhooks/deliveries/{id}/resend', fn(string $id) => $this->resend((int) $id), $admin);
    }

    // ---- Events ------------------------------------------------------------------------------

    /** Something happened: one delivery per webhook that wants it, sent from the queue. */
    private function event(string $type, mixed $store, array $data): void
    {
        $sid = (int) (is_array($store) ? ($store['id'] ?? 0) : 0) ?: (int) ($data['store_id'] ?? 0);
        $hooks = array_filter(Db::all('SELECT id, events FROM webhooks WHERE active = 1 AND (store_id IS NULL OR store_id = ?)', [$sid]),
            fn($w) => in_array($type, json_col($w['events']), true));
        if (!$hooks) {
            return;
        }
        if (!is_array($store) || !isset($store['name'])) {
            $store = Publisher::loadStore($sid);
        }
        $msg = self::msgId();
        $body = self::body($msg, $type, $sid, (string) ($store['name'] ?? ''), $data);
        foreach ($hooks as $w) {
            $id = Db::insert('webhook_deliveries', ['webhook_id' => (int) $w['id'], 'msg_id' => $msg, 'event' => $type, 'payload' => $body,
                'status' => 'pending', 'attempts' => 0, 'created_at' => now()]);
            $this->queue('deliver', ['id' => $id]);
        }
    }

    /** The JSON every endpoint gets. Amounts are integers in the currency's minor unit (4990 = 49.90). */
    private static function body(string $msg, string $type, int $storeId, string $storeName, array $data): string
    {
        return (string) json_encode(['id' => $msg, 'type' => $type, 'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'store' => ['id' => $storeId, 'name' => $storeName], 'data' => $data],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** An upsell line in the same shape as an order's items. */
    private static function item(array $i): array
    {
        return ['product_id' => !empty($i['product_id']) ? (int) $i['product_id'] : null, 'kind' => (string) ($i['kind'] ?? 'upsell'),
            'name' => (string) ($i['name'] ?? ''), 'qty' => (int) ($i['qty'] ?? 1), 'unit' => (int) ($i['unit_minor'] ?? 0), 'total' => (int) ($i['total_minor'] ?? 0)];
    }

    private static function msgId(): string
    {
        return 'msg_' . bin2hex(random_bytes(12));
    }

    // ---- Sending -----------------------------------------------------------------------------

    /**
     * One try at a delivery. $mode: 'job' (from the queue: a failure throws, so the queue tries
     * again later), 'now' (from Studio: a failure hands the next tries to the queue) or 'once'
     * (a test: no second try). Returns ['ok' => bool, 'code' => ?int, 'why' => string, 'final' => bool].
     */
    private function deliver(int $id, string $mode): array
    {
        $d = Db::one('SELECT * FROM webhook_deliveries WHERE id = ?', [$id]);
        $w = $d ? Db::one('SELECT * FROM webhooks WHERE id = ?', [$d['webhook_id']]) : null;
        if (!$d || !$w || in_array($d['status'], ['delivered', 'failed'], true)) {
            return ['ok' => false, 'code' => null, 'why' => 'There was nothing left to send.', 'final' => true];
        }
        $host = (string) parse_url((string) $w['url'], PHP_URL_HOST);
        $storeId = (int) (json_col($d['payload'])['store']['id'] ?? 0) ?: null;
        if (!$w['active'] && $d['event'] !== 'ping') {
            Db::update('webhook_deliveries', ['status' => 'failed'], 'id = ?', [$id]);
            $this->remember($d['event'], 'skipped', 'Not sent to ' . $host . ': the webhook is switched off.', $d['msg_id'], $storeId);
            return ['ok' => false, 'code' => null, 'why' => 'The webhook is switched off.', 'final' => true];
        }

        $tries = (int) $d['attempts'] + 1;
        $r = $this->send((string) $w['url'], (string) $d['msg_id'], (string) $d['payload'], Crypto::open((string) $w['secret']));
        $code = $r['code'];
        $ok = $code !== null && $code >= 200 && $code < 300;
        $gone = $code === 410; // Standard Webhooks: "gone" means stop sending to it
        $final = $ok || $gone || $r['refused'] || $tries >= self::TRIES || $mode === 'once';

        Db::update('webhook_deliveries', ['status' => $ok ? 'delivered' : ($final ? 'failed' : 'retrying'), 'attempts' => $tries,
            'response_code' => $code, 'delivered_at' => $ok ? now() : null], 'id = ?', [$id]);
        $set = ['last_status' => ($ok ? 'ok' : 'fail') . '|' . ($code ?? 0) . '|' . now()];
        if ($gone) {
            $set['active'] = 0;
        }
        Db::update('webhooks', $set, 'id = ?', [$w['id']]);

        $why = $ok ? '' : ($code !== null ? $host . ' answered ' . $code . ($r['body'] !== '' ? ': ' . $r['body'] : '') . '.' : $r['error']);
        $detail = $ok ? 'Delivered to ' . $host . ' (' . $code . ').'
            : $why . ($gone ? ' The webhook was switched off: 410 means the address is gone.'
                : (!$final ? ' Try ' . $tries . ' of ' . self::TRIES . ', trying again later.' : ($tries > 1 ? ' Gave up after ' . $tries . ' tries.' : '')));
        $this->remember($d['event'], $ok ? 'ok' : 'failed', $detail, (string) $d['msg_id'], $storeId);

        if (!$final) {
            if ($mode === 'job') {
                throw new \RuntimeException($detail);
            }
            $this->queue('deliver', ['id' => $id], 60);
        }
        return ['ok' => $ok, 'code' => $code, 'why' => $why, 'final' => $final];
    }

    /** POST a body, signed. Returns ['code' => ?int, 'body' => start of the answer, 'error' => why there was no answer, 'refused' => bool]. */
    private function send(string $url, string $msgId, string $body, string $secret): array
    {
        $out = ['code' => null, 'body' => '', 'error' => '', 'refused' => false];
        $t = self::target($url);
        if (isset($t['error'])) {
            return ['refused' => true, 'error' => 'Not sent: ' . $t['error']] + $out;
        }
        $ts = time();
        $headers = ['Content-Type: application/json', 'User-Agent: Venturi-Webhooks/' . VENTURI_VERSION, 'Expect:',
            'webhook-id: ' . $msgId, 'webhook-timestamp: ' . $ts, 'webhook-signature: ' . self::sign($secret, $msgId, $ts, $body)];

        if (\Venturi\Demo::on()) {
            return ['error' => 'The public demo sends no webhooks.'] + $out;
        }
        if (!empty($t['mapped'])) {
            // A test install sends this address to a local stand-in (HTTP_TEST_MAP in config.php).
            try {
                $r = Http::request('POST', $url, $headers, $body, self::TIMEOUT);
                return ['code' => (int) $r['status'], 'body' => self::snippet((string) $r['body'])] + $out;
            } catch (\Throwable $e) {
                return ['error' => $e->getMessage()] + $out;
            }
        }

        $answer = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_FOLLOWLOCATION => false, // a redirect counts as a failure: update the address instead
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$answer): int {
                if (strlen($answer) < 2000) {
                    $answer .= substr($chunk, 0, 2000 - strlen($answer));
                }
                return strlen($chunk);
            },
        ]);
        if (!filter_var($t['host'], FILTER_VALIDATE_IP)) {
            // Connect to the addresses just checked, not to whatever a second lookup returns.
            curl_setopt($ch, CURLOPT_RESOLVE, [$t['host'] . ':' . $t['port'] . ':' . implode(',', array_map(fn($ip) => str_contains($ip, ':') ? '[' . $ip . ']' : $ip, $t['ips']))]);
        }
        if (curl_exec($ch) === false) {
            return ['error' => 'No answer from ' . $t['host'] . ': ' . curl_error($ch)] + $out;
        }
        return ['code' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'body' => self::snippet($answer)] + $out;
    }

    /** The webhook-signature header value (Standard Webhooks, symmetric "v1"). */
    public static function sign(string $secret, string $msgId, int $timestamp, string $body): string
    {
        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);
        return 'v1,' . base64_encode(hash_hmac('sha256', $msgId . '.' . $timestamp . '.' . $body, (string) $key, true));
    }

    /**
     * Where an address really goes: ['host', 'port', 'ips'] when it may get webhooks, ['mapped' => true]
     * for a test install's stand-in, or ['error' => why not] (plain words).
     */
    private static function target(string $url): array
    {
        if (self::mapped($url)) {
            return ['mapped' => true];
        }
        $p = parse_url($url);
        if (!is_array($p) || strtolower((string) ($p['scheme'] ?? '')) !== 'https' || empty($p['host'])) {
            return ['error' => 'the address must start with https://'];
        }
        $host = strtolower(trim((string) $p['host'], '[]'));
        $port = (int) ($p['port'] ?? 443);
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            if (!str_contains($host, '.') || preg_match('/(^|\.)(localhost|local|internal|lan|home\.arpa)$/', $host)) {
                return ['error' => $host . ' is a name inside a private network. Webhooks only go to addresses on the internet.'];
            }
            $ips = @gethostbynamel($host) ?: [];
            if (!$ips) {
                foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $rec) {
                    if (!empty($rec['ipv6'])) {
                        $ips[] = (string) $rec['ipv6'];
                    }
                }
            }
            if (!$ips) {
                return ['error' => 'no server answers to ' . $host . '. Check the address for typos.'];
            }
        }
        foreach ($ips as $ip) {
            if (!self::isPublic($ip)) {
                return ['error' => ($ip === $host ? $host . ' is inside a private network' : $host . ' points inside a private network (' . $ip . ')')
                    . '. Webhooks only go to addresses on the internet.'];
            }
        }
        return ['host' => $host, 'port' => $port, 'ips' => array_values(array_unique($ips))];
    }

    /** False for loopback, private, link-local, shared (CGNAT), reserved and other non-internet addresses. */
    private static function isPublic(string $ip): bool
    {
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1]; // an IPv4 address written as IPv6
        }
        if (preg_match('/^(22[4-9]|23\d)\.|^ff/i', $ip)) {
            return false; // multicast
        }
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    /** True when config.php's HTTP_TEST_MAP sends this address to a local stand-in (test installs only). */
    private static function mapped(string $url): bool
    {
        if (defined('HTTP_TEST_MAP') && is_array(HTTP_TEST_MAP)) {
            foreach (HTTP_TEST_MAP as $from => $to) {
                if ($from !== '' && str_starts_with($url, (string) $from)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** The start of an answer, on one line, for the log. */
    private static function snippet(string $body): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags($body)));
        return mb_strlen($text) > 140 ? mb_substr($text, 0, 139) . '…' : $text;
    }

    /** Old deliveries go after 30 days. */
    private static function prune(): void
    {
        Db::run("DELETE FROM webhook_deliveries WHERE created_at < ? AND status IN ('delivered', 'failed')", [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
    }

    // ---- Studio actions ----------------------------------------------------------------------

    private function add(): void
    {
        $url = trim((string) input('url'));
        $note = mb_substr(trim((string) input('note')), 0, 120);
        $events = array_values(array_intersect(array_keys(self::EVENTS), array_map('strval', (array) input('events', []))));
        $error = null;
        if ($url === '' || strlen($url) > 500 || !filter_var($url, FILTER_VALIDATE_URL)) {
            $error = 'That address doesn\'t look right. Paste the whole thing, starting with https://.';
        } elseif (isset(($t = self::target($url))['error'])) {
            $error = 'That address can\'t get webhooks: ' . $t['error'];
        } elseif (!$events) {
            $error = 'Tick at least one event to send.';
        }
        if ($error !== null) {
            keep_old();
            flash('error', $error);
            redirect(studio_url(self::PAGE));
        }
        $secret = 'whsec_' . base64_encode(random_bytes(24));
        Db::insert('webhooks', ['store_id' => input('store') === 'all' ? null : store_id(), 'url' => $url, 'note' => $note,
            'secret' => Crypto::seal($secret), 'events' => $events, 'active' => 1, 'last_status' => '', 'created_at' => now()]);
        Core::activity('webhook.created', (string) parse_url($url, PHP_URL_HOST));
        flash('ok', 'Webhook added. Send a test to check that it arrives.');
        redirect(studio_url(self::PAGE));
    }

    private function toggle(int $id): void
    {
        $w = self::find($id);
        $on = input_bool('on');
        Db::update('webhooks', ['active' => $on ? 1 : 0], 'id = ?', [$w['id']]);
        $msg = $on ? 'Webhook on: events go to it again.' : 'Webhook paused: nothing is sent to it until you turn it back on.';
        if (wants_json()) {
            json_out(['message' => $msg]);
        }
        flash('ok', $msg);
        redirect(studio_url(self::PAGE));
    }

    /** A "ping" sent right away, so the answer shows at once. */
    private function test(int $id): void
    {
        $w = self::find($id);
        $store = ($w['store_id'] ? Publisher::loadStore((int) $w['store_id']) : null) ?? current_store();
        $msg = self::msgId();
        $did = Db::insert('webhook_deliveries', ['webhook_id' => (int) $w['id'], 'msg_id' => $msg, 'event' => 'ping',
            'payload' => self::body($msg, 'ping', (int) ($store['id'] ?? 0), (string) ($store['name'] ?? ''), ['message' => 'A test from Venturi. If you can read this, your webhook works.']),
            'status' => 'pending', 'attempts' => 0, 'created_at' => now()]);
        $r = $this->deliver($did, 'once');
        flash($r['ok'] ? 'ok' : 'error', $r['ok'] ? 'Test delivered: the endpoint answered ' . $r['code'] . '.' : 'The test didn\'t get through. ' . $r['why']);
        redirect(studio_url(self::PAGE));
    }

    private function delete(int $id): void
    {
        $w = self::find($id);
        Db::run('DELETE FROM webhook_deliveries WHERE webhook_id = ?', [$w['id']]);
        Db::run('DELETE FROM webhooks WHERE id = ?', [$w['id']]);
        Core::activity('webhook.deleted', (string) parse_url((string) $w['url'], PHP_URL_HOST));
        flash('ok', 'Webhook deleted. Nothing more is sent to it.');
        redirect(studio_url(self::PAGE));
    }

    /** Send a delivery again: same message id (so the receiver can spot a repeat), tried once now, then by the queue. */
    private function resend(int $id): void
    {
        $d = Db::one('SELECT * FROM webhook_deliveries WHERE id = ?', [$id]);
        if (!$d) {
            abort(404);
        }
        $w = self::find((int) $d['webhook_id']);
        if ($d['status'] === 'pending') {
            flash('info', 'That one is about to go out already.');
            redirect(studio_url(self::PAGE));
        }
        if ($d['status'] === 'retrying') {
            // Its own retries stop: the new delivery takes over.
            Db::update('webhook_deliveries', ['status' => 'failed'], 'id = ?', [$d['id']]);
        }
        $new = Db::insert('webhook_deliveries', ['webhook_id' => (int) $w['id'], 'msg_id' => $d['msg_id'], 'event' => $d['event'], 'payload' => $d['payload'],
            'status' => 'pending', 'attempts' => 0, 'created_at' => now()]);
        $r = $this->deliver($new, $d['event'] === 'ping' ? 'once' : 'now');
        if ($r['ok']) {
            flash('ok', 'Sent again: the endpoint answered ' . $r['code'] . '.');
        } else {
            flash('error', 'Not delivered. ' . $r['why'] . ($r['final'] ? '' : ' It will be tried again in the background.'));
        }
        redirect(studio_url(self::PAGE));
    }

    private static function find(int $id): array
    {
        $w = $id > 0 ? Db::one('SELECT * FROM webhooks WHERE id = ?', [$id]) : null;
        if (!$w) {
            abort(404, 'No such webhook', 'It may have been deleted already.');
        }
        return $w;
    }

    // ---- The panel in Studio -----------------------------------------------------------------

    public function panel(): string
    {
        $store = current_store();
        $stores = array_column(Db::all('SELECT id, name FROM stores WHERE deleted_at IS NULL ORDER BY id'), 'name', 'id');
        $hooks = Db::all('SELECT * FROM webhooks ORDER BY id');
        $sent = Db::all('SELECT d.id, d.event, d.status, d.attempts, d.response_code, d.created_at, w.url, w.note
            FROM webhook_deliveries d JOIN webhooks w ON w.id = d.webhook_id ORDER BY d.id DESC LIMIT 25');
        $oldEvents = (array) old('events', ['order.paid']);
        $base = studio_url(self::PAGE);
        $host = fn(string $url) => (string) (parse_url($url, PHP_URL_HOST) ?: $url);
        $tries = fn(int $n) => $n . ' ' . ($n === 1 ? 'try' : 'tries');
        ob_start();
        ?>
<section class="card">
  <div class="card-head"><div><h2 class="h3">Your webhooks</h2><div class="sub">Each address gets a signed POST with JSON the moment one of its events happens.</div></div></div>
  <?php if (!$hooks): ?>
    <div class="card-body"><p class="small muted">None yet. Add one below: paste the address Zapier, Make, n8n or your own app gives you.</p></div>
  <?php else: ?>
  <div class="rows">
    <?php foreach ($hooks as $w):
      $wid = (int) $w['id'];
      [$st, $code, $at] = array_pad(explode('|', (string) $w['last_status'], 3), 3, '');
      $label = $w['note'] !== '' ? $w['note'] : $host($w['url']); ?>
    <div class="r" style="align-items:flex-start">
      <div class="grow stack tight">
        <div><div class="title"><?= e($label) ?></div><div class="sub mono"><?= e($w['url']) ?></div></div>
        <div class="chips"><?php foreach (json_col($w['events']) as $ev): ?><span class="tag mono"><?= e($ev) ?></span><?php endforeach; ?></div>
        <div class="row wraps small muted">
          <span><?= $w['store_id'] ? 'Only ' . e($stores[(int) $w['store_id']] ?? 'a deleted store') : 'Every store' ?></span><span aria-hidden="true">·</span>
          <?php if (!$w['active']): ?><span class="pill">Paused</span><?php endif; ?>
          <?php if ($st === 'ok'): ?><span class="pill ok">Delivered</span><span><?= e($code) ?> · <?= time_ago($at) ?></span>
          <?php elseif ($st === 'fail'): ?><span class="pill bad">Failed</span><span><?= $code !== '0' ? e($code) : 'No answer' ?> · <?= time_ago($at) ?></span>
          <?php else: ?><span>Nothing sent yet</span><?php endif; ?>
        </div>
        <details class="small">
          <summary class="linkish">Signing secret</summary>
          <div class="copy" style="margin-top:8px"><code id="whsec-<?= $wid ?>"><?= e(Crypto::open((string) $w['secret'])) ?></code>
            <button class="btn sm ghost icon" type="button" data-copy="#whsec-<?= $wid ?>" data-copied="Secret copied" aria-label="Copy the signing secret"><?= icon('copy', 'sm') ?></button></div>
          <p class="muted" style="margin:6px 0 0">Your app uses it to check that each delivery came from here. Keep it private, like a password.</p>
        </details>
        <div class="row wraps">
          <form method="post" action="<?= e($base . '/' . $wid . '/test') ?>"><?= csrf_field() ?><button class="btn sm" type="submit"><?= icon('bolt', 'sm') ?>Send a test</button></form>
          <form method="post" action="<?= e($base . '/' . $wid . '/delete') ?>" data-confirm="Delete the webhook to <?= e($host($w['url'])) ?>? It stops getting events right away." data-confirm-ok="Delete"><?= csrf_field() ?>
            <button class="btn sm ghost" type="submit"><?= icon('trash', 'sm') ?>Delete</button></form>
        </div>
      </div>
      <form method="post" action="<?= e($base . '/' . $wid . '/toggle') ?>" data-fetch data-reload><?= csrf_field() ?>
        <label class="switch" title="<?= $w['active'] ? 'Pause' : 'Turn on' ?>"><input type="checkbox" name="on" value="1"<?= $w['active'] ? ' checked' : '' ?> data-autosubmit aria-label="Send to <?= e($label) ?>"><span class="track"></span></label>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<form class="card" method="post" action="<?= e($base . '/add') ?>" autocomplete="off"><?= csrf_field() ?>
  <div class="card-head"><div><h2 class="h3">Add a webhook</h2><div class="sub">Paste the address your app gives you. It must start with https://.</div></div></div>
  <div class="card-body form-grid">
    <div class="field full"><label for="wh-url">Address</label>
      <input class="input" id="wh-url" type="url" name="url" required maxlength="500" placeholder="https://hooks.zapier.com/hooks/catch/…" value="<?= e((string) old('url')) ?>"></div>
    <div class="field"><label for="wh-note">Note</label>
      <input class="input" id="wh-note" name="note" maxlength="120" placeholder="Sales to Google Sheets" value="<?= e((string) old('note')) ?>"><span class="help">Only you see it.</span></div>
    <div class="field"><label for="wh-store">Store</label>
      <select class="select" id="wh-store" name="store">
        <option value="current">Only <?= e($store['name'] ?? 'this store') ?></option>
        <option value="all"<?= old('store') === 'all' ? ' selected' : '' ?>>Every store</option>
      </select><span class="help">Every store includes stores you add later.</span></div>
    <div class="field full"><span class="flabel">Events to send</span>
      <div class="checks" style="max-height:none">
        <?php foreach (self::EVENTS as $ev => $what): ?>
          <label class="check"><input type="checkbox" name="events[]" value="<?= e($ev) ?>"<?= in_array($ev, $oldEvents, true) ? ' checked' : '' ?>><span><?= e($what) ?></span><span class="muted mono small"><?= e($ev) ?></span></label>
        <?php endforeach; ?>
      </div>
      <span class="help">Cash on delivery and bank transfer orders count as a sale when they're placed. Their payment shows up later as a status change.</span></div>
  </div>
  <div class="card-foot"><button class="btn primary" type="submit"><?= icon('plus') ?>Add webhook</button></div>
</form>

<section class="card">
  <div class="card-head"><div><h2 class="h3">Recent deliveries</h2><div class="sub">The last 25, newest first. One that fails is tried again, six tries over about 9 hours.</div></div></div>
  <?php if (!$sent): ?>
    <div class="card-body"><p class="small muted">Nothing sent yet. Send a test to see one here.</p></div>
  <?php else: ?>
  <div class="rows">
    <?php foreach ($sent as $d):
      $pill = match ($d['status']) { 'delivered' => ['ok', 'Delivered'], 'retrying' => ['warn', 'Trying again'], 'failed' => ['bad', 'Failed'], default => ['', 'Waiting'] }; ?>
    <div class="r">
      <span class="tag mono"><?= e($d['event']) ?></span>
      <span class="grow"><span class="title small"><?= e($d['note'] !== '' ? $d['note'] : $host($d['url'])) ?></span>
        <span class="sub"><?= $d['status'] === 'pending' ? 'About to go out' : ($d['response_code'] !== null ? 'HTTP ' . (int) $d['response_code'] : 'No answer') . ' · ' . $tries((int) $d['attempts']) ?> · <?= time_ago($d['created_at']) ?></span></span>
      <span class="pill <?= $pill[0] ?>"><?= $pill[1] ?></span>
      <?php if ($d['status'] !== 'pending'): ?>
        <form method="post" action="<?= e($base . '/deliveries/' . (int) $d['id'] . '/resend') ?>"><?= csrf_field() ?><button class="btn sm ghost" type="submit"><?= icon('refresh', 'sm') ?>Send again</button></form>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
        <?php
        return (string) ob_get_clean();
    }
}
