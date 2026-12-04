<?php
// Developer API: your own app (or a developer you hire) reads orders, contacts and products and
// marks orders as sent, with a private key made in Studio. JSON in, JSON out, under /api/v1.
//
// Keys look like vtk_<8 letters>_<32 letters>. Only a keyed hash of each key is stored, so the full
// key is shown once, when it's made. A key sees one store or all of them, and only reads unless
// "Allow changes" was on. Each key may make 120 requests a minute.

declare(strict_types=1);

namespace Pkg\Api;

use Venturi\Core;
use Venturi\Crypto;
use Venturi\Db;
use Venturi\Log;
use Venturi\Media;
use Venturi\Orders;
use Venturi\Publisher;
use Venturi\Router;
use Venturi\Throttle;

final class Module extends \Venturi\Module
{
    private const LIMIT = 120;   // requests a minute per key
    private const PAGE = 'modules/api';
    private const KEY_RULE = '/^vtk_[A-Za-z0-9]{8}_[A-Za-z0-9]{32,64}$/';

    /** [method, path under /api/v1, what it gives] for the panel and for "wrong method" answers. */
    private const ENDPOINTS = [
        ['GET', '/stores', 'Your stores'],
        ['GET', '/orders', 'Orders, newest first'],
        ['GET', '/orders/{id}', 'One order'],
        ['POST', '/orders/{id}/fulfill', 'Mark an order sent (needs "Allow changes")'],
        ['GET', '/contacts', 'Contacts, newest first'],
        ['GET', '/contacts/{id}', 'One contact'],
        ['GET', '/products', 'Products'],
    ];

    public function ready(): ?string
    {
        return Db::value('SELECT id FROM api_keys WHERE revoked_at IS NULL LIMIT 1') ? null : 'Make a key below to let an app in.';
    }

