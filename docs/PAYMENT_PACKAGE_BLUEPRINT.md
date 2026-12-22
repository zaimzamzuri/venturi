# Blueprint: a payment method for Venturi

This guide is written so that a person or an AI can build a payment method for Venturi without
reading the rest of the code. Follow it top to bottom. The result is a `.zip` file that the store
owner uploads in **Studio › Payments › Upload a payment method**.

A payment method only talks to its payment service. Venturi does everything else, the same way for
every method: it creates the order, checks that what the service confirms is exactly the amount and
currency of that payment, marks it paid once, runs one-click upsells, sends the emails, webhooks
and ad events.

---

## 1. What goes in the zip

```
my-pay/                  ← one folder (or the files at the top of the zip)
├── venturi.json         ← what the package is (required)
├── gateway.php          ← the code (required)
├── form.js              ← only to show the service's card form on the order form (section 7)
├── icon.svg             ← a square icon, 48 × 48 (recommended)
└── README.md            ← how to get the keys, for the store owner (recommended)
```

Only these file types are accepted: `php json svg png webp md txt sql css js`. No links, no
hidden files, at most 300 files and 10 MB. No Composer, no `vendor/`: a package is self-contained
plain PHP 8.3.

## 2. venturi.json

```json
{
  "id": "my-pay",
  "type": "payment",
  "name": "MyPay",
  "version": "1.0.0",
  "description": "Cards and online banking through MyPay. One sentence the owner reads on the card.",
  "author": "Your name",
  "homepage": "https://example.com",
  "currencies": ["MYR", "SGD"],
  "countries": ["MY", "SG"],
  "capabilities": ["redirect", "webhook", "refund"],
  "requires": "0.1.0",
  "checkout": {
    "label": "Card or online banking",
    "labels": { "ms": "Kad atau perbankan dalam talian" },
    "hint": "Visa, Mastercard, FPX",
    "hints": { "ms": "Visa, Mastercard, FPX" }
  }
}
```

| Key | Rules |
| --- | --- |
| `id` | 2–39 characters: lowercase letters, digits and `-`, starting with a letter. The folder is named after it. It cannot be the id of a built-in method (`stripe`, `paypal`, `chip`, `bayarcash`, `billplz`, `toyyibpay`, `senangpay`, `mollie`, `razorpay`, `xendit`, `paystack`, `mercado-pago`, `square`, `flutterwave`, `cod`, `bank-transfer`, `test-pay`). |
| `type` | Always `"payment"` for a payment method. |
| `name` | What the owner sees in Studio, up to 60 characters. |
| `version` | Like `1.0.0`. Raise it with every change so updates are clear. |
| `currencies` | ISO 4217 codes the service accepts. Leave it out (or `[]`) for "any currency". Checkout only offers the method when the store's currency is in the list. |
| `capabilities` | Any of `redirect` (the buyer pays on the service's page), `webhook` (the service sends server-to-server notifications), `one_click` (a saved card can be charged again: one-click upsells), `refund` (Venturi can refund through the API), `fixed_return` (the service sends every buyer back to one return address set in its dashboard, not one per payment: write `returnedPayment()`, and Studio shows the address to paste), `on_page` (the buyer can pay in the service's own form right on the order form: section 7). |
| `offline` | `true` for methods with no online payment (cash on delivery, bank transfer). Then only `instructions()` matters. |
| `checkout` | The name and the small line under it that buyers see on the order form, with translations by language code. The owner can still change both in Studio. |

## 3. gateway.php

```php
<?php
declare(strict_types=1);

namespace Pkg\MyPay;              // "Pkg\" + the id in StudlyCase: "my-pay" => MyPay, "mercado-pago" => MercadoPago

final class Gateway extends \Venturi\PaymentGateway
{
    // fields(), start(), confirm() and, if listed in capabilities, chargeSaved() and refund()
}
```

The file must start with exactly that namespace. The class must be called `Gateway` and extend
`\Venturi\PaymentGateway`. This is the whole contract, with the tools you can use:

