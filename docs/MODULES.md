# Blueprint: a module for Venturi

This guide is written so that a person or an AI can build a module for Venturi without reading
the rest of the code. Follow it top to bottom. The result is a `.zip` file that the store owner
uploads in **Studio › Modules › Upload a module**.

A module adds a feature: sending sales to an ad platform or a CRM, a new block for pages, a chat
alert for each order, a report. It joins in through **hooks** (moments Venturi announces, like "an
order was paid") and **tools** from its base class (settings, background jobs, a log, routes).
A module that is off is never loaded, so it costs nothing.

The modules that come with Venturi are complete examples: `packages/meta`, `packages/tiktok` and
`packages/google` (ad platforms), `packages/webhooks`, `packages/api`, `packages/coupons` and
`packages/whatsapp`.

---

## 1. What goes in the zip

```
sale-alerts/             ← one folder (or the files at the top of the zip)
├── venturi.json         ← what the module is (required)
├── module.php           ← the code (required)
├── icon.svg             ← a square icon, 48 × 48 (recommended)
├── README.md            ← how to set it up, for the store owner (recommended; shown in Studio)
└── migrations/          ← only if the module needs its own tables
    └── 001_tables.sql
```

Only these file types are accepted: `php json svg png webp md txt sql css js`. No links, no
hidden files, at most 300 files and 10 MB. No Composer, no `vendor/`: a module is self-contained
plain PHP 8.3.

## 2. venturi.json

```json
{
  "id": "sale-alerts",
  "type": "module",
  "name": "Sale alerts",
  "version": "1.0.0",
  "group": "Connect",
  "scope": "store",
  "description": "A message in your team chat for every sale, with the amount and the buyer's name.",
  "author": "Your name",
  "homepage": "https://example.com",
  "requires": "0.1.0"
}
```

| Key | Rules |
| --- | --- |
| `id` | 2–39 characters: lowercase letters, digits and `-`, starting with a letter. Not the id of a built-in package, and not `order`, `mail`, `publish`, `daily`, `venturi`, `core` or `studio`. |
| `type` | Always `"module"`. |
| `name` | What the owner sees in Studio, up to 60 characters. |
| `version` | Like `1.0.0`. Raise it with every change. |
| `group` | Where the card sits on the Modules page: `Ads and tracking`, `Selling`, `Connect` or `More` (the default). |
| `scope` | `"store"` when each store needs its own settings (an ad account, a chat channel). Leave it out for one set of settings for the whole install. |
| `description` | One or two sentences on the card. Say what the owner gets, not how it works. |
| `requires` | The lowest Venturi version it works with. |

The icon is a plain drawing in `currentColor` (no scripts, no brand logos):

```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><rect width="48" height="48" rx="12" fill="currentColor" opacity=".1"/><g fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 30V20a10 10 0 0 1 20 0v10l3 4H11z"/><path d="M21 38h6"/></g></svg>
```

## 3. module.php

```php
<?php
declare(strict_types=1);

namespace Pkg\SaleAlerts;            // the id in StudlyCase: "sale-alerts" => SaleAlerts

final class Module extends \Venturi\Module
{
    public function fields(): array { ... }      // the settings form (section 4)
    public function ready(): ?string { ... }     // null when set up, else what is missing
    public function boot(): void { ... }         // register hooks, jobs and routes (sections 5-7)
    public function panel(): string { ... }      // optional: HTML under the settings in Studio
    public function enabled(): void { ... }      // optional: runs once when the owner turns it on
    public function disabled(): void { ... }     // optional: runs once when the owner turns it off
}
```

`boot()` runs on every request while the module is on, and in the background worker. Only
register things there; don't query or call anything slow.

## 4. Settings

`fields()` returns the settings form. Each field:

| Key | Meaning |
| --- | --- |
| `key` | Lowercase letters, digits and `_`. Read the value with `$this->setting('key')`. |
| `label` | The field's name. |
| `type` | `text`, `secret` (hidden while typed, never shown again), `textarea`, `toggle` (`'1'` or `'0'`) or `select` (add `'options' => ['value' => 'Label']`). A select's option can be `['label' => 'Label', 'when' => 'provider=openai']`, offered only while that choice is picked. |
| `multiline` | With `secret`: a box for a value of several lines, such as a private key. It stays empty and says a value is saved; pasting replaces it. |
| `when` | Show the field only while another field has a value: `'when' => 'offsite=s3'` while the `offsite` select is on `s3`, or `'when' => 'offsite'` for any value but empty. |
| `optional` | `false`: the label doesn't say "(optional)" though the field isn't `required`. For something one choice needs. |
| `help` | Where to find the value: "Your chat app › Channel › Integrations › Incoming webhook". |
| `placeholder`, `default`, `required` | Optional. |

All settings are stored encrypted. Saving them, or turning the module on or off, publishes the
store's pages again, so code a module adds to pages is always current.

With `"scope": "store"`, each store keeps its own values, and Studio shows the form for the store
being edited. In a hook, pass the store you were given: `$this->setting('url', '', $store)`.
`$this->perStore()` says which kind the module is.

`ready()` returns `null` when the module can work, or one short sentence saying what is missing
("Add your Pixel ID."). It shows on the module's card and page.

## 5. Hooks

Register a listener in `boot()` with `$this->on('hook.name', function (...) { ... })`. An event
runs every listener; a filter passes a value through each listener, which returns it changed.
A listener that throws is logged and doesn't stop the others.

| Hook | Kind | When | Arguments |
| --- | --- | --- | --- |
| `checkout.started` | event | An order form was sent and the order created, before payment. | `$order`, `$store` |
| `order.paid` | event | Once per sale: when it is paid online, or when it is placed with cash on delivery or bank transfer. Runs in the background. When upsells follow the order form, it waits about 4 minutes, so the order includes the upsells taken. A subscription's renewal is a sale of its own and fires it too: `$order['subscription_id']` is set on renewals (null otherwise), so skip them where a renewal shouldn't count again, such as an ad conversion. | `$order`, `$store` |
| `order.upsell` | event | An upsell or downsell was added to an order, in the buyer's request. If `order.paid` hasn't run yet, the order it gets already includes this item: check your own log (section 6) so you don't count it twice. | `$order`, `$item`, `$store` |
| `order.status` | event | The order moved to another status (paid on delivery, sent, cancelled, refunded...). | `$order`, `$from`, `$to` |
| `order.refunded` | event | A refund went through. | `$order`, `$amountMinor`, `$store` |
| `order.confirmed` | event | A cash-on-delivery order was confirmed before shipping: by the buyer on their confirm page, or by the team in Studio. | `$order`, `string $by` (`buyer` or the team member's name) |
| `order.sent` | event | The order was marked sent: in Studio, by the Developer API, or by a module (the Couriers module once a parcel is booked). | `$order`, `string $tracking` (may be empty), `$store` |
| `contact.created` | event | A new contact: the first lead form or order with this email or phone. | `$contact`, `$store` |
| `subscription.started` | event | A paid order started a subscription or payment plan (one per repeating item), in the request or job that marked it paid. | `$subscription`, `$store` |
| `subscription.renewed` | event | A renewal was paid: by the saved card on the day, or by the buyer with the emailed link. `$subscription` already has its new `period_end`; `status` is `completed` when that paid off a payment plan. | `$subscription`, `$order` (the renewal), `$store` |
| `subscription.failed` | event | A renewal wasn't paid on a try: the saved card was declined, or the buyer hasn't paid the link yet. The buyer was emailed a link to pay. Runs in the hourly job, once per try (`attempts`). | `$subscription`, `string $reason`, `$store` |
| `subscription.cancelled` | event | It was cancelled: by the buyer on their page, by the team, or by a full refund. With `cancel_at` set it runs on until then; otherwise `subscription.ended` follows at once. | `$subscription`, `$store` |
| `subscription.resumed` | event | A cancel that hadn't happened yet was undone. | `$subscription`, `$store` |
| `subscription.ended` | event | It stopped: `status` `cancelled`, or `ended` (still unpaid after the grace days). Members-only pages close for the buyer. | `$subscription`, `$store` |
| `optin` | event | A lead form was sent (also for contacts already known). | `$contact`, `$step`, `$store` |
| `receipt.links` | filter | The buyer's receipt (thank-you page and receipt email); links to add under it, like the Invoices module's "Invoice". Check the order's status yourself and use the store's words (`Lang::t`). | `array $links` (each `['label' => ..., 'url' => ...]`, an absolute address), `$order`, `$store` |
| `studio.today` | filter | Studio's Today page; HTML to add under the sales chart, such as a card with this period's ad spend. Return cards like `<section class="card">...</section>`, escaped with `e()`. `$range` is the days shown: 1, 7 or 30. | `string $html`, `$store`, `int $range` |
| `studio.menu` | filter | Studio's side menu, for owners and admins; add your module's own page to it. Return the list with your item added: `[key, label, path, icon]`, such as `['ads', 'Ads', 'studio/ads', 'chart']`. The key is what your page passes as `nav` to `studio_page()`, so the item shows as the current page; the path starts with `studio/`; the icon is one of Studio's (chart, truck, store…). | `array $items` |
| `studio.order` | filter | Studio's page for one order; HTML to add in its side column, such as a card to book a courier. Return cards like `<section class="card">...</section>`, escape what you print with `e()`, and post forms to your own routes with `csrf_field()`. | `string $html`, `$order`, `$store` |
| `page.head` | filter | A page is published; HTML to add in `<head>`. | `string $html`, `$page` |
| `page.body_end` | filter | Same, before `</body>`. | `string $html`, `$page` |
| `page.csp` | filter | Same: outside addresses the page may load (section 8). | `array $csp`, `$page` |
| `daily` | event | Once a day, in the background: clear your old rows. | none |
| `backup.failed` | event | The Backups module couldn't make a backup or send its copy off-site. The owner gets an email at most once a day; use this to tell another channel. | `string $type` (`db` or `files`), `string $step`, `string $error` |
| `blocks.schema` | filter | The editor's list of blocks; add your own (section 9). | `array $schema` |
| `block.<type>` | filter | Render a block of your type. | `string $html`, `array $data`, `array $ctx` |

What the arguments hold:

- **`$order`**: the `orders` row plus `items` (rows of `order_items`: `product_id`, `kind` main/bump/upsell/downsell, `name`, `qty`, `unit_minor`, `total_minor`), `address` (array: `line1`, `line2`, `city`, `state`, `postcode`, `country`) and `attribution` (array, below). Money is in minor units (`total_minor` 8690 = 86.90). Useful columns: `id`, `number` (what the buyer sees), `status` (`pending`, `awaiting`, `paid`, `fulfilled`, `cancelled`, `refunded`, `returned`, `abandoned`, `failed`), `currency`, `subtotal_minor`, `discount_minor`, `shipping_minor`, `total_minor`, `email`, `name`, `phone`, `payment_method`, `coupon`, `customer_id`, `ip`, `user_agent`, `created_at`, `paid_at`, `confirmed_at` (UTC; a cash-on-delivery order the buyer or team confirmed) and `confirmed_by`.
- **`$order['attribution']`**: where the buyer came from (the last campaign link they clicked, else their first visit): `src`, `med`, `cmp`, `cid`, `cnt`, `trm` (utm_source, utm_medium, utm_campaign, utm_id, utm_content, utm_term), `ref` (referrer), `lp` (the page they landed on), the ad click ids `fbc` (from fbclid), `fbp`, `ttclid`, `ttp`, `gclid`, and `variant` (the split-test version that sold).
- **`$contact`**: the `customers` row: `id`, `email`, `name`, `phone`, `country`, `tags`, `first_touch` (JSON, same keys as attribution), `total_minor`, `orders_count`.
- **`$store`**: `id`, `name`, `currency`, `country`, `locale`, `settings` (array) and more.
- **`$subscription`**: the `subscriptions` row: `id`, `customer_id`, `product_id`, `order_id` (the order that started it), `name`, `qty`, `amount_minor` (each payment, before tax that's added), `currency`, `every_n` and `every_unit` (`day`, `week`, `month`, `year`), `payments_total` (0: until cancelled), `payments_made`, `status` (`trial`, `active`, `past_due`, `completed`, `cancelled`, `ended`), `started_at`, `period_end` (paid for until), `cancel_at`, `ended_at`, `attempts`, `gateway`, `token` (the buyer's page: `/_v/subscription/<token>`). Never print `saved_method`.
- **`$step`**: the page: `id`, `flow_id`, `store_id`, `name`, `slug`, `kind` (`landing`, `sales`, `optin`, `checkout`, `upsell`, `downsell`, `thankyou`, `page`).
- **`$page`**: `store`, `step`, `variant_id`, `title` (as the browser tab shows it), `preview` (true in the editor: add nothing then), and `order` (on thank-you pages only, the buyer's order).

Hooks in the buyer's request (`checkout.started`, `order.upsell`, `optin`, `contact.created`) must
be quick. Anything that calls another service goes in a background job (section 6).

## 6. Tools from the base class

| Tool | What it does |
| --- | --- |
| `$this->setting($key, $default = '', $store = null)` | A saved setting (section 4). |
| `$this->handle('send', fn(array $payload) => ...)` | In `boot()`: register a background job, named `<id>.send`. Throw inside it to try again later (1 min, 5 min, 30 min, 2 h, 6 h, then it gives up and is logged). |
| `$this->queue('send', $payload, $delaySeconds = 0, $tries = 6)` | From a hook: run that job in the background. Pass ids, not whole rows, and read fresh data in the job. |
| `$this->http($method, $url, $headers = [], $body = null)` | Call an HTTPS address. An array body is sent as JSON (or as a form with a `Content-Type: application/x-www-form-urlencoded` header). Returns `['status', 'body', 'json', 'headers']`; throws when no answer came. |
| `$this->remember($kind, $status, $detail, $ref, $storeId)` | Note what the module did, for its panel: `$status` is `ok`, `failed` or `skipped`; `$ref` is your own key, like `order:12`. Lines older than 30 days are cleared. |
| `$this->recent($limit = 20, $storeId = null)` | The latest lines `remember()` wrote, newest first. |
| `$this->get($path, $fn, $guards)`, `$this->post(...)` | Add a route, like `/studio/modules/sale-alerts/test`. Guards: `auth` (signed in to Studio; POSTs also need the form's `csrf_field()`), `role:admin`, `csrf`. Path parts in `{braces}` are passed to `$fn`. |
| `$this->mainProduct($step)` | The product a flow sells (`id`, `name`, `price_minor`), for "viewed the offer" events. |
| `$this->log($message, $level)` | A line in Venturi's error log. |
| `$this->id()`, `$this->name()`, `$this->perStore()` | About the module itself. |

Venturi's own classes are there too: `\Venturi\Db` (`one`, `all`, `value`, `insert`, `update`, `run`,
always with `?` placeholders), `\Venturi\Orders::find($id)`, `\Venturi\Orders::finishUrl($order, $store, $code)` (the buyer's link
to pay for an unfinished order, a discount code applied), `\Venturi\Orders::confirmUrl($order, $store)` (their link to confirm a
cash-on-delivery order), `\Venturi\Publisher::loadStore($id)`,
`\Venturi\Countries::intl($phone, $country)` (a phone with its country code), and the helpers
`e()` (escape HTML), `money($minor, $currency)`, `now()` (UTC), `current_store()`, `studio_url()`,
`csrf_field()`, `flash()`, `redirect()`, `icon()` and `time_ago()`.

## 7. The panel in Studio

`panel()` returns HTML shown under the settings: a status, a test button, the latest deliveries.
Escape everything you print with `e()`. Studio only runs scripts that carry this request's nonce:
write `<script nonce="' . csp_nonce() . '">`. Use Studio's classes so it looks like the rest:

```php
public function panel(): string
{
    $h = '<section class="card"><div class="card-head"><div><h2 class="h3">Sent lately</h2></div></div>';
    $rows = $this->recent(15, (int) current_store()['id']);
    if (!$rows) {
        return $h . '<div class="card-body"><p class="small muted">Nothing yet.</p></div></section>';
    }
    $h .= '<div class="rows">';
    foreach ($rows as $r) {
        $pill = $r['status'] === 'ok' ? '<span class="pill ok">Sent</span>' : '<span class="pill bad">Failed</span>';
        $h .= '<div class="r"><span class="grow small">' . e($r['detail']) . '</span>' . $pill
            . '<span class="small muted nowrap">' . time_ago($r['created_at']) . '</span></div>';
    }
    return $h . '</div></section>';
}
```

## 8. Adding code to pages

Pages are published as files, so `page.head` and `page.body_end` run when a page is published,
not on every visit. Thank-you pages are the exception: they are made for each visit and get
`$page['order']`.

The page's own script tells tracking code what happens in the browser with a `vt:track` event
on `document`. Its `detail` holds `name` (`ChatStart`, `ChatAnswer` or `Contact`, from the Chat
block), `data` (never what the buyer typed) and `id`, the same for every tag, so platforms can
remove doubles:

```js
document.addEventListener('vt:track', e => { const d = e.detail || {}; /* send d.name, d.data, d.id */ });
```

Every published page has a strict security policy. Inline `<script>` blocks you return are
allowed automatically. Outside addresses must be listed through `page.csp`:

```php
$this->on('page.csp', function (array $csp, array $page) {
    $csp['script'][] = 'https://cdn.example.com';
    $csp['connect'][] = 'https://api.example.com';
    return $csp;
});
```

The keys are `script`, `style`, `font`, `img`, `connect`, `frame` and `media`. Each value is
`https://host` (a `*.` at the start of the host is allowed). Images from any https address already
load.

For ad platforms, use the same event ids as the browser so each event counts once:

- A sale: `vt-order-<order id>`. An upsell sent on its own: `vt-up-<order id>-<number of items>`.
- A lead: on published pages, Venturi adds a hidden `vt_eid` field to its own forms (lead, order
  and offer forms). Read `$_POST['vt_eid']` in the `optin` hook, and send the same value from the
  browser in a `submit` listener.

## 9. A block for the editor

Add a block type to the editor through `blocks.schema`, then render it with `block.<type>`:

```php
$this->on('blocks.schema', function (array $schema) {
    $schema['notice-bar'] = ['label' => 'Notice bar', 'icon' => 'megaphone', 'group' => 'Content',
        'fields' => [['k' => 'text', 't' => 'text', 'l' => 'Text', 'p' => 'Free delivery this week']],
        'only' => null, 'hint' => null, 'admin' => false];
    return $schema;
});
$this->on('block.notice-bar', fn(string $html, array $d) => '<p class="notice-bar">' . e((string) ($d['text'] ?? '')) . '</p>');
```

Groups in the editor: `Content`, `Selling`, `Trust`, `Forms`, `Layout`. Field types: `text`,
`textarea`, `rich`, `image`, `link`, `number`, `toggle`, `seg`, `list`, `product`, `datetime`,
`code`. `only` limits the block to page kinds (`['checkout']`). Return `''` to show nothing.

## 10. Your own tables

Put `.sql` files in `migrations/`. They run once, in name order, when the module is uploaded or
Venturi is updated. Name your tables after the module (`sale_alerts_sent`), use
`ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`, and never change Venturi's own tables. For a simple log,
`remember()` needs no table at all.

## 11. Rules

- Hooks in the buyer's request stay quick: queue anything that talks to another service.
- Read secrets with `setting()` only; never log them or print them in the panel.
- Escape every value you print with `e()`; in inline scripts, write values with `json_encode()`
  and the `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` flags.
- Studio routes use the `auth` guard (it checks the form's `csrf_field()` on POST) and
  `role:admin` when they change something. Public routes check their own input.
- Call outside services with `$this->http()` (HTTPS only).
- No `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen` or `eval`: the upload warns
  the owner about them.
- Money stays in minor units until you show it; use `money()` to show it.

## 12. A complete example

A chat message for every sale (Slack, Google Chat, Mattermost and others take `{"text": ...}`):

```php
<?php
// Sale alerts: a message in your team chat for every sale.

declare(strict_types=1);

namespace Pkg\SaleAlerts;

use Venturi\Orders;

final class Module extends \Venturi\Module
{
    public function fields(): array
    {
        return [
            ['key' => 'url', 'label' => 'Incoming webhook address', 'type' => 'secret', 'required' => true,
                'help' => 'In your chat app: add an incoming webhook to a channel and paste its address.'],
            ['key' => 'min', 'label' => 'Only sales from', 'type' => 'text', 'placeholder' => '0',
                'help' => 'Skip small sales: an amount in the store\'s currency, like 100.'],
        ];
    }

    public function ready(): ?string
    {
        return str_starts_with($this->setting('url'), 'https://') ? null : 'Paste the webhook address (it starts with https://).';
    }

    public function boot(): void
    {
        $this->handle('send', fn(array $p) => $this->send($p));
        $this->on('order.paid', function (array $order, array $store) {
            if (str_starts_with($this->setting('url', '', $store), 'https://')) {
                $this->queue('send', ['order' => (int) $order['id'], 'store' => (int) $store['id']]);
            }
        });
    }

    private function send(array $p): void
    {
        $o = Orders::find((int) $p['order']);
        if (!$o) {
            return;
        }
        $store = (int) $p['store'];
        $total = (int) $o['total_minor'];
        if ((float) \Venturi\Money::major($total, $o['currency']) < (float) $this->setting('min', '0', $store)) {
            $this->remember('Sale', 'skipped', 'Order #' . $o['number'] . ' is under the minimum', 'order:' . $o['id'], $store);
            return;
        }
        $text = 'New sale #' . $o['number'] . ': ' . money($total, $o['currency']) . ' from ' . $o['name'];
        $r = $this->http('POST', $this->setting('url', '', $store), [], ['text' => $text]);
        if ($r['status'] >= 500 || $r['status'] === 429) {
            throw new \RuntimeException('The chat answered ' . $r['status'] . '; trying again later.');
        }
        $this->remember('Sale', $r['status'] < 300 ? 'ok' : 'failed', $text, 'order:' . $o['id'], $store);
    }
}
```

With `"scope": "store"` in its venturi.json, each store sends to its own channel.

## 13. Checklist before you zip

- [ ] `venturi.json` is valid JSON; `id` matches the folder name; `type` is `"module"`.
- [ ] `module.php` starts with `namespace Pkg\<StudlyId>;` and defines `final class Module extends \Venturi\Module`.
- [ ] `fields()` has `help` on every field saying where to find the value; `ready()` says what is missing.
- [ ] Hooks in the buyer's request only queue work; jobs throw to retry on 5xx and 429 answers.
- [ ] Outside addresses for pages are added through `page.csp`.
- [ ] Every printed value goes through `e()`; Studio routes have `auth` (and `role:admin` when they change things).
- [ ] No secrets in the code, the log or the panel.
- [ ] `php -l module.php` reports no syntax errors.
- [ ] If you can run commands on the server, `php venturi check sale-alerts.zip` runs the same
      checks as the upload and prints what to fix.

Zip the folder, upload it in **Studio › Modules**, turn it on, fill in the settings, and try it
with a test order (the **Test payments** method, or cash on delivery) before real buyers arrive.
