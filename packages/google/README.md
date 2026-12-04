# Google Analytics and Google Ads

See where buyers come from and which ads bring sales. This module puts the Google tag on every
published page and tells it about each visit, lead and sale:

- **Google Analytics** gets page views, views of the offer, the order form, leads and sales, with
  each sale's value, items, shipping and discount code.
- **Google Ads** counts each sale with its value and order number, and each lead if you want.
  Google counts an order number once, so a buyer who reloads the thank-you page isn't counted twice.

Use one of them or both. Each store has its own settings: switch stores at the top left of Studio
to set up another one.

## Set it up

**Google Analytics**

1. Open **Google Analytics › Admin › Data streams** and pick your website (or add one).
2. Copy the **Measurement ID** (it starts with G-) into **Google Analytics measurement ID**.

**Google Ads**

1. Open **Google Ads › Goals › Conversions** and make a conversion for purchases on your website
   (or open the one you have). Under **Tag setup**, pick **Set up the tag yourself**.
2. Google shows a line with `send_to: 'AW-123456789/AbC-D_efG-h12'`. Copy the part before the
   slash into **Google Ads tag ID**, and the part after it into **Purchase conversion label**.
3. For leads, make a second conversion the same way and copy its label into **Lead conversion
   label**.
4. Turn on **enhanced conversions** in the conversion's settings (choose the Google tag). This
   module already sends the buyer's email and phone, hashed with SHA-256, with each sale.

Save. Your pages are published again with the tag in them.

To check it: open your page in **Google Tag Assistant** (tagassistant.google.com). It lists each
event as it fires. Analytics' **Realtime** report shows visits within a minute.

## What Google receives

| On this page | Google Analytics | Google Ads |
| --- | --- | --- |
| Every page | page_view | page visit |
| Sales and landing pages | view_item | |
| The order form | begin_checkout, with the first product's price | |
| A lead form sent | generate_lead | Lead conversion, if you added its label |
| The thank-you page | purchase: order number, value, items, shipping, discount code | Purchase conversion: value and order number |

- A sale counts when the thank-you page shows it as paid, or placed for cash on delivery and bank
  transfer.
- The value includes the upsells the buyer took before the thank-you page.

## Good to know

- These events go from the buyer's browser, so ad blockers can stop them. For sales that blockers
  can't hide, also turn on the Meta or TikTok module, which send from the server too.
- If you sell to buyers in the EU or the UK, the law and Google's policies ask for their consent
  before tracking: add a cookie banner in your store's head code, or leave this module off for
  that store.
- Tell your buyers about analytics and ad tracking in your privacy policy.
