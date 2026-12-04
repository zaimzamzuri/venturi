# Xendit

Buyers in Indonesia, the Philippines, Thailand, Vietnam and Malaysia pay on Xendit's hosted
checkout page (a Xendit invoice) with a card, bank transfer, e-wallet, QR or any other method you
switched on in your Xendit dashboard for that currency. Takes IDR, PHP, THB, VND and MYR.

## The keys

| Setting | Where to find it |
| --- | --- |
| **Secret API key** | Xendit dashboard › **Settings › API keys › Generate secret key**. Give it **Money-in: Write** permission (to create invoices and read them back). Test keys start with `xnd_development_`. |
| **Webhook verification token** | Xendit dashboard › **Settings › Webhooks** ([dashboard.xendit.co/settings/developers#callbacks](https://dashboard.xendit.co/settings/developers#callbacks)). |

Paste them in **Studio › Payments › Xendit**.

## The notification address

Studio › Payments › Xendit shows a notification address. **Paste it in Xendit**: dashboard ›
Settings › **Webhooks**, in the URL field for **paid invoices**, and save. (You can paste it for
expired invoices too.) Copy the **verification token** from the same page into Venturi. Set this up
in the same mode, test or live, as the key you use.

Each notification must carry that token in its `x-callback-token` header, or it is ignored. Then
Venturi reads the invoice from Xendit's API with your secret key, and takes the status, amount and
currency from there. When a buyer comes back from Xendit, Venturi asks the API the same way: the
address the buyer comes back to never marks an order paid on its own.

## Test mode

Xendit tells test from live by the key. Turn on **Test mode** and paste a test key (it starts with
`xnd_development_`); when you're ready for real orders, turn Test mode off and paste a live key.
Venturi offers Xendit at checkout only when the two match. Test payments never move real money.

## Amounts

Xendit takes whole amounts in IDR and VND. Give IDR prices in whole rupiah: a price with cents
can't be sent to Xendit, and the buyer is asked to pick another method.

## Refunds and one-click upsells

- **Refunds**: whether and how an invoice payment can be refunded depends on the method the buyer
  used, so this package doesn't refund through the API. **Refund** on an order in Studio records it
  as refunded; refund the payment in your Xendit dashboard.
- **One-click upsells**: an invoice doesn't keep the buyer's card. When a buyer says **Yes** to an
  upsell, they pay for it alone on a second, short Xendit page.

Xendit now calls invoices "legacy Payment Links" and suggests its newer Payment Sessions for new
work. This package uses the invoices API (`/v2/invoices`), which Xendit still documents.

## Built from

- Xendit API reference: Invoices (create, get, invoice webhook) and authentication: <https://archive.developers.xendit.co/api-reference/#create-invoice>
- Handling webhooks: <https://docs.xendit.co/docs/handling-webhooks>
- Integration security: <https://docs.xendit.co/docs/integration-security>
- API keys: <https://docs.xendit.co/docs/api-keys>
- Migrating from invoices to Payment Sessions: <https://docs.xendit.co/docs/migrate-to-payment-session>
- Refunds (why they're left out): <https://docs.xendit.co/docs/refund-payment-request>, <https://docs.xendit.co/apidocs/create-a-refund>
