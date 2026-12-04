# Paystack

Buyers pay on Paystack's own checkout page: card, bank, bank transfer, USSD or mobile money,
whichever your Paystack account offers in the buyer's country. Venturi never sees card details.

## The key

1. Log in to the Paystack Dashboard.
2. Settings › API Keys & Webhooks (in newer dashboards: Developers).
3. Copy the **Secret key** (sk_test_... or sk_live_...) into Studio › Payments › Paystack.

Only the secret key is needed: Paystack signs its webhooks with it too.

## Notifications (webhook)

Studio › Payments › Paystack shows the **notification address**. On the same Paystack page
(API Keys & Webhooks), paste it as the **Webhook URL** for the mode you use (test or live), and
save. Paystack then sends `charge.success` when a payment goes through, even when the buyer closes
the page before coming back.

Venturi accepts a webhook only when its x-paystack-signature (HMAC-SHA512 of the body with your
secret key) is right, and even then it takes the amount and status from Paystack's Verify
Transaction API, not from the webhook.

## Test mode

Paystack decides test or live by the key: sk_test_ keys take only test payments, sk_live_ keys take
real money. Use the test key while Test mode is on in Studio, and the live key when you turn it off.
Test and live each have their own webhook URL field: fill in both if you use both.

## How a payment is checked

Each payment starts a Paystack transaction whose reference is Venturi's payment code. When the
buyer comes back (or the webhook arrives), Venturi asks Paystack's Verify Transaction API for that
reference and takes the status, amount and currency from the answer. A buyer who cancels on
Paystack's page is sent back to the order form.

Paystack needs the buyer's email address: keep the Email field on the order form required.

## One-click upsells

When a buyer pays by card and Paystack marks the card's authorization reusable, Venturi keeps it
(sealed) with the buyer's email. If the buyer then says yes to an upsell, Venturi charges that card
for the upsell alone with Paystack's Charge Authorization, without the buyer typing anything. If
the bank wants the buyer to approve the charge, they are sent to Paystack's page for it; if the
charge is declined, they pay for the upsell on Paystack's page as usual. Bank, transfer and mobile
money payments can't be charged again, so upsells after them are a second, short payment.

## Refunds

Refunding an order in Venturi asks Paystack to refund the transaction in full. Paystack queues the
refund; it shows in your Paystack Dashboard until it is processed.

## Currencies

NGN, GHS, KES, ZAR, USD and XOF, as Paystack lists them. Each currency must be switched on for your
Paystack account. Paystack's smallest amounts are NGN 50, USD 2, GHS 0.10, ZAR 1, KES 3 and XOF 1;
XOF prices must be whole numbers.

## Built from

- https://paystack.com/docs/api/ (supported currencies, base URL, keys)
- https://paystack.com/docs/api/transaction/ (initialize, verify, charge authorization)
- https://paystack.com/docs/api/refund/
- https://paystack.com/docs/api/authentication/
- https://paystack.com/docs/payments/verify-payments/
- https://paystack.com/docs/payments/recurring-charges/
- https://paystack.com/docs/payments/webhooks/
