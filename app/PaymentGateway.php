<?php
// The base of every payment method. A payment method is a package: a folder (or a zip uploaded in
// Studio > Payments) holding venturi.json, gateway.php and icon.svg. docs/PAYMENT_PACKAGE_BLUEPRINT.md
// explains it step by step; Studio > Payments > "Make one with AI" gives that guide ready to paste.
//
// A gateway only talks to its payment service. Venturi does the rest the same way for every one:
// it makes the order, checks that what the gateway confirms is exactly that payment's amount and
// currency, marks it paid once, runs upsells, sends emails, webhooks and ad events.

declare(strict_types=1);

namespace Venturi;

// BLUEPRINT:BEGIN
/**
 * Every payment method extends this class, in gateway.php:
 *
 *   namespace Pkg\YourId;                 // the package id in StudlyCase: "mercado-pago" => MercadoPago
 *   final class Gateway extends \Venturi\PaymentGateway { ... }
 *
 * The package's id, name, currencies and capabilities come from its venturi.json.
 */
abstract class PaymentGateway
{
    private array $manifest = [];
    private array $saved = [];

    // ---- What the admin fills in ------------------------------------------------------------

    /**
     * The settings form shown in Studio > Payments. A list of fields, each:
     *   'key'         => 'secret_key'        lowercase letters, digits and _
     *   'label'       => 'Secret key'
     *   'type'        => 'text' | 'secret' | 'textarea' | 'toggle' | 'select' | 'switches'
     *                    secret: hidden while typed, stored encrypted; toggle: '1' or '0';
     *                    select: add 'options' => ['value' => 'Label', ...]
     *                    switches: a list the admin turns on and off, every one on until turned
     *                    off; add 'options' as for select (values: letters, digits, _ . -). An
     *                    option may also be ['label' => 'FPX online banking', 'help' => 'All
     *                    Malaysian banks', 'buyer' => 'FPX']. Read it with $this->switchedOn('key')
     *                    and $this->switchedOff('key'); 'required' => true keeps one on at least.
     *   'help'        => 'Developers > API keys in your dashboard'   (optional)
     *   'default'     => ''                                         (optional)
     *   'placeholder' => 'sk_live_...'                               (optional)
     *   'when'        => 'mode=advanced'  shown only while the field "mode" is "advanced"
     *                    ('mode' alone: while it isn't empty or 0)  (optional)
     *   'optional'    => false   don't call a field that isn't 'required' optional: something you
     *                    offer needs it, though buyers can pay without it  (optional)
     * Every gateway also gets a "Test mode" switch: read it with $this->testMode().
     * Read a saved value with $this->setting('secret_key').
     *
     * Ways to pay: when the service can be told which of its ways to show (card, online banking,
     * e-wallets...), add a 'switches' field with the key 'ways', and send the service only what
     * $this->switchedOn('ways') allows, or nothing at all while $this->switchedOff('ways') is
     * empty, so it shows every way the admin's account has. Give each option a short 'buyer'
     * name: the order form then calls the method by the ways that are on ("Card or FPX").
     */
    public function fields(): array
    {
        return [];
    }

    /**
     * Null when the method is ready to take payments; otherwise one short sentence saying what is
     * missing ("Add your secret key."). Checkout only offers methods that are ready.
     */
    public function ready(): ?string
    {
        foreach ($this->fields() as $f) {
            if (empty($f['required']) || !$this->shown($f)) {
                continue;
            }
            if (($f['type'] ?? '') === 'switches') {
                if (!$this->switchedOn($f['key'])) {
                    return 'Turn on at least one in ' . ($f['label'] ?? $f['key']) . '.';
                }
            } elseif (trim($this->setting($f['key'])) === '') {
                return 'Fill in ' . ($f['label'] ?? $f['key']) . '.';
            }
        }
        return null;
    }

    /**
     * Short names of the ways to pay the service will show, when the admin turned some off
     * (['Card', 'FPX']); [] while every way is on, or when more than four are. The order form's default
     * name is made from it.
     * Read from a 'switches' field with the key 'ways'; override it for anything else.
     */
    public function ways(): array
    {
        foreach ($this->fields() as $f) {
            if (($f['key'] ?? '') !== 'ways' || ($f['type'] ?? '') !== 'switches' || !$this->shown($f) || !$this->switchedOff('ways')) {
                continue;
            }
            $names = [];
            foreach ($this->switchedOn('ways') as $v) {
                $o = $f['options'][$v];
                $names[] = is_array($o) ? (string) ($o['buyer'] ?? $o['label'] ?? $v) : (string) $o;
            }
            $names = array_values(array_unique(array_filter($names, fn($n) => trim($n) !== '')));
            // A long list helps no buyer (and the service shows only the ways that fit each order anyway):
            // past four, the package's own name stays.
            return count($names) <= 4 ? $names : [];
        }
        return [];
    }

