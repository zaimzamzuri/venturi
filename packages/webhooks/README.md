# Webhooks

A webhook tells another app the moment something happens in your store: a new order, a sale, a
refund, a new lead. Venturi sends a short message (JSON) to an address you choose, and the app
there does the rest.

## What you can do with it

- **Zapier, Make or n8n**: start an automation on every sale. Add a row to Google Sheets, post in
  Slack or a team chat, add the buyer to your email list or CRM, tell your courier.
- **Google Sheets**: through Zapier, Make or n8n (a sheet can't take webhooks on its own).
- **Your own app**: an order system, a warehouse, a course platform.

## Add one

1. In your app, make a webhook trigger and copy its address.
   - Zapier: **Webhooks by Zapier** › **Catch Hook**.
   - Make: **Webhooks** › **Custom webhook**.
   - n8n: a **Webhook** node, set to POST (use its production address).
2. Paste the address under **Add a webhook**, tick the events you want, and press **Add webhook**.
3. Press **Send a test**. Your app should show a `ping` message.
4. To see a real one, place an order with **Test payments** on.

A webhook gets events from one store or from every store. Pause it with its switch, or delete it.
Sending runs in the background: keep the cron line from Settings › System in place.

## Events

| Event | When |
|---|---|
| `order.created` | An order is placed, before it's paid |
| `order.paid` | A sale. Cash on delivery and bank transfer orders count when they're placed |
| `order.upsell` | The buyer takes an upsell after the sale |
| `order.status` | An order's status changes: paid, sent, cancelled, refunded... |
| `order.refunded` | An order is refunded |
| `contact.created` | A new contact: a buyer or lead seen for the first time |
| `lead.created` | Someone sends a lead form |
| `ping` | You pressed **Send a test** |

## What's sent

A POST with this JSON (shortened):

```json
{
  "id": "msg_2f6c0e8b1d5a4c3e9f7a6b21",
  "type": "order.paid",
  "created_at": "2026-12-04T11:38:32Z",
  "store": { "id": 1, "name": "Glow Lab" },
  "data": {
    "id": 87, "number": 1042, "status": "paid", "currency": "MYR",
    "subtotal": 4990, "discount": 0, "shipping": 800, "total": 5790, "paid": 5790,
    "total_text": "RM 57.90",
    "customer": { "id": 5, "name": "Siti Aminah", "email": "siti@example.com", "phone": "+60123456789" },
    "address": { "line1": "1 Jalan Bunga", "city": "Kuala Lumpur", "postcode": "50000", "country": "MY" },
    "items": [ { "product_id": 1, "kind": "main", "name": "Glow Serum 30 ml", "qty": 1, "unit": 4990, "total": 4990 } ],
    "payment_method": "stripe", "coupon": null, "fulfillment": "unfulfilled", "tracking": null,
    "source": { "utm_source": "facebook", "utm_campaign": "launch" },
    "created_at": "2026-12-04T11:37:02Z", "paid_at": "2026-12-04T11:38:31Z", "updated_at": "2026-12-04T11:38:31Z"
  }
}
```

- Amounts are whole numbers in the currency's smallest unit: `5790` is 57.90. `total_text` is
  ready to show. Times are UTC.
- Order events send the order. `contact.created` and `lead.created` send the contact: id, name,
  email, phone, country, tags, orders, spent, source, created_at.
- Some events add a field: `order.status` adds `status_from` and `status_to`, `order.upsell` adds
  `item`, `order.refunded` adds `refund_amount`, and `lead.created` adds `form` (the page the form
  is on).
- A message sent again keeps its `id`: use it to skip repeats.

## Check that it came from Venturi

Zapier, Make and n8n don't need this. Your own app should check every message.

Each webhook has its own signing secret (`whsec_...`, under **Signing secret**). Messages are
signed the Standard Webhooks way (standardwebhooks.com), so its ready-made libraries work too.
Three headers come with each message:

- `webhook-id`: the message id
- `webhook-timestamp`: when this try was sent, in Unix seconds
- `webhook-signature`: `v1,` then the base64 HMAC-SHA256 of `id.timestamp.body`. The key is the
  secret after `whsec_`, base64-decoded.

Use the body exactly as it arrived (don't decode and re-encode it), and refuse messages more than
5 minutes old.

PHP:

```php
$secret = 'whsec_...';
$body = file_get_contents('php://input');
$id = $_SERVER['HTTP_WEBHOOK_ID'] ?? '';
$ts = $_SERVER['HTTP_WEBHOOK_TIMESTAMP'] ?? '';
$key = base64_decode(substr($secret, 6));
$expected = 'v1,' . base64_encode(hash_hmac('sha256', "$id.$ts.$body", $key, true));
$ok = false;
foreach (explode(' ', $_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? '') as $sig) {
    $ok = $ok || hash_equals($expected, $sig);
}
if (!$ok || abs(time() - (int) $ts) > 300) {
    http_response_code(401);
    exit;
}
$event = json_decode($body, true);
```

Node (Express):

```js
const crypto = require('crypto');
app.post('/venturi', express.raw({ type: 'application/json' }), (req, res) => {
  const secret = 'whsec_...';
  const id = req.get('webhook-id'), ts = req.get('webhook-timestamp');
  const key = Buffer.from(secret.slice(6), 'base64');
  const expected = 'v1,' + crypto.createHmac('sha256', key).update(`${id}.${ts}.${req.body}`).digest('base64');
  const ok = (req.get('webhook-signature') || '').split(' ').some(s =>
    s.length === expected.length && crypto.timingSafeEqual(Buffer.from(s), Buffer.from(expected)));
  if (!ok || Math.abs(Date.now() / 1000 - Number(ts)) > 300) return res.sendStatus(401);
  const event = JSON.parse(req.body);
  res.sendStatus(200);
});
```

## Answering, and what happens when it fails

- Answer with any 2xx status within 10 seconds. Do slow work after you answer.
- Anything else counts as failed: an error, a redirect, or no answer. Venturi tries again after
  1 minute, 5 minutes, 30 minutes, 2 hours and 6 hours (six tries in all), then marks it failed.
  Each try has a new timestamp and signature, but the same id.
- Answer `410 Gone` to say the address is gone for good: Venturi pauses that webhook.
- **Recent deliveries** shows the last 25. **Send again** sends one now, with the same id.
- Messages can arrive out of order. Go by `status` and `updated_at`, not by arrival order.
- Webhooks only go to `https://` addresses on the internet. Addresses inside a private network
  (like `localhost` or `192.168...`) are refused.
