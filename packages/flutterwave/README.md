# Flutterwave

Buyers pay on Flutterwave's own checkout page: card, mobile money, bank transfer and the other
methods your Flutterwave account offers in the buyer's country. Venturi never sees card details.
This uses Flutterwave's v3 API (Checkout, also called Flutterwave Standard), which is where
Flutterwave documents its hosted checkout page; the newer v4 API documents direct charges only.

## The key

1. Log in to the Flutterwave Dashboard.
2. Use the mode switch in the menu to pick Test or Live: the dashboard shows that mode's keys.
3. Settings › API Keys (under Developers): copy the **Secret key** into Studio › Payments ›
   Flutterwave. The public and encryption keys are not needed.

## Notifications (webhook)

Studio › Payments › Flutterwave shows the **notification address**. In the Flutterwave Dashboard:

1. Settings › Webhooks.
2. URL: paste the notification address.
3. Secret hash: make up a long random secret. Type the same one in Studio as **Webhook secret hash**.
4. Turn on the webhook options for payments (and retries, if offered), then save.

Flutterwave sends the secret hash back in a `verif-hash` header; Venturi ignores any webhook without
the right one. Even then it takes the amount and status from Flutterwave's Verify Transaction API,
as Flutterwave recommends, not from the webhook. The webhook marks an order paid even when the
buyer closes the page before coming back.

## Test mode

Flutterwave decides test or live by the key: test keys contain `_TEST` and take only test payments;
live keys take real money. Use the test key while Test mode is on in Studio, and the live key when
you turn it off. Set up the webhook in the same mode as the key.

## How a payment is checked

Each payment is a Flutterwave checkout whose `tx_ref` is Venturi's payment code. When the buyer
comes back, Flutterwave adds the transaction's id to the address; Venturi asks Flutterwave's Verify
API about it and accepts it only if it carries this payment's `tx_ref`, then takes the status,
amount and currency from Flutterwave's answer. A buyer who cancels is sent back to the order form.

Flutterwave needs the buyer's email address: keep the Email field on the order form required.

## One-click upsells

When a buyer pays by card, Flutterwave's verified transaction includes a card token. Venturi keeps
it (sealed) with the buyer's email. If the buyer then says yes to an upsell, Venturi charges that
card for the upsell alone with a tokenized charge. Flutterwave uses 3-D Secure for such charges by
default, so the buyer may first see their bank's approval page; if the charge fails, they pay for
the upsell on Flutterwave's page as usual. Mobile money and bank
payments can't be charged again, so upsells after them are a second, short payment.

## Refunds

Refunding an order in Venturi refunds the Flutterwave transaction in full. Flutterwave says card
refunds reach the buyer within 3 to 15 days, mobile money within 3 to 5 days.

## Currencies

NGN, GHS, KES, UGX, TZS, RWF, ZAR, ZMW, MWK, XAF, XOF, EGP, SLL, USD, EUR, GBP, CAD and COP, from
Flutterwave's lists of accepted currencies. Which ones you can take depends on your Flutterwave
account and country.

## Built from

- https://developer.flutterwave.com/docs/collections-inflow/flutterwave-standard
- https://developer.flutterwave.com/api/charge/standard
- https://developer.flutterwave.com/docs/transaction-verification
- https://developer.flutterwave.com/api/transactions/verify-transaction
- https://developer.flutterwave.com/api/transactions/verify-transaction-with-tx-ref
- https://developer.flutterwave.com/docs/webhooks
- https://developer.flutterwave.com/docs/recurring-payments/card-tokenization
- https://developer.flutterwave.com/api/tokenized-charges/charge-with-token-1
- https://developer.flutterwave.com/api/transactions/transaction-refund
- https://developer.flutterwave.com/docs/payment-operations/refunds
- https://developer.flutterwave.com/docs/authentication
- https://developer.flutterwave.com/v4/docs/authentication (why this uses v3)
- https://flutterwave.com/gb/support/general/what-are-the-currencies-accepted-on-flutterwave
