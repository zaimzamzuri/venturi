# Developer API

The API lets an app read your orders, contacts and products, and mark orders as sent. It answers
in JSON. Every request needs a key that you make here.

## Quick start

1. Under **Make a key**, give it a name (the app that will use it) and pick the store it sees.
   Turn on **Allow changes** only if the app must mark orders as sent.
2. Copy the key that appears. It's shown only once: Venturi keeps only a fingerprint of it.
3. Call the API with the key. The address is under **Endpoints**.

```sh
curl "https://your-site.com/api/v1/orders?limit=5" \
  -H "Authorization: Bearer vtk_..."
```

Mark an order sent, with a tracking number:

```sh
curl -X POST "https://your-site.com/api/v1/orders/87/fulfill" \
  -H "Authorization: Bearer vtk_..." \
  -H "Content-Type: application/json" \
  -d '{"tracking": "JNT0012345"}'
```

Keep keys secret, like passwords: use them from a server, never inside a web page. **Revoke**
locks a key out at once. Want to hear about new orders as they happen instead of asking? Turn on
**Webhooks**.

## Endpoints

| Method | Address | Gives |
|---|---|---|
| GET | `/api/v1/stores` | The stores the key sees |
| GET | `/api/v1/orders` | Orders, newest first |
| GET | `/api/v1/orders/{id}` | One order |
| POST | `/api/v1/orders/{id}/fulfill` | Marks an order sent (key with **Allow changes**) |
| GET | `/api/v1/contacts` | Contacts, newest first |
| GET | `/api/v1/contacts/{id}` | One contact |
| GET | `/api/v1/products` | Products, newest first |

Filters go in the address, like `?status=paid&limit=20`:

- Every list: `store` (a store id), `limit` (1 to 100, 50 if you leave it out) and `after` (see
  Pages below).
- `/orders`: `status` (pending, awaiting, paid, fulfilled, cancelled, refunded, abandoned or
  failed; several with commas, like `status=paid,fulfilled`), `since` (placed on or after:
  `2026-12-01` or `2026-12-01T09:30:00Z`) and `number` (the order number buyers see, like 1042).
- `/contacts`: `since` (added on or after) and `q` (part of a name, email or phone).

`/orders/{id}` takes the order's `id`, which is not its number. To find an order by its number,
use `/orders?number=1042`.

**fulfill** does what **Mark sent** does in Studio. Send `tracking` (optional, up to 120
characters) as JSON or as a form field; without it, the saved tracking number stays. It works for
paid orders (they become Sent) and for cash on delivery orders not paid yet. Calling it again only
changes the tracking number. It answers with the order.

A key made for one store only sees that store: other stores' orders, contacts and products answer
"not found".

## Pages

Lists come newest first, in pages:

```json
{ "data": [ ... ], "has_more": true, "next_after": 1031 }
```

When `has_more` is `true`, ask again with `after=1031` (the `next_after` value) and the same
filters. The last page has `"has_more": false`.

## What you get back

Amounts are whole numbers in the currency's smallest unit: `4990` is 49.90. Times are UTC, like
`2026-12-04T11:38:32Z`. An answer about one thing comes as `{ "data": { ... } }`.

- **Order**: `id`, `number`, `store_id`, `flow_id`, `status`, `currency`, `subtotal`, `discount`,
  `shipping`, `total`, `paid`, `total_text` (ready to show, like "RM 57.90"), `customer` (`id`,
  `name`, `email`, `phone`), `address`, `items` (each with `product_id`, `kind` (main, bump,
  upsell or downsell), `name`, `qty`, `unit`, `total`), `payment_method`, `coupon`, `fulfillment`
  (unfulfilled or fulfilled), `tracking`, `source` (utm_source, utm_campaign... and the landing
  page), `created_at`, `paid_at`, `updated_at`.
- **Contact**: `id`, `store_id`, `name`, `email`, `phone`, `country`, `tags`, `orders` (how many),
  `spent`, `source`, `created_at`, `last_order_at`.
- **Product**: `id`, `store_id`, `name`, `kind` (physical, digital or service), `price`, `compare_at`,
  `currency`, `price_text`, `sku`, `stock` (`null` means no limit), `active`, `image`,
  `description`, `weight_grams`, `created_at`, `updated_at`.
- **Store**: `id`, `name`, `slug`, `currency`, `locale`, `country`, `timezone`, `url`,
  `created_at`.

Webhooks send orders and contacts in this same shape.

## Errors

```json
{ "error": { "code": "not_found", "message": "No order with id 99." } }
```

| Status | `code` | When |
|---|---|---|
| 400 | `invalid_request` | A filter isn't right |
| 401 | `unauthorized` | No key, a wrong key, or a revoked one |
| 403 | `forbidden` | The key can only read |
| 404 | `not_found` | It doesn't exist, or the key's store can't see it |
| 405 | `method_not_allowed` | The address takes another method (GET or POST) |
| 409 | `conflict` | The order can't be marked sent (not paid, cancelled or refunded) |
| 429 | `rate_limited` | Too many requests |
| 500 | `server_error` | Something broke on our side (it's in the error log) |

## Rate limit

Each key can make 120 requests a minute. Every answer says where you are:
`X-RateLimit-Limit`, `X-RateLimit-Remaining`, and `X-RateLimit-Reset` (the Unix time the count
starts again). Over the limit you get 429 with `Retry-After`: the seconds to wait.

## If every request says "Send your API key"

Some Apache hosts drop the `Authorization` header before Venturi sees it. Send the key as
`X-Api-Key: vtk_...` instead, or ask your host to pass the Authorization header through.
