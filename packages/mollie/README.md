# Mollie for Venturi

Buyers pay on Mollie's hosted checkout, with the payment methods you switched on for your website
profile in Mollie (cards, iDEAL, Bancontact, PayPal and others). Venturi never takes a browser's
word for a payment: it asks Mollie's API about every payment before it marks an order paid.

## The key

1. Sign in to your Mollie dashboard.
2. Open **Developers › API keys** for the website profile you sell from.
3. Copy the key into **API key** in Studio › Payments › Mollie.

Mollie gives every profile a pair of keys. The key decides whether payments are real:

- `test_...`: test payments, no money moves. Use it while **Test mode** is on.
- `live_...`: real payments. Use it when Test mode is off.

Venturi won't offer Mollie at checkout while the key and the Test mode switch disagree (a live key
with Test mode on, or a test key with Test mode off), and it ignores a test payment that arrives
while Test mode is off.

## Notifications

Studio › Payments › Mollie shows this site's notification address. You don't paste it anywhere:
Venturi sends it to Mollie as the `webhookUrl` of every payment. Mollie calls it when a payment
becomes paid, authorized, failed, canceled or expired (and for refunds and chargebacks). The call
only carries the payment's id, so Venturi fetches the payment from Mollie's API to learn its status.

Mollie can't reach `localhost`. On a local test copy Venturi leaves the webhook out, and the
payment is confirmed when the buyer comes back from Mollie.

## Test mode

With a `test_` key, Mollie shows a test checkout page where you pick the outcome (paid, failed,
canceled, expired...). Mollie says the API, webhooks included, behaves the same in test and live
mode.

## Currencies

AED, AUD, BRL, CAD, CHF, CZK, DKK, EUR, GBP, HKD, HUF, ILS, ISK, JPY, MXN, MYR, NOK, NZD, PHP,
PLN, RON, RUB, SEK, SGD, THB, TWD, UAH, USD and ZAR, as listed by Mollie. Most methods take EUR
only. Other currencies work with cards, PayPal and some local methods: Mollie's multicurrency page
lists which. ISK and JPY have no decimals at Mollie, so prices in them must be whole amounts.

## Refunds and one-click upsells

- **Refunds**: refunding an order in Studio › Orders creates a Mollie refund. Mollie may queue it
  until your Mollie balance covers it; Venturi records it as refunded either way.
- **One-click upsells**: not offered. Mollie's on-demand (recurring) payments are processed in the
  background and report their result later, while a one-click upsell needs the answer at once.
  When a buyer says yes to an upsell, Mollie's checkout opens again for the upsell amount alone.
- Venturi doesn't capture authorized payments. Methods that Mollie only authorizes and that need a
  separate capture later stay "Confirming your payment": leave them off for this profile.

## Built from

- Create payment: https://docs.mollie.com/reference/create-payment
- Get payment: https://docs.mollie.com/reference/get-payment
- Create refund: https://docs.mollie.com/reference/create-refund
- Webhooks: https://docs.mollie.com/reference/webhooks
- API keys and test mode: https://docs.mollie.com/docs/authentication, https://docs.mollie.com/docs/testing
- Supported currencies and decimals: https://docs.mollie.com/docs/multicurrency
- Recurring payments (why one-click is not offered): https://docs.mollie.com/docs/recurring-payments
