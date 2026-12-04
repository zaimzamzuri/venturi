# Razorpay

Buyers pay on Razorpay's own payment page (a Payment Link): UPI, cards, netbanking and wallets in
India; cards and online banking with Razorpay Curlec in Malaysia; whatever your Razorpay account
offers elsewhere. Venturi never sees card details.

## The keys

1. Log in to the Razorpay Dashboard and pick the mode at the top: Test or Live.
2. Account & Settings › API Keys (under Website and app settings) › Generate Key.
3. Copy the **Key ID** (rzp_test_... or rzp_live_...) and the **Key secret** into Studio ›
   Payments › Razorpay. The secret is shown only once: download the keys when Razorpay offers it.
   If it is lost, regenerate the keys.

## Notifications (webhook)

Studio › Payments › Razorpay shows the **notification address**. In the Razorpay Dashboard:

1. Account & Settings › Webhooks › + Add New Webhook.
2. URL: paste the notification address.
3. Secret: make up a long random secret. Type the same one in Studio as **Webhook secret**.
4. Active events: tick `payment_link.paid`, `payment_link.cancelled` and `payment_link.expired`.
5. Do this in the same mode (Test or Live) as your keys.

The webhook marks an order paid even when the buyer closes the page before coming back. Venturi
accepts a webhook only when its X-Razorpay-Signature matches the secret.

## Test mode

Razorpay decides test or live by the keys, not by an address: test keys (rzp_test_) take only test
payments, live keys take real money. Use test keys while Test mode is on in Studio, and switch to
live keys when you turn it off. Place a test order from the checkout page before going live.

## How a payment is checked

When the buyer comes back, Venturi asks Razorpay's API (with your Key ID and secret) for the
Payment Link it created and takes the status, amount and currency from Razorpay's answer, never
from the address. A link is created for each payment with Venturi's payment code as its reference
and expires after 24 hours.

## Refunds

Refunding an order in Venturi refunds the Razorpay payment in full (a normal refund; Razorpay says
these usually take 5 to 7 working days to reach the buyer). One-click upsells are not offered with
Razorpay: an accepted upsell is a second, short payment on Razorpay's page.

## Currencies

INR and the international currencies Razorpay lists, if international payments are switched on for
your account (MYR with Razorpay Curlec). A few currencies on Razorpay's list are left out because
Razorpay counts them in whole units while Venturi counts them in hundredths (for example XOF, UGX,
RWF, ISK). For KWD, BHD and OMR, prices must end in 0 in the third decimal.

## Built from

- https://razorpay.com/docs/api/payments/payment-links/create-standard/
- https://razorpay.com/docs/api/payments/payment-links/fetch-id-standard/
- https://razorpay.com/docs/payments/payment-links/apis/
- https://razorpay.com/docs/webhooks/payment-links/
- https://razorpay.com/docs/webhooks/validate-test/
- https://razorpay.com/docs/webhooks/setup-edit-payments/
- https://razorpay.com/docs/api/refunds/create-normal/
- https://razorpay.com/docs/api/authentication/
- https://razorpay.com/docs/payments/international-payments/#supported-currencies
- https://curlec.com/docs/api/payments/payment-links/create-standard/
