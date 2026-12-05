# Ad spend and ROAS

See which ads pay. Bring in what each campaign spent on Facebook, Instagram, TikTok and Google, and
Venturi puts it next to the orders its ads brought. For each campaign and each day you see:

- what it spent, and the sales its ads brought
- ROAS (sales from ads ÷ spend) and cost per order
- whether it's **Paying** or **Losing**, against your break-even ROAS

The numbers come from your own orders in Venturi, not from what the ad platforms report.

## Bring your spend in

- **Import an export:** on the report (**Ads** in Studio's menu), choose a CSV or Excel (.xlsx) file
  and press **Import**. **How to export** says where to find it in Meta Ads Manager, TikTok Ads
  Manager and Google Ads. The export must be broken down by day and by campaign.
  - Venturi finds the columns by their names, in any order, under any title lines. Files can be in
    UTF-8 or UTF-16, with commas, semicolons or tabs, and amounts like 1,234.56 or 1.234,56.
  - When it can't tell a column, it asks: choose the day, campaign name and amount spent columns,
    the header row, the currency and whether days are written day first or month first.
  - Importing the same days again replaces them, because the platforms keep correcting a day's spend
    for a day or two.
  - Old Excel files (.xls) aren't read: save them as .xlsx or export a CSV. Files can be up to
    15 MB and 100,000 rows.
- **Straight from Meta:** add your **Meta ad account ID** and an access token with the `ads_read`
  permission. A system user's token works best (Business settings › Users › System users).
  **Test connection** shows the ad account's name, currency and time zone. **Bring in the last 30
  days now** fetches them at once.
- **Straight from TikTok:** you need your own app in TikTok API for Business, with the Reporting
  permission. TikTok reviews new apps, which it says may take 2 to 3 business days.
  - Give the app the redirect URL shown on the module page.
  - Paste the app ID, secret and advertiser authorization URL here and save.
  - Press **Connect TikTok** and sign in. The last 30 days come in at once.
- **Every night:** the last 3 days come in again from Meta and TikTok, whichever are set up.
- **Google Ads:** import exports for now.

## How orders find their campaign

Each order counts for the campaign of the last ad link the buyer clicked before buying. Put the tags
from **Tag your ads** on your ads' links. There's one line each for Meta, TikTok and Google, ready to
copy.

- **The platform** comes from `utm_source`: fb, ig, facebook or instagram mean Meta. Without one,
  the ad's click ID tells it (TikTok, Google or Meta).
- **The campaign** is found by, in this order:
  1. its ID (`utm_id`), so a renamed campaign still matches
  2. a tag you matched to a campaign by hand
  3. its name (`utm_campaign`). Names are compared in any case, with extra spaces ignored, and with
     `+` or `%20` read as spaces.
- **One campaign, not two:** an export without campaign IDs finds a campaign that Meta or TikTok
  already sent by its name. Days imported by name move to the campaign's ID when the ID arrives.
- **Sales from ads with no campaign found:** orders whose tag matches no campaign are listed with
  their sales. Choose the campaign a tag belongs to. It's remembered, and earlier orders count too.
- **Which orders count:** paid orders, cash-on-delivery orders waiting to be delivered, and orders
  sent. Cancelled and refunded orders don't.

## The report

- **The numbers:** ad spend, sales from ads, ROAS and cost per order, for 7 days, 30 days, this
  month, last month or any days you choose.
- **Blended ROAS:** every sale on those days ÷ ad spend. It counts buyers who came back without an
  ad link.
- **Break-even ROAS:** set it in the settings, such as 2.5 when every RM 1 of ads must bring RM 2.50
  of sales. Campaigns at or above it show **Paying**, below it **Losing**.
- **Campaigns:** each with its spend, clicks, orders, sales, ROAS and cost per order, most spend
  first.
- **By day:** spend, sales from ads and every sale, in your store's days.
- **Spend in another currency** is listed, but left out of the totals and of ROAS.
- **CSV:** downloads the campaigns and the unmatched tags.
- **Today:** Studio's Today page shows a card with the period's spend, ROAS and best campaign once
  there's spend.
- **Remove imported spend:** removes one platform's spend for the days you choose, for imports
  made by mistake. The orders stay.

The report is for owners and admins.

## What has and hasn't been tested

- **Exports:** the platforms don't publish their export layouts. The column names Venturi looks for
  come from their help pages and common exports. They haven't been checked against real files from
  every platform and language yet. When a file uses other names, the column form takes it.
- **Meta and TikTok:** built to Meta's Marketing API (version 27, ad insights) and TikTok's Business
  API (version 1.3, the basic report). The tests run against a stand-in that checks what's sent
  against those documents. They haven't been tried on live accounts yet: that needs your own.
- **Campaigns deleted on TikTok:** TikTok's report leaves out deleted campaigns by default, so their
  spend may be missing. Import an export for those days.
- **Time zones:** the platforms count days in the ad account's time zone. **Test connection** warns
  when Meta's differs from your store's, as a day's spend and sales can then differ by those hours.
- **Not covered yet:**
  - Google Ads straight from Google
  - ad sets and single ads (campaigns only)
  - profit after product and delivery costs