    // ---- Taking a payment -------------------------------------------------------------------

    /**
     * Start a payment, when a buyer picks this method and presses Pay. $payment holds:
     *   'payment_id'   Venturi's code for this payment, unique, letters, digits and - only
     *                  (e.g. 'VT-1042-7'). Send it to the service as your reference, so it comes
     *                  back in the service's confirmations.
     *   'order'        the order number buyers see ('1042')
     *   'amount'       the amount in major units, as text with the currency's decimals
     *                  ('49.90'; '5000' for JPY; '1.500' for KWD)
     *   'amount_minor' the same in minor units, an integer (4990; 5000; 1500)
     *   'currency'     ISO 4217 code, upper case ('MYR')
     *   'description'  what is being bought ('Glow Serum + 1 more')
     *   'items'        [['name' => ..., 'qty' => 1, 'unit_minor' => 4990, 'total_minor' => 4990], ...]
     *   'customer'     ['name' => .., 'email' => .., 'phone' => .., 'address' => ['line1', 'line2',
     *                   'city', 'state', 'postcode', 'country' (ISO 3166 alpha-2)]]
     *   'return_url'   where the service must send the buyer back, paid or not
     *   'cancel_url'   where to send a buyer who cancels
     *   'notify_url'   where the service must send its server-to-server notifications (webhooks)
     *   'save_method'  true when one-click upsells follow: save the card for later if you can
     *   'test'         true in test mode: use the service's sandbox
     *   'store'        ['name' => .., 'country' => ..]
     *   'locale'       the buyer's language ('en', 'ms', ...)
     *   'on_page'      true when the buyer pays in your own form on the order form (see onPage())
     *
     * Return ['url' => the service's payment page, 'reference' => the service's id for this
     * payment (or null)]. Venturi keeps the reference and sends the buyer to the url.
     * With 'on_page', return ['browser' => [...], 'reference' => ...] instead: what your form.js
     * needs to finish this one payment. Only this buyer's browser gets it, and nothing keeps it.
     * Throw an exception when the payment can't start: the buyer sees "Could not start the
     * payment, try again or pick another method", and your message goes to the error log.
     */
    abstract public function start(array $payment): array;

    /**
     * Read a buyer coming back (kind 'return') or a notification from the service (kind 'notify'),
     * and say what it proves. $request holds:
     *   'kind'        'return' or 'notify'
     *   'query'       the address's query fields ($_GET)
     *   'post'        the form fields ($_POST; a JSON body is decoded into it too)
     *   'body'        the raw request body, exactly as sent (for signatures over the body)
     *   'headers'     the request headers, names in lower case
     *   'payment_id'  for a return: the payment_id from return_url (else '')
     *   'reference'   for a return: the reference start() returned for it (else null)
     *
     * Return null when it proves nothing (no valid signature, a payment the service doesn't know).
     * Otherwise return:
     *   ['payment_id' => .. (or '' when the service sends back only its own id: Venturi then finds
     *                    the payment by the 'reference' start() returned for it),
     *    'status' => 'paid' | 'pending' | 'failed' | 'cancelled',
     *    'amount_minor' => the amount paid in minor units, 'currency' => its ISO code,
     *    'reference' => the service's id for the payment,
     *    'saved_method' => (optional) what chargeSaved() needs later, e.g. "cus_123|pm_456"]
     *
     * Say 'paid' only for a payment you verified with the service itself: a valid signature made
     * with a secret only the service and this site know, or the service's API asked directly with
     * your secret key. Never trust the fields of a return address on their own: anyone can type
     * an address. Venturi then checks amount and currency against the payment, and marks it paid
     * only once, so the same notification arriving twice is harmless.
     */
    abstract public function confirm(array $request): ?array;

    /**
     * For services that send every buyer back to one fixed address, set once in their dashboard
     * (venturi.json lists "fixed_return" in capabilities, and Studio shows that address to paste):
     * the payment_id a buyer coming back names, read from the fields the service added ($request
     * as in confirm(), kind 'return'). '' when there is none. Venturi then asks confirm() what the
     * return proves, as for any other. An address every buyer shares has no key of its own, so here
     * confirm() must check the service's signature on the fields of the return, and answer null
     * without a valid one: that is what tells the buyer from someone typing an order number.
     */
    public function returnedPayment(array $request): string
    {
        return '';
    }

    /** The body Venturi answers a notification with after handling it ('OK' unless the service wants another). */
    public function acknowledge(?array $result): string
    {
        return 'OK';
    }

    // ---- Optional: paying right on the order form ----------------------------------------------

