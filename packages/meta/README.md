# Meta Pixel and Conversions API

Facebook and Instagram ads get better the more sales they can see. This module tells Meta about
visits, leads and sales from two places at once:

- **The browser pixel** on every published page.
- **Your server** (the Conversions API), for leads and sales. Ad blockers, iPhone privacy settings
  and buyers who close the tab can't stop these.

Each lead and sale carries the same event id from both places, so Meta counts it once.

Each store has its own settings: switch stores at the top left of Studio to set up another one.

## Set it up

1. Open **Meta Events Manager › Data sources** and pick your pixel (Meta also calls it a dataset).
   Copy the number under its name into **Pixel ID**.
2. On the same page open **Settings › Conversions API › Generate access token**. Paste it into
   **Conversions API access token**.
3. Save. Your pages are published again with the pixel in them.

To check it: copy the code from **Events Manager › Test events** into **Test event code**, save,
then press **Send a test event** below the settings. Visit your pages and place a test order: the
events show in Test events. Clear the code when you're done, or real events keep going to that tab.

## What Meta receives

| Event | From the browser | From your server |
| --- | --- | --- |
| PageView | Every page | |
| ViewContent | Sales and landing pages | |
| InitiateCheckout | The order form page, with the first product's price | |
| Lead | When a lead form is sent | Yes, same event id |
| Purchase | The thank-you page, with the order total | Yes, same event id |

- A sale counts when it's paid, or when it's placed for cash on delivery and bank transfer.
- When upsells follow the order form, the server waits a few minutes, so the sale's value includes
  the upsells the buyer takes. An upsell taken later is sent as a Purchase of its own.
- The server adds what helps Meta match the buyer to an ad click: email, phone, name, city,
  postcode and country (all hashed with SHA-256 first), the click id from the ad (`fbclid`), the
  browser's Meta cookie, the IP address and the browser.

## Good to know

- Tell your buyers about ad tracking in your privacy policy, as Meta's terms ask.
- The list under **Sent from the server** shows each lead and sale and what Meta answered.
- A failed send because Meta was down or slow is tried again later, up to six times.
