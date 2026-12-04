# Square

Buyers pay on a Square-hosted checkout page made for each payment, then come back to your funnel.
The money goes to your Square account. Venturi checks every payment with Square's API before it
counts as paid.

Square takes payments for sellers in the United States, Canada, the United Kingdom, Ireland,
France, Spain, Australia and Japan, in the currency of your Square location: USD, CAD, GBP, EUR,
AUD or JPY. The store's currency must be the one of the location you use.

## 1. Access token and location

1. Open the Square Developer Console (developer.squareup.com/apps) and open your application (make
   one if you have none).
2. In the left pane, choose **Credentials**. Under **Production Access token**, choose **Show**,
   copy it, and paste it in Studio › Payments › Square › **Access token**.
3. In the left pane, choose **Locations**, copy the ID of the location that should receive the
   payments, and paste it in **Location ID**.

The access token gives full access to your Square account: it is stored encrypted and never shown
again.

## 2. Webhook (recommended)

Without a webhook, a payment is confirmed when the buyer comes back from Square. With one, it is
confirmed even when the buyer closes the tab first, and slower payments (such as ACH bank
transfers in the US) are confirmed when they complete.

1. Copy the **Notification address** shown in Studio › Payments › Square.
2. In the Developer Console, open your application. In the left pane, under **Webhooks**, choose
   **Subscriptions**, then **Add subscription**.
3. Paste the notification address as the URL and pick the events `payment.created` and
   `payment.updated`. Save.
4. Open the subscription, choose **Show** in the **Signature key** box, and paste the key in
   **Webhook signature key**.

Square signs each notification with that key over the exact URL saved in the subscription. If
Square reaches this site at another address than the one Studio shows (a different domain, for
example), paste the URL saved in Square in **Notification URL saved in Square**. Otherwise leave it
empty.

Venturi accepts a notification only with a valid signature, and then reads the order and its
payments back from Square's API before trusting it.

Sandbox and production have separate subscriptions with separate signature keys: add one in each,
and paste the matching key when you switch.

## 3. Test mode

Turn on **Test mode** and paste the **Sandbox** access token (Credentials page) and a Sandbox
location ID (Locations page) instead of the production ones, plus the Sandbox subscription's
signature key. Payments then go to Square's Sandbox: no real money moves. Pay with Square's test
card `4111 1111 1111 1111`, CVV `111`, any future expiry date (and a postal code for USD, CAD and
GBP).

Square's Sandbox takes card payments only (no Apple Pay, Google Pay, Cash App Pay, Afterpay or ACH),
and its checkout page looks different from the live one.

Turn Test mode off and paste the production token, location ID and signature key before taking real
orders.

## One-click upsells

Not with Square. Square's hosted checkout page doesn't give the seller a saved card to charge later,
so when a buyer says yes to an upsell, they pay for it on a short Square checkout page of its own.

## Refunds

Refunding an order in Studio › Orders refunds it through Square, to the card or method the buyer
paid with. Square can take a moment to complete a refund; Venturi records it as soon as Square
accepts it.

## What the checkout page doesn't offer

So that the amount paid is always the order's amount, Venturi turns off tips, coupons and loyalty
rewards on the pages it creates, and doesn't ask for a shipping address there.

## Built from

- https://developer.squareup.com/docs/checkout-api
- https://developer.squareup.com/docs/checkout-api/square-order-checkout
- https://developer.squareup.com/docs/checkout-api/quick-pay-checkout
- https://developer.squareup.com/docs/checkout-api/optional-checkout-configurations
- https://developer.squareup.com/docs/checkout-api/guidelines-and-limitations
- https://developer.squareup.com/reference/square/checkout-api/create-payment-link
- https://developer.squareup.com/reference/square/objects/CheckoutOptions
- https://developer.squareup.com/reference/square/objects/PrePopulatedData
- https://developer.squareup.com/reference/square/objects/Checkout
- https://developer.squareup.com/reference/square/orders-api/retrieve-order
- https://developer.squareup.com/reference/square/objects/Order
- https://developer.squareup.com/reference/square/enums/OrderState
- https://developer.squareup.com/reference/square/objects/Tender
- https://developer.squareup.com/reference/square/payments-api/get-payment
- https://developer.squareup.com/reference/square/objects/Payment
- https://developer.squareup.com/reference/square/refunds-api/refund-payment
- https://developer.squareup.com/reference/square/objects/PaymentRefund
- https://developer.squareup.com/docs/payments-api/webhooks
- https://developer.squareup.com/reference/square/payments-api/webhooks/payment.updated
- https://developer.squareup.com/docs/webhooks/overview
- https://developer.squareup.com/docs/webhooks/step2subscribe
- https://developer.squareup.com/docs/webhooks/step3validate
- https://developer.squareup.com/docs/build-basics/versioning-overview
- https://developer.squareup.com/docs/build-basics/access-tokens
- https://developer.squareup.com/docs/build-basics/common-data-types/working-with-monetary-amounts
- https://developer.squareup.com/docs/international-development
- https://developer.squareup.com/docs/locations-api
- https://developer.squareup.com/docs/devtools/sandbox/overview
- https://developer.squareup.com/docs/devtools/sandbox/payments
