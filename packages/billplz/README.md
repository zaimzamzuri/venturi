# Billplz

Buyers in Malaysia pay a bill on Billplz's secure page, straight from their bank with FPX, or with
the cards and e-wallets switched on for your collection. Billplz takes payments in MYR.

## The keys

| Setting | Where to find it |
| --- | --- |
| **API secret key** | Billplz › **Settings › Keys & Integration** › API Secret Key. |
| **Collection ID** | Billplz › **Billing**: make a collection (for example "Online orders") or open one, and copy its ID. Every bill Venturi makes goes in it. |
| **X Signature key** | Billplz › **Settings › Keys & Integration**: turn on X Signature, then copy the X Signature Key. It checks that each payment notice really came from Billplz. |

Paste them in **Studio › Payments › Billplz**.

## The notification address

Studio › Payments › Billplz shows a notification address. **You don't need to paste it anywhere**:
Venturi gives it to Billplz with every bill (as the bill's `callback_url`), and Billplz calls it
when the bill is paid. Each call is checked with its X Signature (HMAC-SHA256 made with your X
Signature key): a call without the right signature is ignored.

When a buyer comes back from Billplz, Venturi asks Billplz's API about the bill with your secret
key. The address the buyer comes back to never marks an order paid on its own.

## Test mode

Billplz has a separate sandbox: [billplz-sandbox.com](https://www.billplz-sandbox.com), a separate
account with its own secret key, collection and X Signature key. Turn on **Test mode** and paste
the sandbox ones: Venturi then sends bills to the sandbox. When you're ready for real orders, turn
Test mode off and paste the live ones from [billplz.com](https://www.billplz.com).

## Refunds and one-click upsells

- **Refunds**: Billplz's API has no refunds for bills. **Refund** on an order in Studio records it
  as refunded; send the money back yourself.
- **One-click upsells**: FPX doesn't keep a card to charge again. When a buyer says **Yes** to an
  upsell, they pay for it alone in a short second bill on Billplz's page.

## Built from

- Billplz API reference: <https://www.billplz.com/api> (served at <https://support.billplz.com/api>): v3 bills (create, get), the callback, the redirect, X Signature with its worked examples
