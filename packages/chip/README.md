# CHIP

Buyers in Malaysia pay on CHIP's secure checkout page with FPX online banking, a card or an
e-wallet: whichever methods are switched on for your CHIP account. CHIP takes payments in MYR.

## The keys

| Setting | Where to find it |
| --- | --- |
| **Secret key** | CHIP merchant portal › **Developers › Keys** ([portal.chip-in.asia/collect/developers/api-keys](https://portal.chip-in.asia/collect/developers/api-keys)). CHIP gives you a test key and a live key. |
| **Brand ID** | CHIP merchant portal › **Developers › Brands** ([portal.chip-in.asia/collect/developers/brands](https://portal.chip-in.asia/collect/developers/brands)). |
| **Webhook public key** (optional) | Only if you add a webhook yourself: see below. |

Paste them in **Studio › Payments › CHIP**.

## The notification address

Studio › Payments › CHIP shows a notification address. **You don't need to paste it anywhere**:
Venturi gives it to CHIP with every payment (the purchase's `success_callback`), and CHIP calls it
as soon as a payment succeeds. Each call is checked with its `X-Signature` header (an RSA signature
over the message, checked with CHIP's public key, which Venturi asks CHIP for with your secret key).
A call that isn't signed by CHIP is ignored.

If you also add a webhook in CHIP › **Developers › Webhooks** with that address, paste the
webhook's public key in **Webhook public key**, so Venturi can check those calls too.

CHIP refuses a notification address with a port number in it (like `:8443`). On such a site
Venturi leaves it out, and payments are confirmed when the buyer comes back to your site.

When a buyer comes back from CHIP, Venturi asks CHIP's API about the purchase (with your secret
key). The address the buyer comes back to never marks an order paid on its own.

## Test mode

CHIP uses the same address for test and live payments: the key decides. Turn on **Test mode** and
paste the **test** secret key; when you're ready for real orders, turn Test mode off and paste the
**live** key. Venturi refuses to start a payment when the two don't match, and never counts a
test purchase as paid while Test mode is off.

CHIP's test cards: `4444 3333 2222 1111` (no 3-D Secure) or `5555 5555 5555 4444` (3-D Secure),
any name, any expiry from this month on, CVC `123`. Change the CVC or the expiry to see a failed
payment.

## One-click upsells

When upsells follow the checkout, Venturi asks CHIP to save the buyer's payment details for later
(`force_recurring`), where the method allows it. When a card was saved, **Yes** on an upsell charges
the same card straight away: Venturi creates a purchase for the upsell and charges it with the
saved card. FPX and payments that can't be saved fall back to a short second payment on CHIP's
page for the upsell alone. If CHIP needs more time for a one-click charge, the buyer waits on the
"Confirming your payment" page until CHIP's notification arrives; they are never asked to pay twice.

## Refunds

**Refund** on an order in Studio › Orders refunds each of its payments through CHIP. CHIP decides
per purchase whether a refund is possible (it depends on how the buyer paid); when it says no,
Studio shows CHIP's message. Some refunds finish later at the bank: they show as refunded in
Venturi and complete at CHIP.

## Built from

- CHIP Collect API reference, create a purchase: <https://docs.chip-in.asia/chip-collect/api-reference/purchases/create>
- CHIP Collect OpenAPI document (purchases, `/charge/`, `/refund/`, `/public_key/`, callbacks and their signatures): <https://docs.chip-in.asia/openapi/chip-collect.yaml>
- Authentication: <https://docs.chip-in.asia/chip-collect/overview/authentication>
- Callbacks: <https://docs.chip-in.asia/chip-collect/overview/callbacks>
