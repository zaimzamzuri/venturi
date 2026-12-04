# TikTok Pixel and Events API

TikTok ads get better the more sales they can see. This module tells TikTok about visits, leads
and sales from two places at once:

- **The TikTok Pixel** on every published page.
- **Your server** (the Events API), for leads and sales. Ad blockers, iPhone privacy settings and
  buyers who close the tab can't stop these.

Each lead and sale carries the same event id from both places, so TikTok counts it once.

Each store has its own settings: switch stores at the top left of Studio to set up another one.

## Set it up

1. Open **TikTok Ads Manager › Tools › Events › Web events** and pick your pixel (or make one).
   Copy its ID (letters and digits, under its name) into **Pixel ID**.
2. In the pixel's **Settings**, find **Events API** and press **Generate access token**. Paste it
   into **Events API access token**.
3. Save. Your pages are published again with the pixel in them.

To check it: copy the code from the pixel's **Test events** tab into **Test event code**, save,
then press **Send a test event** below the settings. Visit your pages and place a test order: the
events show in Test events. Clear the code when you're done.

## What TikTok receives

| Event | From the browser | From your server |
| --- | --- | --- |
| Page view | Every page | |
| ViewContent | Sales and landing pages | |
| InitiateCheckout | The order form page, with the first product's price | |
| Lead | When a lead form is sent | Yes, same event id |
| Purchase | The thank-you page, with the order total | Yes, same event id |

TikTok renamed its events in 2025: **Lead** was "SubmitForm" and **Purchase** was
"CompletePayment". Pick the new names when you choose what an ad optimizes for.

- A sale counts when it's paid, or when it's placed for cash on delivery and bank transfer.
- When upsells follow the order form, the server waits a few minutes, so the sale's value includes
  the upsells the buyer takes. An upsell taken later is sent as a Purchase of its own.
- The server adds what helps TikTok match the buyer to an ad click: email and phone (hashed with
  SHA-256 first), the click id from the ad (`ttclid`), the TikTok cookie, the IP address and the
  browser.

## Good to know

- Tell your buyers about ad tracking in your privacy policy, as TikTok's terms ask.
- The list under **Sent from the server** shows each lead and sale and what TikTok answered.
- A failed send because TikTok was down or slow is tried again later, up to six times.