    /**
     * For services whose own payment form can sit on a shop's page (card fields in the service's
     * frame). Only for packages whose venturi.json lists "on_page" in capabilities and that have a
     * form.js; the blueprint shows both. Asked whenever order forms are built. $page holds:
     *   'currency', 'country', 'locale'   the store's ('MYR', 'MY', 'ms')
     *   'name'                            the store's name
     *   'origin'                          the address the page is on ('https://shop.example.com')
     *   'font'                            ['name' => 'Archivo', 'weight' => '100 900', 'src' => 'https://...'], which the
     *                                     service's frame may load; null when the store uses the phone's own font
     *
     * Return null when buyers pay on the service's page (as they do when this isn't written), else:
     *   ['data' => [...]   what form.js needs to draw the form. Printed in the page, where everyone
     *                      can read it: public keys only, never a secret.
     *    'csp'  => ['script' => ['https://js.example.com'], 'frame' => [...], 'connect' => [...]],
     *                      the service's addresses this page may load. Nothing else gets in.
     *    'try'  => '...']  (optional) shown under the form in test mode: 'Pay with card 4242 ...'
     *
     * The service's page must keep working: buyers whose browser can't load the form go there, and so do
     * those whose payment can't start here (start() threw), upsells and unfinished orders. So start() gets
     * payments with and without 'on_page'.
     */
    public function onPage(array $page): ?array
    {
        return null;
    }

    // ---- Optional: one-click upsells ---------------------------------------------------------

    /**
     * Charge a saved payment method again without the buyer typing anything (an upsell after the
     * first payment). Only for gateways whose venturi.json lists "one_click" in capabilities.
     * $payment is like start()'s; $savedMethod is what confirm() returned as 'saved_method'.
     * Return ['status' => 'paid' | 'failed' | 'action', 'reference' => .., 'url' => (for 'action':
     * a page where the buyer must approve, e.g. 3-D Secure)].
     */
    public function chargeSaved(array $payment, string $savedMethod): array
    {
        return ['status' => 'failed', 'reference' => null];
    }

    // ---- Optional: refunds -------------------------------------------------------------------

    /**
     * Refund $amountMinor of a paid payment. Only for gateways whose venturi.json lists "refund".
     * $payment: ['payment_id', 'reference', 'amount_minor', 'currency'].
     * Return ['status' => 'refunded' | 'pending' | 'failed', 'reference' => the refund's id].
     */
    public function refund(array $payment, int $amountMinor): array
    {
        return ['status' => 'failed', 'reference' => null];
    }

    // ---- Optional: after the admin saves ------------------------------------------------------

    /**
     * Runs right after the admin saves this method's settings in Studio. For choices that live on
     * the service's side (a list of ways to pay kept in its dashboard), send them there. Return null
     * when all went well, else one or two short sentences: the admin sees them on the settings page
     * until the next save. Note an id the service gave you with $this->keep('key', 'value') and read
     * it later with $this->kept('key').
     * A method that can show its form on order forms ("on_page") gets this call again when a store's
     * address changes: see notifyUrls().
     */
    public function afterSave(): ?string
    {
        return null;
    }

    // ---- Optional: offline methods (cash on delivery, bank transfer) -------------------------

    /**
     * For methods whose venturi.json has "offline": true. Nothing is charged online: the order is
     * placed as "awaiting payment" and the admin marks it paid. Return the text shown to the buyer
     * on the thank-you page and in the order email (plain text; line breaks are kept).
     */
    public function instructions(array $order): string
    {
        return '';
    }

    // ---- Optional: a page on this site -------------------------------------------------------

    /**
     * A page Venturi shows at /_v/pay/<id>/page (GET and POST), for methods that need one on this
     * site instead of the service's (a test method's Pay / Fail page, a QR code to scan, ...).
     * $request is like confirm()'s, with kind 'page' and 'payment_id' from ?p=. Return the full
     * HTML, or null for "no such page". Scripts are not allowed on it; forms may post to it.
     */
    public function page(array $request): ?string
    {
        return null;
    }

    // ---- Optional: not offered to some buyers ------------------------------------------------

    /**
     * True when this way to pay isn't offered to this buyer ($buyer: name, email, phone). Cash on
     * delivery turns away numbers with parcels sent back before. The buyer is asked to pick another.
     */
    public function turnsAway(array $buyer): bool
    {
        return false;
    }

    // ---- Tools for a gateway -----------------------------------------------------------------

    /** A setting from fields(), as the admin saved it (or the field's default). */
    protected function setting(string $key, string $default = ''): string
    {
        if (array_key_exists($key, $this->saved)) {
            return (string) $this->saved[$key];
        }
        foreach ($this->fields() as $f) {
            if (($f['key'] ?? null) === $key && isset($f['default'])) {
                return (string) $f['default'];
            }
        }
        return $default;
    }

