# Stripe

Buyers pay by card, or any other way you turn on in your Stripe Dashboard. You pick where:

- **On Stripe's page** (how it starts): the order button takes buyers to Stripe Checkout, Stripe's own
  payment page, then back to your funnel.
- **Right on your order form**: the card fields show there, in your page's colours. Buyers never leave
  your page, unless their bank wants a check or they pick a way that has a page of its own.

Card numbers go straight to Stripe both ways, never to your site, and Venturi checks every payment
with Stripe's API before it counts as paid.

## 1. Secret key

1. Open the Stripe Dashboard › Developers › **API keys** (dashboard.stripe.com/apikeys).
2. Copy the **Secret key** and paste it in Studio › Payments › Stripe › **Secret key**.
   - Live keys start with `sk_live_`, test keys with `sk_test_`.
   - A restricted key (`rk_live_...`) works too if it may write Checkout Sessions, PaymentIntents,
     Customers and Refunds, and read PaymentMethods. For the card form on your order form, let it also
     write SetupIntents, payment method domains and webhook endpoints: Venturi uses those once, when you
     save. If a permission is missing, Stripe says which one and the message lands in Venturi's error log.

Venturi warns you when the key doesn't match Test mode (a live key with Test mode on, or a test key
with it off).

## 2. The card form on your order form (optional)

1. Set **Where buyers pay** to *Right on your order form*.
2. Copy the **Publishable key** from the same Stripe page as the secret key and paste it.
3. Save. Your order forms change at once.

When you save, Venturi does three things for you. It checks that both keys are from the same account,
tells Stripe your shop's address (Apple Pay, Google Pay and Link only show at addresses Stripe knows),
and adds the events this needs to your webhook. If something needs you, it says so at the top of the page.

Good to know:

- **Which one sells more?** Nobody can tell you for your buyers. Run a split test: in the editor, pick
  the order form block and set **Card form** to *Service's page* in one of the two versions.
- **Live payments need https.** On plain http, buyers pay on Stripe's page. Test mode works on both.
- **Nobody gets stuck.** Buyers whose browser can't load Stripe's form go to Stripe's page instead, with
  what they typed.
- **Weight.** Stripe's fields are heavy: about 2.3 MB to download the first time (measured in December
  2026). They load only on order forms, after your own page, once the buyer gets near the payment part.
  Stripe's page adds nothing to yours.
- **Link** adds a "save my information" box under the card fields. Untick Link under **Ways to pay** to
  leave it out.
- **Cookies.** Stripe's script sets cookies of its own on your domain, to spot fraud. Mention them in your
  privacy notice.
- **Card rules (PCI).** Both ways fit the shortest self-assessment, SAQ A. With the fields on your own
  page, it also asks you to make sure no other script on that page can attack it: add only code you trust
  under Settings › Custom code.

## 3. Webhook (recommended)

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
   - and for the card form on your order form: `payment_intent.succeeded`,
     `payment_intent.payment_failed` and `payment_intent.canceled` (if your webhook is already there,
     Venturi adds these when you save)
4. Choose **Webhook endpoint** and paste the notification address as its URL.
5. Open the new destination, click **Reveal secret**, and paste the `whsec_...` value in
   **Webhook signing secret**.

Venturi accepts a notification only with a valid `Stripe-Signature` made with that secret in the
last 5 minutes, and then reads the payment back from Stripe's API before trusting it. Both event
formats Stripe offers (snapshot and thin) work.

Test mode and live mode have separate webhook destinations with separate secrets: add one in each,
and paste the matching secret when you switch.

## 4. Test mode

Turn on **Test mode**, paste your test keys (`sk_test_...`, and `pk_test_...` for the card form) and the
test webhook's secret, and place an order from your checkout page. No real money moves. Stripe's test cards:

- `4242 4242 4242 4242`: pays, no extra check.
- `4000 0025 0000 3155`: asks for authentication the first time, then one-click upsells go through.
- `4000 0027 6000 3184`: asks for authentication every time, so one-click upsells fall back to
  Stripe's page.

Use a future expiry date, any CVC and any postal code. Turn Test mode off and paste the live keys
before taking real orders.

## One-click upsells

When an upsell follows the checkout, the card is saved on a Stripe customer, and Stripe tells the
buyer so, on its page or under the card fields on yours. When the buyer says yes to the upsell, Venturi charges that card at once, without the buyer typing anything.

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
- https://docs.stripe.com/payments/payment-element
- https://docs.stripe.com/payments/accept-a-payment-deferred
- https://docs.stripe.com/js/elements_object/create_without_intent
- https://docs.stripe.com/js/payment_intents/confirm_payment
- https://docs.stripe.com/elements/appearance-api
- https://docs.stripe.com/payments/payment-methods/pmd-registration
- https://docs.stripe.com/api/payment_method_domains
- https://docs.stripe.com/api/webhook_endpoints/update
- https://docs.stripe.com/security/guide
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