<!-- BASE_CLASS -->
```php
(Studio › Payments › Make one with AI shows the current base class here.)
```
<!-- /BASE_CLASS -->

## 4. How a payment runs

```
Buyer presses "Complete my order"
  └─ Venturi creates the order and a payment: payment_id "VT-1042-7", amount, currency
     └─ start($payment)            → you create the payment at the service, return its page URL
        └─ buyer pays on the service's page
           ├─ service → notify_url  → confirm(kind 'notify')   ┐  either one, or both, in any
           └─ buyer  → return_url   → confirm(kind 'return')   ┘  order: Venturi counts it once
              └─ Venturi checks amount + currency, marks it paid, shows the next step
                 └─ upsell "Yes" → chargeSaved($payment, $savedMethod) when you can (one_click)
                                    otherwise start() again for the upsell amount alone
```

* `return_url` already names the payment (`…/_v/pay/<id>/return/<payment_id>.<key>?p=<payment_id>`).
  The key is this buyer's alone: without it, or the device the order was placed on, the order doesn't
  open. Pass the address to the service exactly as given. If you add fields of your own, add them with `&`.
* `notify_url` is the same for every payment: identify the payment from what the service sends
  (your `payment_id` echoed back, or the service's own id that you returned as `reference`).
* When the buyer comes back before the service has confirmed, return `status => 'pending'`:
  Venturi shows "Confirming your payment" and waits for the notification.
* With `on_page`, the buyer can also pay without leaving the order form. Everything after that is the
  same: the buyer goes to `return_url`, `confirm()` asks the service, Venturi marks it paid once.

## 5. Rules that keep money safe

1. **Never say `paid` on the word of the browser.** A return URL can be typed by anyone. Say
   `paid` only after you checked with the service: a signature made with a secret only the
   service and this site know (compare with `$this->same()`), or by asking the service's API with
   your secret key.
2. **Return the amount and currency the service confirmed**, not the ones you sent. Venturi
   compares them with the payment and refuses a mismatch.
3. **Amounts**: Venturi gives you both `amount` (major units as text, `"49.90"`) and `amount_minor`
   (integer, `4990`). Use whichever the service wants. Convert back with `$this->minor()`. Mind
   zero-decimal currencies (JPY, KRW, IDR at some services) and three-decimal ones (KWD, BHD).
4. **Use `$this->http()`** for every call to the service: HTTPS with certificates checked and time
   limits. Throw an exception when the service answers with an error: the buyer sees a friendly
   message and your exception text goes to the log.
5. **Never log** keys, secrets, card numbers or full webhook bodies.
6. **Fields of type `secret`** are stored encrypted. Read them with `$this->setting('key')`.
7. **Test mode**: every online method gets a Test mode switch in Studio. When `$this->testMode()`
   is true (also `$payment['test']`), use the service's sandbox URLs and test keys.
8. `confirm()` must be safe to call many times with the same data: Venturi marks a payment paid
   only once.
9. No `exec`, `eval`, `shell_exec` and the like. Uploads that use them are flagged.
10. **Ways to pay the owner can turn off** (card, online banking, e-wallets…), when the service
    lets each payment say which to show. Add a field of type `switches` with the key `ways`:
    `'options' => ['card' => ['label' => 'Card', 'help' => 'Visa and Mastercard', 'buyer' => 'Card'], ...]`.
    `'more' => true` on an option folds it under "More ways". Every option starts on; Venturi saves
    the ones turned off. Read them with `$this->switchedOn('ways')` / `$this->switchedOff('ways')`
    in `start()` and send only what the service's API documents. The `buyer` names make the
    order form's default name ("Card or FPX", in the store's language for Card, Online banking,
    E-wallet, Bank transfer, Pay later, QR code, Mobile money and Bank account) while four or
    fewer are on.
