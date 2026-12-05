# ToyyibPay

Buyers in Malaysia pay a bill on ToyyibPay's page with FPX online banking or a card. ToyyibPay
takes payments in MYR, from RM 1.00.

## The keys

| Setting | Where to find it |
| --- | --- |
| **User secret key** | ToyyibPay › your account › **Settings**: the User Secret Key. |
| **Category code** | ToyyibPay › **Category**: make a category (for example "Online orders") and copy its code. Every bill Venturi makes goes in it. |
| **Ways to pay** | FPX online banking and cards, FPX only, or cards only. |
| **FPX fee** | Whether you or the buyer pays ToyyibPay's fee for an FPX payment. Card fees are always yours. |

Paste them in **Studio › Payments › ToyyibPay**.

## The notification address

Studio › Payments › ToyyibPay shows a notification address. **You don't need to paste it
anywhere**: Venturi gives it to ToyyibPay with every bill (as the bill's callback URL), and
ToyyibPay calls it when a payment is made.

Venturi doesn't take the callback's word for it: it asks ToyyibPay's API (Get Bill Transactions,
with your secret key) what was paid on that bill, and checks the bill is the one it made for that
order. The same happens when a buyer comes back from ToyyibPay. The address the buyer comes back to
never marks an order paid on its own.

## Test mode

ToyyibPay has a separate sandbox: [dev.toyyibpay.com](https://dev.toyyibpay.com), a separate
account with its own secret key and categories. Turn on **Test mode** and paste the sandbox ones:
Venturi then makes bills in the sandbox. When you're ready for real orders, turn Test mode off and
paste the live ones from [toyyibpay.com](https://toyyibpay.com).

ToyyibPay can't call a site on your own computer (localhost): payments made there are checked when
the buyer comes back instead.

## Refunds and one-click upsells

- **Refunds**: ToyyibPay's API has no refunds. **Refund** on an order in Studio records it as
  refunded; send the money back yourself.
- **One-click upsells**: FPX doesn't keep a card to charge again. When a buyer says **Yes** to an
  upsell, they pay for it alone in a short second bill on ToyyibPay's page.

## Built from

- ToyyibPay API reference: <https://toyyibpay.com/apireference/>: Create Bill, Get Bill Transactions, the return URL and the callback
