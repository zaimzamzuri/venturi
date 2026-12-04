# PayPal for Venturi

Buyers pay on PayPal's own page. When they come back, Venturi captures the payment through
PayPal's API (PayPal only takes the money at that moment) and marks the order paid once PayPal
says the capture is complete.

## The keys

1. Sign in at [developer.paypal.com](https://developer.paypal.com) with your PayPal business account.
2. Open **Apps & Credentials**. Under **REST API apps**, use the **Default Application** or
   **Create App**.
3. Copy the **Client ID** and the **Secret** into Studio › Payments › PayPal.

PayPal keeps sandbox apps and live apps apart, with different keys. Paste the sandbox app's keys
while **Test mode** is on, and the live app's keys when you turn it off.

## Notifications (recommended)

Studio › Payments › PayPal shows this site's notification address. In the same PayPal app, add a
webhook with that address and these events:

- `CHECKOUT.ORDER.APPROVED`: the buyer approved but closed the tab before coming back. Venturi
  captures the order anyway.
- `PAYMENT.CAPTURE.COMPLETED`, `PAYMENT.CAPTURE.PENDING`, `PAYMENT.CAPTURE.DECLINED`: a capture
  that PayPal finished, held or declined after the buyer left.

Copy the webhook's **Webhook ID** into the **Webhook ID** field. Venturi checks every webhook with
PayPal's verify-webhook-signature API, using that ID, and then reads the order or capture again
from PayPal before it changes anything. Mock events from PayPal's Webhooks simulator can't be
verified, so Venturi ignores them; test with a real sandbox payment.

Without a webhook ID, payments still work: they are confirmed when the buyer comes back from
PayPal.

## Test mode

With **Test mode** on, Venturi talks to PayPal's sandbox (`api-m.sandbox.paypal.com`) and no real
money moves. Pay with a sandbox personal account from **Testing Tools › Sandbox Accounts** in
the developer dashboard. Turn Test mode off and paste the live app's keys before taking real
orders.

## How a payment is confirmed

- Venturi creates a PayPal order (intent `CAPTURE`) with the Venturi payment id as `custom_id`,
  and sends the buyer to PayPal's approval page.
- When the buyer comes back, Venturi reads the order with your keys, checks that its `custom_id`
  is the payment the buyer came back for, captures it, and reports the status, amount and
  currency of the capture. A browser address alone never marks anything paid.
- The order asks PayPal for immediate payment only (`IMMEDIATE_PAYMENT_REQUIRED`), so a capture
  normally completes at once. If PayPal holds one for review, the order waits as "Confirming your
  payment" until the `PAYMENT.CAPTURE.COMPLETED` webhook arrives.
- Orders Venturi creates carry `reference_id: "venturi"`. A webhook only makes Venturi capture
  orders with that mark, so it never captures an order that another shop or app made with the
  same PayPal app.
- PayPal's page doesn't ask for a shipping address: the buyer already gave it on your order form.

## Currencies

AUD, BRL, CAD, CNY, CZK, DKK, EUR, HKD, HUF, ILS, JPY, MYR, MXN, TWD, NZD, NOK, PHP, PLN, GBP,
RUB, SGD, SEK, CHF, THB and USD, as listed by PayPal. HUF, JPY and TWD have no decimals at PayPal:
prices in those currencies must be whole amounts. PayPal says BRL, CNY and MYR work only for
PayPal accounts registered in that country.

## Refunds and one-click upsells

- **Refunds**: refunding an order in Studio › Orders refunds the PayPal capture through the API.
- **One-click upsells**: not offered. When a buyer says yes to an upsell, PayPal opens again for
  the upsell amount alone.

## Built from

- Orders API v2: https://developer.paypal.com/docs/api/orders/v2/ (schema: https://developer.paypal.com/api/orders/v2/schema.json)
- Payments API v2 (captures, refunds): https://developer.paypal.com/api/payments/v2/schema.json
- Authentication (OAuth 2.0 client credentials): https://developer.paypal.com/api/rest/authentication/
- Get started (Apps & Credentials, sandbox accounts): https://developer.paypal.com/api/rest/
- Webhooks and signature verification: https://developer.paypal.com/api/rest/webhooks/rest/ (schema: https://developer.paypal.com/api/webhooks/v1/schema.json)
- Webhook event names: https://developer.paypal.com/api/rest/webhooks/event-names/
- Currency codes: https://developer.paypal.com/api/rest/reference/currency-codes/