11. **Settings that live at the service** (a configuration to create once, not per payment):
    override `afterSave()`. It runs after the owner saves a ready method; return a message for
    the owner when something didn't work (it stays on the settings page until the next save), or
    `null`. Note an id you got back with `$this->keep('name', $value)` and read it later with
    `$this->kept('name')`.

## 6. A complete example

A redirect method for a fictional service, "ExamplePay", whose API creates a checkout session and
signs its webhooks with HMAC-SHA256. Replace the URLs, field names and signature scheme with the
real service's, from its documentation.

**venturi.json**

```json
{
  "id": "examplepay",
  "type": "payment",
  "name": "ExamplePay",
  "version": "1.0.0",
  "description": "Cards and wallets through ExamplePay.",
  "currencies": ["USD", "EUR"],
  "capabilities": ["redirect", "webhook", "refund"],
  "checkout": { "label": "Card", "hint": "Visa, Mastercard, Apple Pay" }
}
```

**gateway.php**

```php
<?php
declare(strict_types=1);

namespace Pkg\Examplepay;

final class Gateway extends \Venturi\PaymentGateway
{
    public function fields(): array
    {
        return [
            ['key' => 'api_key', 'label' => 'API key', 'type' => 'secret', 'required' => true,
                'help' => 'Dashboard › Developers › API keys'],
            ['key' => 'webhook_secret', 'label' => 'Webhook signing secret', 'type' => 'secret', 'required' => true,
                'help' => 'Dashboard › Developers › Webhooks: add the address shown below, then copy its secret'],
        ];
    }

    private function api(): string
    {
        return $this->testMode() ? 'https://sandbox.examplepay.test/v1' : 'https://api.examplepay.test/v1';
    }

    public function start(array $payment): array
    {
        $r = $this->http('POST', $this->api() . '/checkouts', ['Authorization: Bearer ' . $this->setting('api_key')], [
            'amount' => $payment['amount_minor'],
            'currency' => $payment['currency'],
            'reference' => $payment['payment_id'],
            'description' => $payment['description'],
            'customer_email' => $payment['customer']['email'],
            'success_url' => $payment['return_url'],
            'cancel_url' => $payment['cancel_url'],
            'webhook_url' => $payment['notify_url'],
        ]);
        if ($r['status'] !== 201 || empty($r['json']['url'])) {
            throw new \RuntimeException('ExamplePay said ' . $r['status'] . ': ' . ($r['json']['error']['message'] ?? 'no checkout'));
        }
        return ['url' => $r['json']['url'], 'reference' => $r['json']['id']];
    }

    public function confirm(array $request): ?array
    {
        if ($request['kind'] === 'notify') {
            // Webhook: trust it only with a valid signature over the raw body.
            $expected = hash_hmac('sha256', $request['body'], $this->setting('webhook_secret'));
            if (!$this->same($expected, (string) ($request['headers']['x-examplepay-signature'] ?? ''))) {
                return null;
            }
            $checkout = $request['post']['data'] ?? null;
        } else {
            // The buyer came back: ask the API about the checkout we created.
            if (!$request['reference']) {
                return null;
            }
            $r = $this->http('GET', $this->api() . '/checkouts/' . rawurlencode($request['reference']),
                ['Authorization: Bearer ' . $this->setting('api_key')]);
            $checkout = $r['status'] === 200 ? $r['json'] : null;
        }
        if (!is_array($checkout) || empty($checkout['reference'])) {
            return null;
        }
        return [
            'payment_id' => (string) $checkout['reference'],
            'status' => match ($checkout['status'] ?? '') {
                'succeeded' => 'paid',
                'failed' => 'failed',
                'expired', 'canceled' => 'cancelled',
                default => 'pending',
            },
            'amount_minor' => (int) $checkout['amount'],
            'currency' => strtoupper((string) $checkout['currency']),
            'reference' => (string) $checkout['id'],
        ];
    }

    public function refund(array $payment, int $amountMinor): array
    {
        $r = $this->http('POST', $this->api() . '/refunds', ['Authorization: Bearer ' . $this->setting('api_key')],
            ['checkout' => $payment['reference'], 'amount' => $amountMinor]);
        return ['status' => in_array($r['status'], [200, 201], true) ? 'refunded' : 'failed', 'reference' => $r['json']['id'] ?? null];
    }
}
```

