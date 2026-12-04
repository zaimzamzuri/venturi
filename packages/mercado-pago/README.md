# Mercado Pago for Venturi

Checkout Pro: buyers pay on Mercado Pago's page with a card, their Mercado Pago account or their
country's local methods (cash vouchers, bank transfers and others, depending on the country).
Venturi asks Mercado Pago's API about every payment before it marks an order paid.

## The key

1. Sign in at Mercado Pago Developers and open **Your integrations**. Create an application for
   Checkout Pro, or pick the one you have.
2. For real payments: **Production › Production credentials**. Activate them if Mercado Pago asks,
   then copy the **Access Token** into Studio › Payments › Mercado Pago.
3. For tests: **Tests › Test credentials** in the same application. Use that Access Token while
   **Test mode** is on.

## Notifications

Studio › Payments › Mercado Pago shows this site's notification address.

- For live payments Venturi sends that address with every payment (`notification_url`), so
  notifications arrive without any setup.
- Recommended: in your application, open **Webhooks › Configure notifications**, add the address,
  pick the **Payments** event and save. Mercado Pago then shows a **secret signature**: reveal it
  and paste it into **Webhook secret signature**. Venturi then checks the `x-signature` header of
  notifications and drops any with a wrong signature.
- Mercado Pago sends no notifications for payments made with test credentials to an address given
  with the payment; it sends them only to the address set under Your integrations. So for tests,
  set the address there.

Whatever arrives, Venturi reads the payment from Mercado Pago's API (`/v1/payments/{id}`) with
your Access Token and uses only that answer: its status, amount, currency and
`external_reference` (the Venturi payment it belongs to).

## Test mode

1. Turn **Test mode** on and paste the Access Token from **Tests › Test credentials**.
2. Pay as the test buyer from **Your integrations › your application › Test accounts**, in a
   private browser window, with one of Mercado Pago's test cards. The cardholder name picks the
   outcome: `APRO` approves, `OTHE` declines, `CONT` leaves it pending.
3. Turn Test mode off and paste the production Access Token before taking real orders. With Test
   mode off, Venturi ignores any payment Mercado Pago reports as a test (`live_mode: false`).

Mercado Pago only sends buyers back to `https` addresses, so on a local copy without https the
buyer returns through Mercado Pago's own pages and the order waits for its notification.

## How a payment is confirmed

- Venturi creates a payment preference with the order as one item, the Venturi payment id as
  `external_reference`, and this site's return address for approved, pending and failed payments.
- When the buyer comes back, Mercado Pago adds `payment_id` to the address. Venturi reads that
  payment from the API and checks that its `external_reference` is the payment the buyer came back
  for.
- Cash and other offline methods stay pending until the buyer pays at the counter or bank; the
  order waits as "Confirming your payment" until the notification comes.

## Currencies and countries

Checkout Pro charges in the seller account's local currency: ARS (Argentina), BRL (Brazil), CLP
(Chile), COP (Colombia), MXN (Mexico), PEN (Peru) and UYU (Uruguay). Use the currency of the
country your Mercado Pago account is in. CLP amounts are whole numbers; the others can have up to
two decimals.

## Refunds and one-click upsells

- **Refunds**: refunding an order in Studio › Orders refunds the Mercado Pago payment through the
  API (with the `X-Idempotency-Key` header Mercado Pago requires).
- **One-click upsells**: not offered. When a buyer says yes to an upsell, Mercado Pago's page opens
  again for the upsell amount alone.

## Built from

- Create preference: https://www.mercadopago.com.mx/developers/en/reference/online-payments/checkout-pro-preferences/create-preference/post
- Get payment: https://www.mercadopago.com.mx/developers/en/reference/online-payments/checkout-pro-preferences/get-payment/get
- Create refund: https://www.mercadopago.com.mx/developers/en/reference/online-payments/checkout-pro-preferences/create-refund/post
- Return URLs: https://www.mercadopago.com.br/developers/en/docs/checkout-pro-preferences/configure-back-urls
- Payment notifications and the x-signature check: https://www.mercadopago.com.br/developers/en/docs/checkout-pro-preferences/payment-notifications
- Credentials: https://www.mercadopago.com.mx/developers/en/docs/checkout-pro-preferences/additional-content/credentials
- Test purchases: https://www.mercadopago.com.br/developers/en/docs/checkout-pro-preferences/integration-test/test-purchases
- Countries (per-country developer sites): https://www.mercadopago.com.br/developers/llms.txt, and each country's create-preference reference for its currency (for example https://www.mercadopago.cl/developers/en/reference/online-payments/checkout-pro-preferences/create-preference/post for CLP whole amounts)
