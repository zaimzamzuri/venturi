# Bayarcash

Buyers in Malaysia pay on Bayarcash's secure page, straight from their bank with FPX, or with the
channel you pick (DuitNow, cards, e-wallets, buy now pay later, ...). Bayarcash takes payments in
MYR, from RM 1.00 to RM 30,000.00 per payment (some channels have their own minimum).

## The keys

| Setting | Where to find it |
| --- | --- |
| **Personal Access Token** | Bayarcash console › your **account settings** › Personal Access Token. |
| **Portal key** | Bayarcash console › **Portals**: the portal (shop) that collects these payments. |
| **API secret key** | Bayarcash console › your **profile** › API secret key. It signs each payment Venturi starts and checks every notification from Bayarcash. |
| **Payment channel** | How buyers pay on Bayarcash's page. FPX is switched on for every account; ask Bayarcash to switch on others for your portal before you pick them. |

Paste them in **Studio › Payments › Bayarcash**.

## The notification address

Studio › Payments › Bayarcash shows a notification address. **You don't need to paste it
anywhere**: Venturi gives it to Bayarcash with every payment (as the payment's `callback_url`), and
Bayarcash calls it when the payment has its final result. Each call is checked with its checksum
(HMAC-SHA256 made with your API secret key): a call without the right checksum is ignored. If
Bayarcash's support ever asks for your callback URL, give them this address.

When a buyer comes back from Bayarcash, Venturi checks the checksum on what Bayarcash sent along, or
else asks Bayarcash's API about the payment with your token. The address the buyer comes back to
never marks an order paid on its own.

## Test mode

Bayarcash has a separate sandbox: [console.bayarcash-sandbox.com](https://console.bayarcash-sandbox.com),
with its own token, portal key and API secret key. Turn on **Test mode** and paste the sandbox
ones: Venturi then sends payments to the sandbox (`api.console.bayarcash-sandbox.com`). When you're
ready for real orders, turn Test mode off and paste the live ones from
[console.bayar.cash](https://console.bayar.cash).

## Refunds and one-click upsells

- **Refunds**: Bayarcash's API has no refunds for these payments. **Refund** on an order in Studio
  records it as refunded; send the money back yourself (from your Bayarcash console or your bank).
- **One-click upsells**: FPX and DuitNow don't keep a card to charge again. When a buyer says
  **Yes** to an upsell, they pay for it alone in a short second payment on Bayarcash's page.

## Built from

- Bayarcash API v3 reference: <https://api-reference.bayarcash.com/> (full text: <https://api-reference.bayarcash.com/llms-full.txt>): payment intents, transactions, payment channels, checksums, the transaction callback
- Earlier Bayarcash API pages: <https://api.webimpian.support/bayarcash> (Payment Intent, Payment Intent ID, Transaction ID, Callback, Checksum Validation)
- Bayarcash's official PHP SDK (read for the checksum field lists): <https://github.com/webimpian/bayarcash-php-sdk>
- Bayarcash's official demo (callback handling): <https://github.com/webimpian/bayarcash-php-demo>