**icon.svg**: a 48 × 48 drawing. Keep it simple: `currentColor` lines on a soft rounded square
work in light and dark themes.

```svg
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><rect width="48" height="48" rx="12" fill="currentColor" opacity=".1"/><rect x="11" y="15" width="26" height="18" rx="3" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M11 21h26" stroke="currentColor" stroke-width="2.2"/></svg>
```

## 7. Paying right on the order form (optional)

Some services have their own payment form for shops' pages: card fields in a frame of theirs, drawn
by a script of theirs. With `"on_page"` in `capabilities`, that form can sit under the method's name on
the order form, and the buyer never leaves the page. Skip this section when the service only has
its own page.

Three rules come first:

* **Only the service's own fields, in the service's own frame.** Never make inputs for card numbers
  yourself, and never let a card number reach the page's scripts or the shop's server.
* **The service's page keeps working.** Buyers whose browser can't load the form go there, and so do
  upsells and unfinished orders. `start()` gets payments with and without `on_page`.
* **Let the owner choose**, with a field like `where` below. The service's page is the default: it
  adds nothing to the page's weight.

**In venturi.json**: `"capabilities": ["redirect", "on_page", "webhook", "refund"]` and
`"requires": "0.12.0"`.

**In gateway.php**: say what the form needs, and start a payment for it.

```php
    // in fields()
    ['key' => 'where', 'label' => 'Where buyers pay', 'type' => 'select', 'default' => 'page',
        'options' => ['page' => 'On ExamplePay\'s page', 'form' => 'Right on your order form']],
    ['key' => 'public_key', 'label' => 'Public key', 'type' => 'text', 'when' => 'where=form', 'optional' => false,
        'help' => 'Dashboard › Developers › API keys. This one is public: your order forms carry it.'],

    /** What an order form needs to show ExamplePay's fields, or null when buyers pay on its page. */
    public function onPage(array $page): ?array
    {
        if ($this->setting('where') !== 'form' || $this->setting('public_key') === '') {
            return null;
        }
        return [
            // Printed in the page, where everyone can read it: public things only.
            'data' => ['key' => $this->setting('public_key'), 'currency' => $page['currency'], 'locale' => $page['locale']],
            // The service's addresses this page may load. Nothing else gets in.
            'csp' => ['script' => ['https://js.examplepay.test'], 'frame' => ['https://js.examplepay.test'], 'connect' => ['https://api.examplepay.test']],
            'try' => 'Pay with card 4242 4242 4242 4242, any future date and any CVC.', // shown in test mode
        ];
    }

    // at the top of start()
    if (!empty($payment['on_page'])) {
        $r = $this->http('POST', $this->api() . '/payments', ['Authorization: Bearer ' . $this->setting('api_key')],
            ['amount' => $payment['amount_minor'], 'currency' => $payment['currency'], 'reference' => $payment['payment_id']]);
        if ($r['status'] !== 201 || empty($r['json']['browser_token'])) {
            throw new \RuntimeException('ExamplePay said ' . $r['status']); // the buyer goes to its page instead
        }
        // 'browser' goes to this buyer's browser only: what form.js needs to finish this one payment.
        return ['browser' => ['token' => $r['json']['browser_token'], 'return_url' => $payment['return_url']], 'reference' => $r['json']['id']];
    }
```

`confirm()` must then also know the references that `start()` gave for these payments. With kind
`'return'` it's asked when the buyer comes back, and again when they press the order button a second
time, in case the first payment went through without the page hearing of it. So find the payment by its
reference, not by fields in the address.

**form.js**: draws the form and finishes the payment. Plain JavaScript, no libraries. Venturi loads
it when the buyer gets near the payment part, and only on order forms that show the form.