    public function boot(): void
    {
        $admin = ['auth', 'role:admin'];
        $this->post('/studio/modules/api/keys', fn() => $this->makeKey(), $admin);
        $this->post('/studio/modules/api/keys/{id}/revoke', fn(string $id) => $this->revoke((int) $id), $admin);

        if (!str_starts_with(path(), '/api/')) {
            return; // the API's own addresses are only needed when one is asked for
        }
        $this->api('GET', '/stores', fn(array $k) => $this->stores($k));
        $this->api('GET', '/orders', fn(array $k) => $this->orders($k));
        $this->api('GET', '/orders/{id}', fn(array $k, string $id) => $this->order($k, (int) $id));
        $this->api('POST', '/orders/{id}/fulfill', fn(array $k, string $id) => $this->fulfill($k, (int) $id), true);
        $this->api('GET', '/contacts', fn(array $k) => $this->contacts($k));
        $this->api('GET', '/contacts/{id}', fn(array $k, string $id) => $this->contact($k, (int) $id));
        $this->api('GET', '/products', fn(array $k) => $this->products($k));
        // Anything else under /api/v1 still answers in the API's JSON shape.
        foreach (['', '/{a}', '/{a}/{b}', '/{a}/{b}/{c}', '/{a}/{b}/{c}/{d}'] as $tail) {
            foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $m) {
                Router::add($m, '/api/v1' . $tail, fn() => $this->unknown());
            }
        }
    }

    // ---- Answering a request -----------------------------------------------------------------

    /** Add an endpoint: the key is checked (and counted) before $fn runs; $fn gets the key row, then the path's parts. */
    private function api(string $method, string $path, callable $fn, bool $write = false): void
    {
        $handler = function (string ...$parts) use ($fn, $write): void {
            $key = $this->authenticate($write);
            try {
                $fn($key, ...$parts);
            } catch (\Throwable $e) {
                Log::error($e);
                self::fail(500, 'server_error', 'Something went wrong on our side. It was written to the error log.');
            }
        };
        $method === 'GET' ? $this->get('/api/v1' . $path, $handler) : $this->post('/api/v1' . $path, $handler);
    }

    /** The key row for the request, or an error answer (401, 403 or 429) that ends it. */
    private function authenticate(bool $write): array
    {
        $raw = self::sentKey();
        if ($raw === '') {
            header('WWW-Authenticate: Bearer');
            self::fail(401, 'unauthorized', 'Send your API key in the Authorization header: "Authorization: Bearer vtk_…". Make a key in Studio › Modules › Developer API.');
        }
        $key = preg_match(self::KEY_RULE, $raw) ? Db::one('SELECT * FROM api_keys WHERE hash = ?', [Crypto::hash($raw, 'api-key')]) : null;
        if (!$key || $key['revoked_at'] !== null) {
            // Wrong keys are counted per address and slowed down; a right key is never held back by them.
            if (Throttle::check('api-bad:' . client_ip(), 30, 600)) {
                header('Retry-After: 600');
                self::fail(429, 'rate_limited', 'Too many tries with a wrong key from this address. Wait 10 minutes.');
            }
            header('WWW-Authenticate: Bearer error="invalid_token"');
            self::fail(401, 'unauthorized', $key ? 'This API key was revoked. Make a new one in Studio.' : 'That API key isn\'t right. Copy it again from where you saved it, or make a new one in Studio.');
        }

        $count = 'api:' . $key['id'];
        $limited = Throttle::check($count, self::LIMIT, 60);
        $row = Db::one('SELECT hits, reset_at FROM throttle WHERE k = ?', [$count]);
        $reset = max(time() + 1, (int) ($row['reset_at'] ?? time() + 60));
        header('X-RateLimit-Limit: ' . self::LIMIT);
        header('X-RateLimit-Remaining: ' . max(0, self::LIMIT - (int) ($row['hits'] ?? 0)));
        header('X-RateLimit-Reset: ' . $reset);
        if ($limited) {
            header('Retry-After: ' . ($reset - time()));
            self::fail(429, 'rate_limited', 'Too many requests: up to ' . self::LIMIT . ' a minute for each key. Try again in ' . ($reset - time()) . ' seconds.');
        }
        if ($write && !in_array('write', explode(',', (string) $key['scopes']), true)) {
            self::fail(403, 'forbidden', 'This key can only read. To make changes, make a key with "Allow changes" on.');
        }
        if (!$key['last_used_at'] || strtotime($key['last_used_at'] . ' UTC') < time() - 60) {
            Db::update('api_keys', ['last_used_at' => now()], 'id = ?', [$key['id']]);
        }
        return $key;
    }

    /** The key sent with the request: "Authorization: Bearer ..." (or X-Api-Key, for hosts that drop Authorization). */
    private static function sentKey(): string
    {
        $h = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($h === '' && function_exists('getallheaders')) {
            foreach ((array) getallheaders() as $name => $value) {
                if (strcasecmp((string) $name, 'Authorization') === 0) {
                    $h = (string) $value;
                }
            }
        }
        if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $h, $m)) {
            return $m[1];
        }
        return trim((string) ($_SERVER['HTTP_X_API_KEY'] ?? ''));
    }

    /** An address under /api/v1 that isn't an endpoint: 405 when only the method is wrong, else 404. */
    private function unknown(): never
    {
        $rest = substr(path(), strlen('/api/v1'));
        $allow = [];
        foreach (self::ENDPOINTS as [$m, $route]) {
            if (preg_match('#^' . str_replace('\{id\}', '\d+', preg_quote($route, '#')) . '/?$#', $rest)) {
                $allow[] = $m;
            }
        }
        if ($allow) {
            header('Allow: ' . implode(', ', array_unique($allow)));
            self::fail(405, 'method_not_allowed', 'Use ' . implode(' or ', array_unique($allow)) . ' for this address.');
        }
        self::fail(404, 'not_found', 'There is no ' . method() . ' ' . path() . ' in this API. The endpoints are listed in Studio › Modules › Developer API.');
    }

    private static function fail(int $status, string $code, string $message): never
    {
        json_out(['error' => ['code' => $code, 'message' => $message]], $status);
    }

    // ---- Endpoints ---------------------------------------------------------------------------

    private function stores(array $key): never
    {
        json_out(['data' => array_values(array_map(fn($s) => [
            'id' => (int) $s['id'], 'name' => $s['name'], 'slug' => $s['slug'], 'currency' => $s['currency'], 'locale' => $s['locale'],
            'country' => $s['country'], 'timezone' => $s['timezone'], 'url' => rtrim(Publisher::stepUrl($s, ''), '/'), 'created_at' => self::iso($s['created_at']),
        ], self::visible($key)))]);
    }

    private function orders(array $key): never
    {
        [$limit, $after] = self::paging();
        $ids = self::scope($key);
        $where = ['store_id IN (' . Db::marks(count($ids)) . ')'];
        $params = $ids;
        $status = array_values(array_filter(array_map('trim', explode(',', (string) input('status')))));
        if ($status) {
            if (array_diff($status, array_keys(Orders::STATUSES))) {
                self::fail(400, 'invalid_request', 'status can be ' . implode(', ', array_keys(Orders::STATUSES)) . ' (several, with commas between).');
            }
            $where[] = 'status IN (' . Db::marks(count($status)) . ')';
            array_push($params, ...$status);
        }
        $number = trim((string) input('number'));
        if ($number !== '') {
            if (!ctype_digit(ltrim($number, '#'))) {
                self::fail(400, 'invalid_request', 'number is the order number, like 1042.');
            }
            $where[] = 'number = ?';
            $params[] = (int) ltrim($number, '#');
        }
        if (($since = self::since()) !== null) {
            $where[] = 'created_at >= ?';
            $params[] = $since;
        }
        if ($after > 0) {
            $where[] = 'id < ?';
            $params[] = $after;
        }
        $rows = Db::all('SELECT * FROM orders WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ' . ($limit + 1), $params);
        self::listPage($rows, $limit, fn($o) => Orders::export($o));
    }

    private function order(array $key, int $id): never
    {
        json_out(['data' => Orders::export(self::findOrder($key, $id))]);
    }

    /** Mark an order sent, the same way Studio's "Mark sent" does (with an optional tracking number). */
    private function fulfill(array $key, int $id): never
    {
        $o = self::findOrder($key, $id);
        if (in_array($o['status'], ['cancelled', 'refunded', 'pending', 'failed', 'abandoned'], true)) {
            self::fail(409, 'conflict', 'Only orders that are paid, or to be paid on delivery, can be marked sent. This one is '
                . strtolower(Orders::STATUSES[$o['status']][0] ?? $o['status']) . '.');
        }
        $sent = input('tracking', null);
        if ($sent !== null && !is_scalar($sent)) {
            self::fail(400, 'invalid_request', 'tracking must be text, like a courier\'s tracking number.');
        }
        $tracking = $sent === null ? (string) $o['tracking'] : mb_substr(trim((string) $sent), 0, 120);
        if ($o['fulfillment'] !== 'fulfilled' || $tracking !== (string) $o['tracking']) {
            Orders::markSent($o, true, $tracking, ['by' => 'API key ' . $key['name']]);
        }
        json_out(['data' => Orders::export((array) Db::one('SELECT * FROM orders WHERE id = ?', [$o['id']]))]);
    }

    private function contacts(array $key): never
    {
        [$limit, $after] = self::paging();
        $ids = self::scope($key);
        $where = ['store_id IN (' . Db::marks(count($ids)) . ')'];
        $params = $ids;
        $q = trim((string) input('q'));
        if ($q !== '') {
            $like = '%' . addcslashes(mb_substr($q, 0, 120), '%_\\') . '%';
            $where[] = '(name LIKE ? OR email LIKE ? OR phone LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (($since = self::since()) !== null) {
            $where[] = 'created_at >= ?';
            $params[] = $since;
        }
        if ($after > 0) {
            $where[] = 'id < ?';
            $params[] = $after;
        }
        $rows = Db::all('SELECT * FROM customers WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ' . ($limit + 1), $params);
        self::listPage($rows, $limit, fn($c) => Orders::exportContact($c));
    }

    private function contact(array $key, int $id): never
    {
        $ids = self::scope($key, false);
        $c = Db::one('SELECT * FROM customers WHERE id = ? AND store_id IN (' . Db::marks(count($ids)) . ')', array_merge([$id], $ids));
        if (!$c) {
            self::fail(404, 'not_found', 'No contact with id ' . $id . '.');
        }
        json_out(['data' => Orders::exportContact($c)]);
    }

    private function products(array $key): never
    {
        [$limit, $after] = self::paging();
        $ids = self::scope($key);
        $params = $ids;
        $sql = 'SELECT p.*, s.currency FROM products p JOIN stores s ON s.id = p.store_id WHERE p.store_id IN (' . Db::marks(count($ids)) . ') AND p.deleted_at IS NULL';
        if ($after > 0) {
            $sql .= ' AND p.id < ?';
            $params[] = $after;
        }
        $rows = Db::all($sql . ' ORDER BY p.id DESC LIMIT ' . ($limit + 1), $params);
        self::listPage($rows, $limit, fn($p) => [
            'id' => (int) $p['id'], 'store_id' => (int) $p['store_id'], 'name' => $p['name'], 'kind' => $p['kind'],
            'price' => (int) $p['price_minor'], 'compare_at' => $p['compare_minor'] !== null ? (int) $p['compare_minor'] : null,
            'currency' => $p['currency'], 'price_text' => money((int) $p['price_minor'], $p['currency']),
            'sku' => $p['sku'] !== '' ? $p['sku'] : null, 'stock' => $p['stock'] !== null ? (int) $p['stock'] : null, 'active' => (bool) $p['active'],
            'image' => $p['image'] !== '' ? self::absolute(Media::url($p['image'])) : null, 'description' => (string) ($p['description'] ?? ''),
            'weight_grams' => $p['weight_g'] !== null ? (int) $p['weight_g'] : null,
            'created_at' => self::iso($p['created_at']), 'updated_at' => self::iso($p['updated_at']),
        ]);
    }

    // ---- Helpers -----------------------------------------------------------------------------

    /** The stores a key may see, by id (one store, or every store that isn't deleted). */
    private static function visible(array $key): array
    {
        $rows = $key['store_id'] !== null
            ? Db::all('SELECT * FROM stores WHERE id = ? AND deleted_at IS NULL', [(int) $key['store_id']])
            : Db::all('SELECT * FROM stores WHERE deleted_at IS NULL ORDER BY id');
        $out = [];
        foreach ($rows as $s) {
            $out[(int) $s['id']] = $s;
        }
        return $out;
    }

    /** The store ids to look in: the ?store= one when the key may see it, else every store the key sees. */
    private static function scope(array $key, bool $filter = true): array
    {
        $visible = self::visible($key);
        $want = $filter ? trim((string) input('store')) : '';
        if ($want !== '') {
            if (!ctype_digit($want) || !isset($visible[(int) $want])) {
                self::fail(404, 'not_found', 'No store with id ' . $want . ($key['store_id'] !== null ? ' for this key: it sees one store only.' : '.'));
            }
            return [(int) $want];
        }
        return array_keys($visible) ?: [0];
    }

    private static function findOrder(array $key, int $id): array
    {
        $ids = self::scope($key, false);
        $o = Db::one('SELECT * FROM orders WHERE id = ? AND store_id IN (' . Db::marks(count($ids)) . ')', array_merge([$id], $ids));
        if (!$o) {
            self::fail(404, 'not_found', 'No order with id ' . $id . '. (The id is not the order number: list orders with ?number=1042 to find one by its number.)');
        }
        return $o;
    }

    /** [limit (1-100, default 50), after (an id: only older rows)]. */
    private static function paging(): array
    {
        return [max(1, min(100, input_int('limit', 50))), max(0, input_int('after', 0))];
    }

    /** A page of a list, newest first. next_after goes in ?after= to get the next page. */
    private static function listPage(array $rows, int $limit, callable $map): never
    {
        $more = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        json_out(['data' => array_map($map, $rows), 'has_more' => $more, 'next_after' => $more ? (int) $rows[count($rows) - 1]['id'] : null]);
    }

    /** ?since= as UTC 'Y-m-d H:i:s' (a date, or a date and time with an optional zone), or null. */
    private static function since(): ?string
    {
        $v = trim((string) input('since'));
        if ($v === '') {
            return null;
        }
        $v = (string) preg_replace('/(T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?) (\d{2}:?\d{2})$/', '$1+$2', $v); // a "+" in an address arrives as a space
        $ok = preg_match('/^(\d{4})-(\d{2})-(\d{2})([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        try {
            $d = $ok ? new \DateTimeImmutable($v, new \DateTimeZone('UTC')) : null;
        } catch (\Throwable) {
            $d = null;
        }
        if (!$d) {
            self::fail(400, 'invalid_request', 'since must be a date like 2026-12-01, or a time like 2026-12-01T09:30:00Z.');
        }
        return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private static function iso(?string $t): ?string
    {
        return $t ? str_replace(' ', 'T', $t) . 'Z' : null;
    }

    /** A path on this site as a full address. */
    private static function absolute(string $path): string
    {
        return preg_match('#^https?://#', $path) ? $path : rtrim((string) preg_replace('#^(https?://[^/]+).*$#', '$1', url()), '/') . $path;
    }

    /** Random letters and digits (a-z, A-Z, 0-9). */
    private static function random(int $length): string
    {
        $abc = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $abc[random_int(0, 61)];
        }
        return $out;
    }

    // ---- Studio actions ----------------------------------------------------------------------

    private function makeKey(): void
    {
        $name = mb_substr(trim((string) input('name')), 0, 80);
        if ($name === '') {
            flash('error', 'Give the key a name, like the app that will use it.');
            redirect(studio_url(self::PAGE));
        }
        $prefix = self::random(8);
        $key = 'vtk_' . $prefix . '_' . self::random(32);
        $id = Db::insert('api_keys', ['store_id' => input('store') === 'all' ? null : store_id(), 'name' => $name, 'prefix' => $prefix,
            'hash' => Crypto::hash($key, 'api-key'), 'scopes' => input_bool('write') ? 'read,write' : 'read', 'created_at' => now()]);
        Core::activity('api.key_created', $name);
        session_start_once();
        $_SESSION['api_new_key'] = ['id' => $id, 'name' => $name, 'key' => $key];
        redirect(studio_url(self::PAGE));
    }

    private function revoke(int $id): void
    {
        $k = $id > 0 ? Db::one('SELECT * FROM api_keys WHERE id = ?', [$id]) : null;
        if (!$k) {
            abort(404, 'No such key');
        }
        if ($k['revoked_at'] === null) {
            Db::update('api_keys', ['revoked_at' => now()], 'id = ?', [$k['id']]);
            Core::activity('api.key_revoked', (string) $k['name']);
        }
        flash('ok', 'Key revoked. Apps using it are locked out now.');
        redirect(studio_url(self::PAGE));
    }

    // ---- The panel in Studio -----------------------------------------------------------------

    public function panel(): string
    {
        session_start_once();
        $new = $_SESSION['api_new_key'] ?? null;
        unset($_SESSION['api_new_key']);
        $store = current_store();
        $stores = array_column(Db::all('SELECT id, name FROM stores WHERE deleted_at IS NULL ORDER BY id'), 'name', 'id');
        $keys = Db::all('SELECT * FROM api_keys ORDER BY revoked_at IS NOT NULL, id DESC');
        $base = rtrim(url('api/v1'), '/');
        $page = studio_url(self::PAGE);
        ob_start();
        ?>
<?php if (is_array($new)): ?>
<div class="card newpass">
  <div class="card-body stack tight">
    <div class="row"><?= icon('check-circle') ?><b>Your key "<?= e($new['name']) ?>" is ready.</b></div>
    <p class="small muted">Copy it now and keep it somewhere safe: it's shown only this once. Anyone who has it can read your orders and contacts.</p>
    <div class="copy"><code id="api-new-key"><?= e($new['key']) ?></code><button class="btn sm ghost icon" type="button" data-copy="#api-new-key" data-copied="Key copied" aria-label="Copy the key"><?= icon('copy', 'sm') ?></button></div>
  </div>
</div>
<?php endif; ?>

<section class="card">
  <div class="card-head"><div><h2 class="h3">Keys</h2><div class="sub">Give each app its own key, so you can lock one out without touching the others.</div></div></div>
  <?php if (!$keys): ?>
    <div class="card-body"><p class="small muted">No keys yet. Make one below, then give it to the app or the developer.</p></div>
  <?php else: ?>
  <div class="rows">
    <?php foreach ($keys as $k):
      $off = $k['revoked_at'] !== null;
      $write = in_array('write', explode(',', (string) $k['scopes']), true); ?>
    <div class="r">
      <span class="grow"><span class="title"><?= e($k['name']) ?></span>
        <span class="sub"><span class="mono">vtk_<?= e($k['prefix']) ?>…</span> · <?= $k['store_id'] !== null ? e($stores[(int) $k['store_id']] ?? 'a deleted store') : 'All stores' ?>
          · made <?= time_ago($k['created_at']) ?> · <?= $off ? 'revoked ' . time_ago($k['revoked_at']) : ($k['last_used_at'] ? 'last used ' . time_ago($k['last_used_at']) : 'not used yet') ?></span></span>
      <span class="pill <?= $off ? 'plain' : ($write ? 'hot' : 'info') ?>"><?= $off ? 'Revoked' : ($write ? 'Read and write' : 'Read') ?></span>
      <?php if (!$off): ?>
        <form method="post" action="<?= e($page . '/keys/' . (int) $k['id'] . '/revoke') ?>" data-confirm="Revoke the key &quot;<?= e($k['name']) ?>&quot;? Apps using it stop working at once. This can't be undone." data-confirm-ok="Revoke"><?= csrf_field() ?>
          <button class="btn sm ghost" type="submit">Revoke</button></form>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<form class="card" method="post" action="<?= e($page . '/keys') ?>" autocomplete="off"><?= csrf_field() ?>
  <div class="card-head"><div><h2 class="h3">Make a key</h2><div class="sub">Name it after the app that will use it.</div></div></div>
  <div class="card-body form-grid">
    <div class="field"><label for="ak-name">Name</label><input class="input" id="ak-name" name="name" required maxlength="80" placeholder="Stock spreadsheet"></div>
    <div class="field"><label for="ak-store">Store it sees</label>
      <select class="select" id="ak-store" name="store"><option value="current">Only <?= e($store['name'] ?? 'this store') ?></option><option value="all">All stores</option></select></div>
    <div class="field full">
      <label class="row between toggle-row" for="ak-write"><span><b>Allow changes</b><span class="help">Lets the app mark orders as sent. Leave it off if the app only reads.</span></span>
        <span class="switch"><input type="checkbox" id="ak-write" name="write" value="1"><span class="track"></span></span></label></div>
  </div>
  <div class="card-foot"><button class="btn primary" type="submit"><?= icon('key') ?>Make the key</button></div>
</form>

<section class="card">
  <div class="card-head"><div><h2 class="h3">Endpoints</h2><div class="sub">Send the key with every request: <span class="mono">Authorization: Bearer vtk_…</span></div></div></div>
  <div class="card-body stack tight">
    <div class="copy"><code id="api-base"><?= e($base) ?></code><button class="btn sm ghost icon" type="button" data-copy="#api-base" data-copied="Address copied" aria-label="Copy the API address"><?= icon('copy', 'sm') ?></button></div>
  </div>
  <div class="rows">
    <?php foreach (self::ENDPOINTS as [$m, $path, $what]): ?>
    <div class="r"><span class="tag mono"><?= e($m) ?></span><span class="grow mono small"><?= e($path) ?></span><span class="small muted"><?= e($what) ?></span></div>
    <?php endforeach; ?>
  </div>
</section>
        <?php
        return (string) ob_get_clean();
    }
}
