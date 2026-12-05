# senangPay

Buyers in Malaysia pay on senangPay's secure page with FPX online banking, a card or an e-wallet.
senangPay takes payments in MYR.

## The keys

| Setting | Where to find it |
| --- | --- |
| **Merchant ID** | senangPay dashboard › **Settings › Profile** › Shopping Cart Integration Link. |
| **Secret key** | The same section, next to the Merchant ID. It signs each payment so its amount can't be changed, and checks every answer from senangPay. |
| **Hash type** | The hash type chosen in the same section: SHA256 (HMAC) on newer accounts, MD5 on some older ones. |

Paste them in **Studio › Payments › senangPay**.

## Two addresses to paste in senangPay

senangPay sends every buyer back to one address, and its payment notices to another, both set in
its dashboard. Studio › Payments › senangPay shows both:

1. **Return address** (ends in `/_v/pay/senangpay/return`): paste it as the **Return URL** in
   senangPay › Settings › Profile › Shopping Cart Integration Link.
2. **Notification address** (ends in `/_v/pay/senangpay/notify`): paste it as the **Callback URL**
   in the same section.

Venturi checks the hash on every answer (made with your secret key over the status, the payment,
senangPay's transaction id and its message): an answer without the right hash is ignored. senangPay
signs no amount in its answers; the amount was signed by Venturi in the payment form, and senangPay
refuses a form whose hash is wrong, so a payment it says is paid was paid at the amount Venturi
asked for.

## Test mode

senangPay has a separate sandbox: [sandbox.senangpay.my](https://sandbox.senangpay.my), with its own
Merchant ID and secret key. Turn on **Test mode** and paste the sandbox ones, and set the same two
addresses in the sandbox dashboard. When you're ready for real orders, turn Test mode off and paste
the live ones.

## Refunds and one-click upsells

- **Refunds**: senangPay has no refunds through its payment form. **Refund** on an order in Studio
  records it as refunded; send the money back yourself.
- **One-click upsells**: When a buyer says **Yes** to an upsell, they pay for it alone in a short
  second payment on senangPay's page.

## Built from

senangPay's guide site (guide.senangpay.my) did not answer while this was written; the facts come
from senangPay's own code and documents on GitHub:

- senangPay's open API documents: <https://github.com/senangpay/api_catalog> (integration-api/manual-integration-api-open-api: the payment form fields and the hash)
- senangPay's PrestaShop, Magento and GiveWP plugins: <https://github.com/senangpay/prestashop>, <https://github.com/senangpay/magento>, <https://github.com/senangpay/givewp> (the payment address, the form hash, the return and callback hash, the "OK" answer)