```js
Venturi.payForm('examplepay', async (box, data, order) => {
  // The service's script, always from the service's own address.
  await new Promise((ok, no) => {
    const s = document.createElement('script');
    s.src = 'https://js.examplepay.test/v1.js';
    s.onload = ok; s.onerror = () => no(new Error('ExamplePay could not load'));
    document.head.append(s);
  });
  const pay = ExamplePay(data.key), place = document.createElement('div');
  const fields = pay.fields({ amount: order.total, currency: data.currency, locale: data.locale });
  box.append(place);
  await fields.mount(place);       // resolves when the buyer can type
  box.querySelector('.ph').remove(); // the grey boxes that held its place
  box.classList.add('on');

  return {
    // Something on the order form changed: the total, or what the buyer typed.
    change() { fields.update({ amount: order.total }); },
    // The order button was pressed. null: all filled in. '': the fields show what's wrong. Or a message.
    async check() { return (await fields.validate()) ? null : ''; },
    // The order is made; `browser` is what start() returned. true: the buyer is on the way to
    // return_url. A message: refused (declined), another card can pay the same order.
    async pay(browser) {
      const r = await pay.confirm({ fields, token: browser.token, name: order.buyer.name });
      if (r.error) return r.error.message;
      location.assign(browser.return_url);
      return true;
    },
  };
});
```

| In form.js | What it is |
| --- | --- |
| `box` | The place under the method's name. It holds grey boxes (`.ph`) until your form is ready. |
| `data` | What `onPage()` returned as `data`. |
| `order.total` | What is owed now, in the currency's smallest unit (`4990`). |
| `order.keep` | `true` when the card is to be kept for one-click offers or renewals (only with `one_click`). `start()` gets the same as `$payment['save_method']`. |
| `order.buyer` | `name`, `email`, `phone` and `address` (`line1`, `line2`, `city`, `state`, `postcode`, `country`, or `null`), as typed so far. |
| `order.form` | The order form itself, to read its colours and sizes so your form looks the same. |

* If the function throws, or takes over 20 seconds, the order button sends the buyer to the service's
  page. If `pay()` throws, the buyer goes there too, with the order already made. Throw only when the
  payment can't work here at all; for a refused card, return the message.
* `check()` runs inside the buyer's tap, before anything is sent: phone wallets only open then.
* What a payment needs in the browser stays valid for that one payment. Pressed again after a refused
  card, the same order and payment are used, and `pay()` gets the same `browser` again.
* `afterSave()` is the place to tell the service the shop's addresses, when it wants to know them:
  `$this->notifyUrls()` lists them. Venturi calls it again when a store's address changes.

## 8. Checklist before you zip

- [ ] `venturi.json` is valid JSON; `id` matches the folder name; `type` is `"payment"`.
- [ ] `gateway.php` starts with `namespace Pkg\<StudlyId>;` and defines `final class Gateway extends \Venturi\PaymentGateway`.
- [ ] `fields()` lists every key the owner must paste, with `help` saying where to find it.
- [ ] `start()` passes `payment_id`, `return_url`, `cancel_url` and `notify_url` to the service.
- [ ] `confirm()` returns `paid` only after a verified signature or an API check, with the service's amount and currency.
- [ ] Sandbox URLs are used when `$this->testMode()` is true.
- [ ] No keys or secrets in the code or in logs.
- [ ] `capabilities` lists `one_click` only if `chargeSaved()` works, `refund` only if `refund()` works,
      `on_page` only with `onPage()` and `form.js`.
- [ ] With `on_page`: no secret in what `onPage()` returns, no card inputs of your own, and `start()` still
      gives the service's page when `on_page` isn't set.
- [ ] `php -l gateway.php` reports no syntax errors.
- [ ] If you can run commands on the server, `php venturi check my-pay.zip` runs the same checks as the
      upload and prints what to fix.

Zip the folder, upload it in **Studio › Payments**, fill in the keys, turn on **Test mode**, and
place a test order from the flow's checkout page before taking real orders.