    /** The options of a 'switches' field that are on, in the order fields() lists them. */
    protected function switchedOn(string $key): array
    {
        return $this->switches($key, true);
    }

    /** The options of a 'switches' field the admin turned off, in the order fields() lists them. */
    protected function switchedOff(string $key): array
    {
        return $this->switches($key, false);
    }

    private function switches(string $key, bool $on): array
    {
        foreach ($this->fields() as $f) {
            if (($f['key'] ?? null) === $key && ($f['type'] ?? '') === 'switches') {
                $off = array_filter(array_map('trim', explode(',', $this->setting($key))), 'strlen');
                return array_values(array_filter(array_map('strval', array_keys((array) ($f['options'] ?? []))),
                    fn($v) => in_array($v, $off, true) !== $on));
            }
        }
        return [];
    }

    /** Whether a field is shown, by its 'when' (a field shown only for some choices). */
    private function shown(array $f): bool
    {
        if (!preg_match('/^([a-z][a-z0-9_]{0,39})(?:=([\w.-]*))?$/', (string) ($f['when'] ?? ''), $m)) {
            return true;
        }
        $v = $this->setting($m[1]);
        return isset($m[2]) ? $v === $m[2] : ($v !== '' && $v !== '0');
    }

    /** What this gateway noted for itself with keep() ('' when nothing). */
    protected function kept(string $key): string
    {
        return (string) ($this->saved['_kept'][$key] ?? '');
    }

    /** Note something for later, such as an id the service gave you. Stored with the settings, sealed. */
    protected function keep(string $key, string $value): void
    {
        $all = Packages::settings($this->id());
        $all['_kept'][$key] = $value;
        Packages::saveSettings($this->id(), $all);
        $this->saved['_kept'][$key] = $value;
    }

    /**
     * Every address this method's notifications may be sent to, one per domain this site's stores
     * use ('https://shop.example.com/_v/pay/your-id/notify'): for afterSave(), when the service has
     * to be told which addresses or domains are yours.
     */
    protected function notifyUrls(): array
    {
        return Publisher::notifyUrls($this->id());
    }

    /** Whether the admin turned on Test mode for this method. */
    protected function testMode(): bool
    {
        return ($this->saved['test_mode'] ?? '0') === '1';
    }

    /**
     * An HTTPS request with time limits (10 s to connect, 30 s in all) and certificates checked.
     * $body: an array is sent as JSON, or as a form when $headers has
     * 'Content-Type: application/x-www-form-urlencoded'; a string is sent as it is.
     * Returns ['status' => 200, 'body' => '...', 'json' => array|null, 'headers' => [lower-case name => value]].
     * Throws a RuntimeException when no answer came.
     */
    protected function http(string $method, string $url, array $headers = [], array|string|null $body = null): array
    {
        return Http::request($method, $url, $headers, $body);
    }

    /** A line in the error log: level 'info', 'warning' or 'error'. Never log keys, secrets or card details. */
    protected function log(string $message, string $level = 'warning'): void
    {
        Log::write($level, $this->name() . ': ' . $message);
    }

    /** Minor units to the major-unit text the currency uses (4990, 'USD' => '49.90'). */
    protected function major(int $minor, string $currency): string
    {
        return Money::major($minor, $currency);
    }

    /** An amount as buyers read it, in the currency's own style (4990, 'MYR' => 'RM 49.90'). */
    protected function price(int $minor, string $currency): string
    {
        return Money::format($minor, $currency);
    }

    /** Major-unit text from a service to minor units ('49.90', 'USD' => 4990). */
    protected function minor(string|int|float $major, string $currency): int
    {
        return (int) round(((float) $major) * (10 ** Money::decimals($currency)));
    }

    /** Constant-time comparison for signatures. */
    protected function same(string $a, string $b): bool
    {
        return hash_equals($a, $b);
    }

    /**
     * A signature made with this site's own secret key (64 hex characters), for links and forms
     * your page() hands out and later gets back: check it with same($this->sign($data), $theirs).
     * Not a replacement for verifying the payment service's own signatures.
     */
    protected function sign(string $data): string
    {
        return Crypto::hash($this->id() . "\0" . $data, 'gateway');
    }

    // ---- Filled in by Venturi (don't override) -----------------------------------------------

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

    final public function can(string $capability): bool
    {
        return in_array($capability, (array) ($this->manifest['capabilities'] ?? []), true);
    }

    final public function isOffline(): bool
    {
        return !empty($this->manifest['offline']);
    }

    final public function isTest(): bool
    {
        return $this->testMode();
    }

    /** @internal Venturi gives the gateway its manifest and saved settings when it loads it. */
    final public function bind(array $manifest, array $settings): static
    {
        $this->manifest = $manifest;
        $this->saved = $settings;
        return $this;
    }
}
// BLUEPRINT:END
