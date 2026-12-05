# Affiliates

Let people sell for you. Each affiliate gets their own link; when a buyer who opened it orders and
pays, the affiliate earns a commission. One level only: no affiliates of affiliates.

## How a sale is counted

1. An affiliate shares a link to any of your pages with their code: `yourpage?ref=aina`. Their page
   lists a ready link for each of your live offers.
2. The buyer's browser remembers the affiliate for 30 days (or 1, 7, 60 or 90: **A link counts
   for**). When two affiliates sent the same buyer, the last link opened earns it, or the first if
   you prefer.
3. When the order is paid (or placed to pay on delivery), the commission is written down as
   **Waiting**: a percent of the products after discounts, or of the whole order, or a fixed amount
   per order for affiliates you set that way. Upsells taken in the same order count too.
4. It becomes **Approved** once the order is paid and your return time is over (14 days by default).
   Cash-on-delivery orders count as paid when you mark them paid, after the courier pays you.
5. You pay the affiliate yourself (bank transfer, DuitNow...), then press **Paid** on their row: their
   approved commissions are marked paid, and the payment shows on their page.

A cancelled, refunded or returned order earns nothing; a buyer using their own affiliate link (same
email or phone number) earns nothing; a paused affiliate's link stops counting new sales.

## Joining

- **From the join page; I approve each one** (the default): people fill in the join page, you see
  them at the top of the list, and they get their link by email once you press **Approve**.
- **From the join page, straight away**: they get their link right after the form.
- **Only when I add them**: there is no join page; add affiliates in Studio.

The join page's address is on the module's page in Studio. Every word affiliates read (the join
page, their own page, their emails) is in **Settings › Wording**, in your store's language.

## Their own page

Each affiliate has a private page (a long secret link, no password): their link, clicks in the last
30 days, sales, money waiting, approved and paid, and every sale with its commission. It never shows
your buyers' names or details. Copy its address from their row in Studio to send it again.

## Behind the scenes

Your pages are served from ready-made files without the database, so they stay fast when an ad
sends a crowd. This module writes the active codes to a small file the page server reads
(`storage/cache/affiliates.php`), and clicks are noted next to page views (`storage/visits/*.aff`)
and counted every time you or an affiliate opens a page that shows them (and once a day). Turning the module off removes the file: links stop
counting.

Commissions can be downloaded as a CSV file from the module's page.
