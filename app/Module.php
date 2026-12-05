<?php
// The base of every module: an optional feature you turn on in Studio > Modules (split tests, ad
// platform events, webhooks, the developer API, coupons, WhatsApp...). A module is a package like a
// payment method: venturi.json with "type": "module", module.php and icon.svg. A module that is off
// is never loaded, so it costs nothing. docs/MODULES.md lists the hooks.

declare(strict_types=1);

namespace Venturi;

abstract class Module
{
    private array $manifest = [];
    private array $saved = [];

    /** Settings form, same field format as PaymentGateway::fields(). */
    public function fields(): array
    {
        return [];
    }

    /** Runs on every request while the module is on: register hooks, routes and blocks here. */
    public function boot(): void
    {
    }

    /** Runs once when the admin turns the module on (create things it needs). */
    public function enabled(): void
    {
    }

    /** Runs once when the admin turns the module off (stop what runs outside boot(), like a file public/index.php reads). */
    public function disabled(): void
    {
    }

    /** Null when the module is set up; otherwise what is missing, shown on its card. */
    public function ready(): ?string
    {
        return null;
    }

    /**
     * Extra HTML on the module's page in Studio, under its settings (a list of deliveries, keys,
     * codes...). Escape what you print with e(). Forms post to routes the module adds in boot();
     * include csrf_field() in each.
     */
    public function panel(): string
    {
        return '';
    }

    // ---- Tools -------------------------------------------------------------------------------

    /**
     * A saved setting. In a module with "scope": "store" (each store has its own settings, like an
     * ad account), pass the store the hook gave you; in Studio it defaults to the store being edited.
     */
    protected function setting(string $key, string $default = '', array|int|null $store = null): string
    {
        $saved = $this->saved;
        if ($this->perStore()) {
            $sid = is_array($store) ? (int) ($store['id'] ?? 0) : (int) $store;
            if (!$sid && PHP_SAPI !== 'cli') {
                $sid = (int) (current_store()['id'] ?? 0);
            }
            $saved = (array) ($this->saved['_stores'][$sid] ?? []);
        }
        if (array_key_exists($key, $saved)) {
            return (string) $saved[$key];
        }
        foreach ($this->fields() as $f) {
            if (($f['key'] ?? null) === $key && isset($f['default'])) {
                return (string) $f['default'];
            }
        }
        return $default;
    }

    /** True when each store keeps its own settings ("scope": "store" in venturi.json). */
    final public function perStore(): bool
    {
        return ($this->manifest['scope'] ?? '') === 'store';
    }

    /** Run work in the background (sending to an outside service): register it in boot() ... */
    protected function handle(string $job, callable $fn): void
    {
        Jobs::handle($this->id() . '.' . $job, $fn);
    }

    /**
     * ... and queue it from a hook, so the buyer's page never waits. Throw in the job to try again
     * later, up to $tries times in all (1 min, 5 min, 30 min, 2 h, 6 h apart).
     */
    protected function queue(string $job, array $payload = [], int $delaySeconds = 0, int $tries = 6): void
    {
        Jobs::push($this->id() . '.' . $job, $payload, $delaySeconds, max(1, min(20, $tries)));
    }

    /**
     * Note what the module did, for its panel in Studio ("Purchase sent", "Delivery failed: 500").
     * $status: 'ok', 'failed' or 'skipped'. Old lines are cleared after 30 days.
     */
    protected function remember(string $kind, string $status, string $detail = '', string $ref = '', ?int $storeId = null): void
    {
        try {
            Db::insert('module_log', ['module' => $this->id(), 'store_id' => $storeId, 'kind' => mb_substr($kind, 0, 40), 'ref' => mb_substr($ref, 0, 80),
                'status' => in_array($status, ['ok', 'failed', 'skipped'], true) ? $status : 'ok', 'detail' => mb_substr($detail, 0, 500), 'created_at' => now()]);
        } catch (\Throwable $e) {
            Log::error($e);
        }
    }

    /** The latest lines remember() wrote, newest first (for one store, or all). */
    protected function recent(int $limit = 20, ?int $storeId = null): array
    {
        return $storeId === null
            ? Db::all('SELECT * FROM module_log WHERE module = ? ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)), [$this->id()])
            : Db::all('SELECT * FROM module_log WHERE module = ? AND store_id = ? ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)), [$this->id(), $storeId]);
    }

    /**
     * The product a flow sells: the first product on its order form (the step itself when it is the
     * order form). For "viewed the offer" and "started checkout" events. Null when there is none.
     * Returns id, name, price_minor.
     */
    protected function mainProduct(array $step): ?array
    {
        $form = ($step['kind'] ?? '') === 'checkout' ? $step
            : Db::one("SELECT * FROM steps WHERE flow_id = ? AND kind = 'checkout' AND deleted_at IS NULL ORDER BY position LIMIT 1", [(int) ($step['flow_id'] ?? 0)]);
        $id = $form ? (int) (Checkout::settings($form)['products'][0] ?? 0) : 0;
        return $id ? Db::one('SELECT id, name, price_minor FROM products WHERE id = ? AND store_id = ? AND deleted_at IS NULL', [$id, (int) $form['store_id']]) : null;
    }

    protected function on(string $hook, callable $fn, int $priority = 10): void
    {
        Hooks::on($hook, $fn, $priority, 'module:' . $this->id());
    }

    protected function get(string $path, callable $fn, array $guards = []): void
    {
        Router::get($path, $fn, $guards);
    }

    protected function post(string $path, callable $fn, array $guards = []): void
    {
        Router::post($path, $fn, $guards);
    }

    protected function http(string $method, string $url, array $headers = [], array|string|null $body = null): array
    {
        return Http::request($method, $url, $headers, $body);
    }

    protected function log(string $message, string $level = 'warning'): void
    {
        Log::write($level, $this->name() . ': ' . $message);
    }

    // ---- Filled in by Venturi ----------------------------------------------------------------

    final public function id(): string
    {
        return (string) ($this->manifest['id'] ?? '');
    }

    final public function name(): string
    {
        return (string) ($this->manifest['name'] ?? $this->id());
    }

    final public function manifest(): array
    {
        return $this->manifest;
    }

    /** @internal */
    final public function bind(array $manifest, array $settings): static
    {
        $this->manifest = $manifest;
        $this->saved = $settings;
        return $this;
    }
}
