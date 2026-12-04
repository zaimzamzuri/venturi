# Stripe

Buyers pay on Stripe Checkout, Stripe's own hosted payment page. They see cards and the other
payment methods you turn on in your Stripe Dashboard, then come back to your funnel. Venturi checks
every payment with Stripe's API before it counts as paid.

## 1. Secret key

1. Open the Stripe Dashboard › Developers › **API keys** (dashboard.stripe.com/apikeys).
2. Copy the **Secret key** and paste it in Studio › Payments › Stripe › **Secret key**.
   - Live keys start with `sk_live_`, test keys with `sk_test_`.
   - A restricted key (`rk_live_...`) works too if it may write Checkout Sessions, PaymentIntents
     and Refunds, and read PaymentMethods. If a permission is missing, Stripe says which one and
     the message lands in Venturi's error log.

Venturi warns you when the key doesn't match Test mode (a live key with Test mode on, or a test key
with it off).

## 2. Webhook (recommended)

Without a webhook, a payment is confirmed when the buyer comes back from Stripe. With one, it is
confirmed even when the buyer closes the tab first, and payment methods that settle later (bank
debits, for example) are confirmed when the money arrives.

1. Copy the **Notification address** shown in Studio › Payments › Stripe.
2. In Stripe, open Workbench › **Webhooks** › **Add destination**.
3. Pick these events:
   - `checkout.session.completed`
   - `checkout.session.async_payment_succeeded`
   - `checkout.session.async_payment_failed`
   - `checkout.session.expired`
4. Choose **Webhook endpoint** and paste the notification address as its URL.
5. Open the new destination, click **Reveal secret**, and paste the `whsec_...` value in
   **Webhook signing secret**.

Venturi accepts a notification only with a valid `Stripe-Signature` made with that secret in the
last 5 minutes, and then reads the payment back from Stripe's API before trusting it. Both event
formats Stripe offers (snapshot and thin) work.

Test mode and live mode have separate webhook destinations with separate secrets: add one in each,
and paste the matching secret when you switch.

## 3. Test mode

Turn on **Test mode**, paste your test secret key (`sk_test_...`) and the test webhook's secret, and
place an order from your checkout page. No real money moves. Stripe's test cards:

- `4242 4242 4242 4242`: pays, no extra check.
- `4000 0025 0000 3155`: asks for authentication the first time, then one-click upsells go through.
- `4000 0027 6000 3184`: asks for authentication every time, so one-click upsells fall back to
  Stripe's page.

Use a future expiry date, any CVC and any postal code. Turn Test mode off and paste the live keys
before taking real orders.

## One-click upsells

When an upsell follows the checkout, Stripe Checkout saves the card on a Stripe customer and tells
the buyer, on its page, that their payment details will be saved for future payments. When the
buyer says yes to the upsell, Venturi charges that card at once, without the buyer typing anything.

If the card is declined, or the buyer's bank asks for authentication (which an off-session charge
can't show), the buyer pays the upsell on Stripe's page instead. Only cards are kept for one-click
upsells; buyers who paid another way pay each upsell on Stripe's page.

Saving card details can touch privacy rules where you sell: Stripe recommends checking with your
legal or privacy adviser.

## Refunds

Refunding an order in Studio › Orders refunds it through Stripe, to the card or method the buyer
paid with. The refund also shows in your Stripe Dashboard.

## Currencies

Any currency Stripe supports for your account. Venturi converts amounts the way Stripe's
currency page says: zero-decimal currencies (JPY, KRW, VND, ...) in whole units, three-decimal
currencies (BHD, JOD, KWD, OMR, TND) with three decimals, and ISK and UGX as whole units written
with two decimals. Stripe's minimum charge amount for your settlement currency applies.

## Built from

- https://docs.stripe.com/api/checkout/sessions/create
- https://docs.stripe.com/api/checkout/sessions/object
- https://docs.stripe.com/api/payment_intents/create
- https://docs.stripe.com/api/payment_intents/object
- https://docs.stripe.com/api/payment_methods/object
- https://docs.stripe.com/api/refunds/create
- https://docs.stripe.com/api/refunds/object
- https://docs.stripe.com/api/authentication
- https://docs.stripe.com/api/versioning
- https://docs.stripe.com/api/idempotent_requests
- https://docs.stripe.com/api/expanding_objects
- https://docs.stripe.com/api/errors
- https://docs.stripe.com/error-codes
- https://docs.stripe.com/currencies
- https://support.stripe.com/questions/which-payments-methods-and-products-are-available-in-the-uae
- https://docs.stripe.com/payments/checkout/save-during-payment
- https://docs.stripe.com/payments/advanced/save-during-payment
- https://docs.stripe.com/webhooks
- https://docs.stripe.com/events/set-up-events
- https://docs.stripe.com/events/how-events-work
- https://docs.stripe.com/events/manage-webhook-endpoints
- https://docs.stripe.com/api/v2/core/events/event-types
