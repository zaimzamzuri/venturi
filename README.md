<div align="center">

<p><a href="https://zaimzamzuri.my/venturi/"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/hero-dark.svg"><img src=".github/readme/hero-light.svg" width="830" alt="Venturi. Sales funnels and checkout you own. Narrow the path. Speed up the sale. Free and open source, AGPL-3.0, plain PHP and MySQL. A gauge reads 0.57 ms, the median time a published page takes to answer. Below, a venturi tube: visitors flow in wide on the left in blue, speed up through the narrow checkout, and leave on the right in coral, paid."></picture></a></p>

**Venturi is a sales funnel and checkout that runs on your own server. Free, open source, no fee per funnel.**<br>Sales page, order form, one-click upsells and thank-you page, paid the way your buyers already pay.

**[Website](https://zaimzamzuri.my/venturi/)** · **[Try the demo](https://zaimzamzuri.my/venturi/demo/)** · [Set up](#set-up-in-minutes) · [Every feature](#every-feature) · [Payment methods](#payment-methods) · [Install](#install) · [License: AGPL-3.0](LICENSE)

[![Tests](https://github.com/zaimzamzuri/venturi/actions/workflows/tests.yml/badge.svg)](https://github.com/zaimzamzuri/venturi/actions/workflows/tests.yml) [![Latest release](https://raw.githubusercontent.com/zaimzamzuri/zaimzamzuri/badges/venturi.svg)](https://github.com/zaimzamzuri/venturi/releases/latest)

</div>

<!-- why: made by readme-art/usp/readme.py -->
<p align="center"><a href="https://zaimzamzuri.my/venturi/demo/chat.html"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/why-1-dark.svg"><img src=".github/readme/why-1-light.svg" width="268" alt="A sales page that answers. Typos and all, in 7 languages. It needs no AI, and no chat costs you anything."></picture></a> <a href="https://zaimzamzuri.my/venturi/#why-ads"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/why-2-dark.svg"><img src=".github/readme/why-2-light.svg" width="268" alt="Every sale reaches your ads. Sent from your server too, past ad blockers, and counted once."></picture></a> <a href="https://zaimzamzuri.my/venturi/#why-back"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/why-3-dark.svg"><img src=".github/readme/why-3-light.svg" width="268" alt="Buyers who stopped come back. They get an email with their saved order, ready to pay."></picture></a></p>
<!-- /why -->

```sh
git clone https://github.com/zaimzamzuri/venturi.git
```

<sub>Or download <a href="https://github.com/zaimzamzuri/venturi/releases/latest/download/venturi.zip">venturi.zip</a>. Then point your web root at <code>public/</code> and open the site in a browser: the installer does the rest. Details under <a href="#install">Install</a>, with steps for <a href="#on-cpanel-hosting">cPanel hosting</a>.</sub>

<br>

<picture><source media="(prefers-color-scheme: dark)" srcset="https://zaimzamzuri.my/venturi/img/flow-dark.webp"><img src="https://zaimzamzuri.my/venturi/img/flow-light.webp" alt="Studio's flow map for a funnel: the sales page, the order form, an upsell and a downsell side by side, with a stream behind them as wide as the visitors who reach each page, and each page's visitors and sales."></picture>

<p align="center"><sub>Studio's flow map: every page of a funnel, with a stream as wide as the visitors who reach it, so you see where people drop off.</sub></p>

<br>

<picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/band-01-dark.svg"><img src=".github/readme/band-01-light.svg" width="830" alt="Section 1 of 7: Why Venturi"></picture>

## Why Venturi

For people who sell with ads: online sellers, marketers running Facebook, TikTok and Google ads, and agencies that run shops for their clients.

- **Your ad money lands on a page that's already built.** When you publish, Venturi writes each page as a ready file. A visit reads that file: no database, no session, nothing to wait for. Pages stay fast when an ad sends a crowd.
- **Every lead and sale reaches your ads, past ad blockers too.** Switch on Meta or TikTok and each lead and sale is also sent from your server, with the same event id as the browser's, so iPhones and ad blockers don't hide it and it counts once. Google Analytics and Google Ads get them from the page, each order counted once.
- **Win back the buyers who didn't pay.** Someone who filled in the order form but stopped at the payment page gets a friendly email with a button to their saved order, ready to pay, and a discount code if you want one: the link applies it. Buyers who left only a phone number wait in a list with a WhatsApp button, the message typed in.
- **Fewer parcels that come back.** Cash-on-delivery buyers confirm or cancel their order from a link before you ship. Numbers with parcels sent back before show a warning, and numbers you block, or with too many refusals, are asked to pay another way.
- **See which ads pay.** Import what each campaign spent, or have Meta and TikTok send it every night, and each campaign shows the sales its ads brought, its ROAS and cost per order, and Paying or Losing against your break-even ROAS. Orders find their campaign by its ID, so renaming a campaign doesn't break the numbers.
- **Ship without copying addresses.** Switch on Couriers and book EasyParcel or Delyva from the order, at your own account's prices, or tick many orders at once. The order is marked sent with its tracking number, the buyer follows the parcel on a page in your look, and cash on delivery is marked paid when it's delivered.
- **Tax and invoices done for you.** Charge SST, VAT or GST, and give every paid order a numbered invoice the buyer opens as a page or a PDF. In Malaysia, send e-invoices to LHDN MyInvois, the monthly consolidated one included.
- **More from every buyer.** An order bump on the order form, one-click upsells and downsells after it, and discount codes. With Stripe, CHIP, Paystack and Flutterwave, a buyer who paid by card says yes to an upsell without typing the card again.
- **Get paid every month, not once.** Sell memberships, coaching, courses paid monthly, payment plans and subscription boxes, with free days or an intro price if you like. A card saved with Stripe, CHIP, Paystack or Flutterwave is charged on the day; FPX, e-wallets and bank transfers get an email with a link to pay. Late payments are chased for you, and each buyer has a page to pay, cancel or change their mind.
- **Members-only pages, no password to forget.** Lock any page to the buyers of the products you choose, and release a course week by week. Buyers sign in with a link sent to their email.
- **Sell the way your buyers pay.** Stripe, PayPal, CHIP, Bayarcash, Billplz, ToyyibPay, senangPay, Mollie, Razorpay, Xendit, Paystack, Flutterwave, Mercado Pago and Square are built in, plus cash on delivery and bank transfer. With Stripe, buyers pay on Stripe's page or with card fields right on your order form, whichever you pick. Missing one? Add it as a zip that an AI can write from the built-in guide.
- **Let others sell for you.** Switch on Affiliates and each affiliate gets their own link and a private page with their clicks, sales and money. A commission waits until the order is paid and your return time is over, so refunds and returned parcels earn nothing.
- **Know when a split test is really won.** Each version shows how sure you can be that it beats the original, and Studio says in one sentence when to pick a winner, when to wait, and about how many more visitors it takes.
- **Nothing to pay per funnel, contact or store.** Venturi is free software. Run several stores from one install, each on its own domain or under a folder of your site.
- **Every word, block and colour is yours.** Reword any text a buyer reads, per store. Pages in 7 languages. Your own HTML, CSS and tracking code for a store or for one page, and your own CSS classes on any block.
- **No surprises with money.** A payment counts only when the payment service confirms exactly the amount and currency of that order, and a sale counts once, however many times the service confirms it.
- **Your data stays with you.** Pages, orders and contacts are files and rows on your server. Venturi doesn't call home: it only talks to the payment services and modules you switch on.
- **Backups that leave the server.** Back up the shop daily, sealed with a passphrase only you know, to Amazon S3, Cloudflare R2, Backblaze B2 or your own SFTP server. Restoring asks twice and can be undone, and a sealed copy moves the shop to a new server with its payment keys still working.

<br>

<picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/band-02-dark.svg"><img src=".github/readme/band-02-light.svg" width="830" alt="Section 2 of 7: Fast and light"></picture>

## Fast, and light on your server

A published page is a file Venturi wrote once, when you pressed Publish. Every visitor after that gets the file.

<p><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/numbers-dark.svg"><img src=".github/readme/numbers-light.svg" width="830" alt="Measured on a test box (Debian 13 on a Ryzen 7 5700X3D, PHP 8.4, MariaDB 11.8). 0.57 ms to answer a published page, median time to first byte on nginx. 0 database queries per visit: 1,000 visits caused 0 queries. 2 MB of memory for one visit, and 2 PHP files loaded. 123 KB for a first visit to the demo sales page, about 33 KB with the System font. 1.40 s largest paint on a phone in the lab, Slow 4G and a 4x slower CPU. 1182 automated checks, whole sales from start to finish."></picture></p>

- A published sales page answers in **0.57 ms** (median time to first byte on nginx and PHP-FPM; 0.66 ms on Apache, 0.80 ms on OpenLiteSpeed; the order form 0.51 ms).
- **0 database queries** per visit: 1,000 visits to the sales page caused none. Each visit loads **2 PHP files** in **2 MB** of memory.
- A first visit to the demo sales page is about **123 KB** in 4 requests: the page (12.4 KB) and the script (11.5 KB), both gzipped, a 9 KB picture and the 90 KB Archivo font. Pick the System font and it's about **33 KB**.
- In a Chrome lab test on a phone (Slow 4G, 4x slower CPU), the largest paint lands at **1.40 s** and layout shift is **0.00**. Lighthouse gives the sales page **100** for accessibility, best practices and SEO.
- Every page after the ad is just as quick: the upsell answers in **0.51 ms**, and the thank-you page, which is built for each order, in **7.2 ms**. On the same slow phone they show in **1.02 s** and **0.96 s**.
- Venturi is about **3.4 MB** of code (1.1 MB as tar.gz, 1.3 MB as a zip) and 30 database tables, plus 11 for the built-in modules that stay empty until you use them. It needs PHP, MySQL and a cron line: no Node, no Redis, no queue server, no build step, so ordinary shared hosting will do.

<details>
<summary>How we measured</summary>

<br>

| What | Result | How |
|:---|:---|:---|
| Published sales page, time to first byte | 0.57 ms (median) | nginx and PHP-FPM, 500 requests over the loopback |
| The same page on Apache | 0.66 ms | Apache and PHP-FPM, same test |
| The same page on OpenLiteSpeed | 0.80 ms | OpenLiteSpeed 1.9.5 and LiteSpeed's PHP 8.4 (persistent connection off), same test |
| The same page over HTTPS | 0.77 ms once connected (0.73 ms over plain HTTP in the same run); about 2 ms on a new connection | OpenLiteSpeed, HTTP/2, TLS 1.3: making the secure connection takes about 1.2 ms, once per visitor |
| Order form, time to first byte | 0.51 ms | nginx and PHP-FPM |
| Upsell page, time to first byte | 0.51 ms | nginx and PHP-FPM, measured 5 December with Venturi 0.8.2 |
| Thank-you page, time to first byte | 7.2 ms | built for each order: PHP runs and reads the order (12.6 ms in 0.8.1) |
| Database queries per visit | 0 | the database's own query counter, around 1,000 visits |
| PHP files and memory per visit | 2 files, 2 MB | PHP's own counters (2 MB is its smallest step) |
| Building a page, once per Publish | 1.49 ms sales page, 2.58 ms order form | 3 and 6 database queries |
| First visit, demo sales page | about 123 KB, 4 requests | bytes sent; about 33 KB with the System font (Venturi 0.12.0) |
| Largest paint, layout shift | 1.40 s, 0.00 | Chrome, phone 412 px wide, Slow 4G, 4x slower CPU (Venturi 0.12.0) |
| The rest of the journey | order form 1.16 s and 0.01, upsell 1.02 s and 0.00, thank-you page 0.96 s and 0.00 | the same phone for each page (the last two with Venturi 0.8.2) |
| Lighthouse (mobile), sales page | 100, 100, 100 | accessibility, best practices, SEO |

Measured on 4 December 2026 (OpenLiteSpeed and HTTPS on 5 December; sizes and the phone again on 22 December) on a test box: Debian 13 (WSL) on an AMD Ryzen 7 5700X3D, PHP 8.4, MariaDB 11.8. Your server will give other numbers. What stays the same: a visit to a published page reads a file and does no database work.

</details>

<br>

<picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/band-03-dark.svg"><img src=".github/readme/band-03-light.svg" width="830" alt="Section 3 of 7: Side by side"></picture>

## Side by side

### Next to a stock WordPress + WooCommerce shop

<p><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/versus-dark.svg"><img src=".github/readme/versus-light.svg" width="830" alt="Same server, same product: a stock WordPress 7.1.5 and WooCommerce 11.3.1 shop with no cache plugin next to Venturi. Answer time for the page your ad opens: WordPress 122 ms, Venturi 0.6 ms. Answer time for the checkout with a cart: 98 ms against 0.6 ms. Visitors answered per second, 10 at once: 33 against 6,126. Database queries per visit: 100 against 0. Checkout download on a phone: 980 KB against 120 KB. Checkout main content on a slow phone: 10.4 s against 1.2 s. With a page cache the WordPress product page answers in 0.25 ms; its checkout stays at 98 ms."></picture></p>

WordPress 7.1.5 with WooCommerce 11.3.1 and the default theme, on the same test box as Venturi, with the same product and picture, measured the same way. No cache plugin, as it comes. [Method and every number](docs/BENCHMARK.md).

| | Venturi | WordPress + WooCommerce |
|:---|---:|---:|
| The page your ad opens: time to answer | **0.6 ms** | 122 ms |
| The checkout, with a cart: time to answer | **0.6 ms** | 98 ms |
| Visitors answered per second, 10 at once | **6,126** | 33 |
| Database queries per visit | **0** | 100 |
| Memory per visit | **0.38 MB** | 13 MB |
| Checkout on a phone, first visit | **4 files, 120 KB** | 74 files, 980 KB |
| Checkout's main content on a slow phone | **1.2 s** | 10.4 s |
| Download | **1.3 MB** | 49.5 MB |

> [!NOTE]
> With a page cache, WordPress's product page answers in 0.25 ms, a little faster than Venturi's. A cache can't serve the checkout, which is different for every cart (still 98 ms), and the buyer's phone still downloads the same files (main content at 5.69 s). Lab numbers on one machine with one product.

### Next to the rest of the web

<p><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/compare-dark.svg"><img src=".github/readme/compare-light.svg" width="830" alt="A first visit, side by side: the median mobile home page in the HTTP Archive Web Almanac 2025 against the Venturi demo sales page. Page weight 2,559 KB against about 123 KB. Requests 72 against 4. JavaScript 632 KB against 11.5 KB. Each row has its own scale."></picture></p>

- The median mobile home page weighs **2,559 KB** in **72 requests**, with **632 KB** of JavaScript ([Web Almanac 2025, Page Weight](https://almanac.httparchive.org/en/2025/page-weight)). Venturi's demo sales page: about **123 KB** in **4** requests, with **11.5 KB** of script.
- Google counts a page as good when the largest paint lands within 2.5 s, a tap gets an answer within 200 ms and layout shift stays at 0.1 or less. In 2025 only **48%** of mobile websites passed all three ([Web Almanac 2025, Performance](https://almanac.httparchive.org/en/2025/performance)). Among online stores, **35%** of WooCommerce stores and **76%** of Shopify stores passed ([Web Almanac 2025, Ecommerce, Figure 13.11](https://almanac.httparchive.org/en/2025/ecommerce)). Venturi's demo sales page: largest paint **1.40 s**, layout shift **0.00**.

> [!NOTE]
> The Almanac's Core Web Vitals come from real visitors (field data), and its page weights from millions of home pages crawled in July 2025. Venturi's figures are lab measurements of one demo page on a test box. They show the size of the gap, not a promise for every page you build.

| | A hosted funnel platform | Venturi |
|:---|:---|:---|
| Where your pages, orders and contacts live | On the platform's servers | On your server, as files and database rows |
| When you stop paying | The plan ends | Nothing to stop: it's free software you run |
| Each extra funnel, contact or store | Whatever the plan allows | Free |
| The code | The platform's | Yours to read and change ([AGPL-3.0](LICENSE)) |

<br>

<picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/band-04-dark.svg"><img src=".github/readme/band-04-light.svg" width="830" alt="Section 4 of 7: What you get"></picture>

## What you get

Everything comes in the one download. Nothing to buy, no add-on to unlock.

- **Studio**, where you run it all: flows, pages, products, orders, contacts, payments, modules and settings, light or dark, on a computer or a phone.
- **7 flow templates** (sales page and checkout, chat sales page, checkout with upsells, one-page order form, lead magnet, event sign-up, or start empty) and a visual editor with **19 blocks**.
- **A chat sales page**: the offer as a chat, full screen on a phone. Buyers tap or type a question and get your answer at once, typos and all, in 7 languages, with no AI and nothing to pay per chat. What it can't answer comes to Studio, where one step teaches it. [Try it in the demo](https://zaimzamzuri.my/venturi/demo/).
- **AI answers on your own key**: Claude, OpenAI, Gemini, OpenRouter, DeepSeek, Groq, Mistral or a model on your own server answers what your own answers don't cover, from your pages and notes. Prices only ever come from your products, a reply naming an amount your shop doesn't state is held back, and daily limits and a spend cap protect your key.
- **17 payment methods**: 14 online payment services, cash on delivery, bank transfer and a test method.
- **14 modules**: AI answers, couriers, invoices, ad spend and ROAS, unfinished order reminders, affiliates, backups, Meta, TikTok and Google tracking, a WhatsApp chat button, discount codes, webhooks and a developer API.
- **Subscriptions and memberships**: every day, week, month or year, payment plans, free days or an intro price, renewals charged on the day or paid by an emailed link, members-only pages that open day by day, and a page for each buyer to pay, cancel or resume.
- **Tax on orders**: one store rate, a rate per product, prices with tax included or added, for SST, VAT or GST.
- **7 buyer languages**: English, Malay, Indonesian, Spanish, Portuguese, French and German, with every word yours to reword per store.
- **Your look**: 7 accent colours or your own, 6 page backgrounds or your own light colour, 4 fonts, 3 heading widths, 4 corner styles, 4 section styles, and dark pages.
- **Split tests** of up to 4 versions of any page, with visitors, sales, sales per visitor and how sure you can be of the winner.
- **Cash on delivery that protects you**: buyers confirm before you ship, returned parcels are tracked, risky numbers are flagged or blocked.
- **Two-step sign-in** for everyone on your team, with recovery codes, and a switch to make it required.
- **Guides an AI can follow** to write a payment method or a module, a command line, and **1182** automated checks.

<table>
<tr>
<td width="50%" align="center" valign="top"><img src="https://zaimzamzuri.my/venturi/img/sales-phone.webp" width="300" alt="The Venturi demo sales page on a phone."><br><sub>A sales page on a phone: built from blocks, published as a ready file.</sub></td>
<td width="50%" align="center" valign="top"><img src="https://zaimzamzuri.my/venturi/img/checkout-phone.webp" width="300" alt="The Venturi order form on a phone."><br><sub>The order form: the fields you choose, an order bump and the ways your buyers pay.</sub></td>
</tr>
</table>

<picture><source media="(prefers-color-scheme: dark)" srcset="https://zaimzamzuri.my/venturi/img/editor-dark.webp"><img src="https://zaimzamzuri.my/venturi/img/editor-light.webp" alt="Venturi's page editor in Studio, with a live preview of the page drawn by the same code that publishes it."></picture>

<p align="center"><sub>The page editor: click any part of the preview to change it. The preview is drawn by the same code that publishes the page.</sub></p>

<table>
<tr>
<td width="50%" valign="top"><picture><source media="(prefers-color-scheme: dark)" srcset="https://zaimzamzuri.my/venturi/img/studio-dark.webp"><img src="https://zaimzamzuri.my/venturi/img/studio-light.webp" alt="Studio's Today page: sales, orders, visitors and conversion, compared with the period before."></picture><br><sub>Today: sales, orders, visitors and conversion, against the period before.</sub></td>
<td width="50%" valign="top"><picture><source media="(prefers-color-scheme: dark)" srcset="https://zaimzamzuri.my/venturi/img/payments-dark.webp"><img src="https://zaimzamzuri.my/venturi/img/payments-light.webp" alt="Studio's Payments page: the payment methods built in, each switched on or off."></picture><br><sub>Payments: switch on the methods your buyers use, or add your own.</sub></td>
</tr>
</table>

<br>

<picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/band-05-dark.svg"><img src=".github/readme/band-05-light.svg" width="830" alt="Section 5 of 7: Set up in minutes"></picture>

## Set up in minutes

<p><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/setup-dark.svg"><img src=".github/readme/setup-light.svg" width="830" alt="Set up in minutes, with no build step and nothing else to install. 1. Upload Venturi: the folder, or a git clone, to any PHP and MySQL host. 2. Open it in a browser: the installer checks the server first. 3. Answer the installer: database, your first store and your account. 4. Add one cron line: it sends emails, ad events and webhooks. Done."></picture></p>

1. **Upload Venturi** to a host with PHP 8.3 or newer and MySQL or MariaDB: [venturi.zip](https://github.com/zaimzamzuri/venturi/releases/latest/download/venturi.zip) through your hosting panel's file manager, or `git clone` it there.
2. **Open your site in a browser.** The installer checks the server first.
3. **Answer the installer**: the database, your first store (name, currency, country, time zone) and your account. It writes `config.php` for you.
4. **Add one cron line.** It sends emails, ad events and webhooks in the background:

   ```
   * * * * * php /path/to/venturi/venturi worker
   ```

Then pick a template, change the words and press Publish. The full steps, with web server settings, are under [Install](#install).

**Or in one click.** On your own server, [Project OWN (Open Web Node)](https://zaimzamzuri.my/project-own/), a free server panel, installs Venturi as a one-click app with its background jobs running. On a Windows PC, [OWN DevKit](https://zaimzamzuri.my/own-devkit/) makes a new Venturi shop from its template, to try it or build your pages before you go live. Both are free and open source: see [In one click](#in-one-click).

<br>

<picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/band-06-dark.svg"><img src=".github/readme/band-06-light.svg" width="830" alt="Section 6 of 7: Every feature"></picture>

## Every feature

**481 features in 30 groups**, read from the code. Open any group. [docs/FEATURES.md](docs/FEATURES.md) has the same list, with the file behind each line.

<details>
<summary><b>Funnels and flows</b> · 16</summary>

- **Start from a template.** Pick one of 7 ready flows (sales page and checkout, chat sales page, checkout with upsells, one-page order form, lead magnet, event sign-up or start empty) and get the pages already in order.
- **Eight kinds of page.** Mix landing pages, sales pages, lead forms, checkouts, upsells, downsells, thank-you pages and plain pages in any order you like.
- **Example copy on every new page.** New pages arrive with headings, benefits, reviews, a price box and questions written for that kind of page, so you edit instead of facing a blank screen.
- **Flow map.** See all your pages as small pictures in one row, with how many visitors reached each one and how many dropped off in between.
- **Smart paths after yes and no.** A buyer who says yes to an upsell skips the downsell meant for a no, and you can choose exactly where yes, no and every Next button lead.
- **Publish with a safety check.** Publishing warns you about an order form with no product, an upsell with no product, or example text you forgot to replace.
- **Pause a flow.** Paused pages show a friendly "short break" page in your store's look and tell search engines to come back later.
- **Duplicate a flow.** Copy a whole flow as a draft, with the links between its pages pointing at the new copies.
- **Delete without losing sales.** Removing a flow keeps every order it brought in.
- **Live flows stay current.** Changing a step's settings on a live flow publishes it again on its own, so buyers always get the latest version.
- **Reorder steps.** Move any step left or right in the flow.
- **Unpublished edits reminder.** A flow tells you when a page has changes that are not live yet.
- **Your own page addresses.** Set the address of each page, with a warning that old links stop working if you change it later.
- **Quick page actions.** Open the live page, copy its address, preview it, move it or remove it from one menu.
- **Choose your home page.** Pick which page opens at your store's main address.
- **Branded not-found page.** A mistyped address shows a not-found page in your store's look instead of a bare error.

</details>

<details>
<summary><b>Page editor and blocks</b> · 26</summary>

- **See what buyers see.** The editor preview is drawn by the same code that publishes the page, so what you see is what goes live.
- **Phone and computer preview.** Switch the preview between phone size and computer size with one click.
- **Autosave.** Your changes save on their own a moment after you stop, try again if the connection drops, and you are warned before leaving with unsaved work.
- **Undo and redo.** Step back through up to 120 changes with Ctrl+Z and Ctrl+Shift+Z, and save at any time with Ctrl+S.
- **Click to edit.** Click any part of the preview to open its settings.
- **Drag to reorder.** Drag blocks into a new order, or move, copy and delete them, with a check before you remove an order form, yes/no buttons or a sign-up form.
- **Blocks that fit the page.** The block list only offers blocks that work on the kind of page you are editing, so an order form never ends up on an upsell by mistake.
- **19 ready blocks.** Build pages from 19 block types, from headlines and reviews to order forms, countdowns and a chat.
- **Hero.** Open the page with a big headline, a short line, a button and a picture, centered or side by side.
- **Text and Picture and text.** Tell your story in plain paragraphs, or next to a picture.
- **Picture.** Show a picture as wide as the text, wider, or edge to edge, with alt text that is read aloud for people who can't see it.
- **Video.** Paste a YouTube or Vimeo link and the page shows a cover picture first, loading the player only when someone presses play.
- **Benefits.** List what the buyer gets as a checklist or as cards.
- **Reviews.** Show customer reviews with stars, a photo, a name and a detail line.
- **Guarantee.** Add a guarantee box that takes away the fear of buying.
- **Questions.** Answer common questions in a tidy list before buyers have to ask.
- **Price box.** Show the product's current price, the old price crossed out and a "Save X%" line, always in step with the product.
- **Button.** Send people to the next step, any page of the flow, a section of the page, a web address, an email, a phone call or a WhatsApp chat.
- **Countdown.** Add urgency with a timer that runs from each visitor's first view or to a set date in your time zone, and pin it to the top of the page if you like.
- **Space.** Add breathing room between sections.
- **Order form, sign-up form, yes/no buttons and order details.** Each page kind gets the block it needs: the order form on checkouts, the sign-up form on lead, landing and sales pages, yes and no buttons on upsells, and the order summary on thank-you pages.
- **Section colours.** Give each block a plain, soft, accent or dark background to break the page into clear sections.
- **Easy text styling.** Make words bold, italic or highlighted, add lists and links from a small toolbar.
- **Link picker.** Point a link at a page in the flow, a section on the page or any web address without typing addresses by hand.
- **Picture library.** Upload JPG, PNG, WebP or GIF pictures once and reuse them, or drop a picture straight onto a field.
- **Lists you can rearrange.** Add, move and remove items in reviews, benefits and questions.

</details>

<details>
<summary><b>Chat sales page</b> · 21</summary>

- **The offer as a chat.** The Chat block turns a sales page into a conversation: your first messages, the product card with its price and an Order button, and questions to tap.
- **Full screen on a phone.** Shown as the whole page, the chat fills a phone like a messaging app, keeps the typing box above the keyboard, and sits in a window in the middle on a computer. Or show it as a box among your other blocks.
- **The whole page one tap away.** Buyers who want to read can open the full sales page and come back to the chat with a floating button, and search engines read every block either way.
- **Instant answers, no AI.** The answers travel with the page and are matched in the buyer's browser, so they come at once, work on a slow connection and cost nothing per chat.
- **Understands how buyers type.** Capital letters, accents, typos, word endings, the start of a word and stretched letters ("helloooo") all find the right answer, and so do Malay and Indonesian endings like "harganya".
- **Rare words count more.** A word only one answer uses decides more than a word many answers share, and a phrase you list, like "cash on delivery", is matched as a whole.
- **Words that mean the same.** List groups of words, one group per line, and any word in a group finds the answers that use another.
- **"Did you mean" buttons.** When two answers fit about as well, the chat asks with buttons instead of guessing, and buyers can type 1, 2 or 3 to pick one.
- **Starter answers in your language.** A new chat comes with answers for the questions buyers ask most: the price, delivery, ways to pay, returns and "can I trust you?", in the store's language.
- **Answers that fill themselves in.** {price}, {was}, {product}, {store} and {pay} are filled in from the product and your payment methods, so prices and ways to pay are never out of date.
- **Nothing half-written goes live.** An answer with a [part to fill in] stays off the live page, and the editor preview tells you how many are left.
- **Buttons under answers.** Any answer can end with a button: to the order form, another page, a section of the page or a web address.
- **Not for these words.** Keep an answer from showing when certain words are in the question, like "free" for a price answer.
- **Hand-off to a person.** When the chat can't answer three times in a row, or a buyer asks for a person in any of the 7 languages, it offers WhatsApp or email with their question already typed in.
- **Chat questions in Studio.** What buyers asked that no answer fitted, and who asked for a person, lands in Studio, most asked first.
- **Teach it in one step.** Add a question's words to an answer or write a new one from that list, and a live page answers with it at once.
- **Questions kept without contact details.** Email addresses and phone numbers in a question are blanked out before it is saved, repeats are counted instead of stored again, and each visitor can send only so many.
- **Ad events from the chat.** Meta, TikTok and Google get an event when a chat starts, when it answers and when a buyer opens WhatsApp or email from it, never what was typed.
- **Made for every buyer.** Screen readers announce each new message, every choice is a real button, the keyboard works throughout, and the motion stops for people who ask for less.
- **Every word is yours.** The name, picture, status line, first messages, answers, button texts, the text in the empty box, the small print and the message when nothing fits are all set in the block, and the chat's own phrases can be reworded per store.
- **Chat sales page template.** Start a flow that opens with the chat, followed by the full sales page, an order form and a thank-you page.

</details>

<details>
<summary><b>AI answers</b> · 23</summary>

- **Answers for what your own answers don't cover.** Turn on AI answers and, when none of your chat's answers fits, the chat writes one from your shop's own words. Your answers always go first, instant and free.
- **Your own key, the service you like.** Claude, OpenAI, Gemini, OpenRouter, DeepSeek, Groq, Mistral, any OpenAI-compatible service, or a model on your own server with Ollama or LM Studio. You pay the service for what it writes; Venturi takes nothing.
- **Pick the model from a list.** Save your key and the Model field lists the models it can use, read from the service itself, with the suggested one first and room to type any other.
- **Reads your shop, not the internet.** Its only sources are your live pages, your chat's answers and the notes you add (delivery, returns, sizes, care). When they don't say, it says it has no answer and offers the way to a person.
- **Prices only from your products.** The AI writes {price} and Venturi fills in the product's price. A reply naming an amount or a percentage your shop doesn't state is held back, and the buyer is pointed to the order form and to you instead.
- **It can only talk.** The AI has no tools: it can't change an order, give a discount or promise a deal, and links in its answers only go to your own site or WhatsApp.
- **Not fooled by tricks.** What buyers type and what the pages say is read as information, never as orders, so "ignore your rules" gets nowhere.
- **Short shops sent whole.** When your pages and notes are short, everything goes with each question, so nothing is missed, and services that cache the start of a request charge less for it on later questions.
- **Long shops searched.** Past the size you pick, only the passages that fit each question go, found by their words, with rare words counting more.
- **Search by meaning, if you want it.** Add embeddings from OpenAI, Voyage, Gemini, Ollama or another service, and "can I give it as a present?" finds the passage about gift wrapping, in any language. Each passage is turned into numbers once and kept in your own database.
- **Replies in the buyer's language.** It answers in the language the buyer writes in, in short, medium or long answers, and in the tone you describe, which can't override the rules on prices and promises.
- **Remembers the chat.** Follow-up questions go with the last few messages, and in a long shop the question before helps find the passages, so "and to Sabah?" can follow a question about delivery.
- **No words put in its mouth.** Only the real chat counts as the chat so far: your answers are read from your own page, and the AI's earlier replies carry a seal from your server, so a made-up "earlier reply" sent to the chat is dropped before the AI sees it.
- **Your key kept safe.** The key stays sealed on your server and never reaches a page; questions come only from your own pages, oversized requests are refused, and each visitor gets only so many a minute and a day, with a phone line that has many IPv6 addresses counted as one visitor.
- **Daily limits and a spend cap.** Cap the AI answers a day for the store, and set a daily spend limit from the prices you type. Past a limit, buyers are offered WhatsApp or email, your own answers keep working, and you get one email that day saying which limit was reached.
- **Order forms never wait.** Only so many answers are written at the same time, so a crowd asking questions can't slow the checkout.
- **Repeat questions free.** The same first question on the same page is answered again for a day without asking the service.
- **Says it's AI.** Each AI answer is marked "Answered by AI", and a line under the chat, in your words, says some answers are written by AI, as the law in the EU and some US states asks.
- **Contact details stay out.** Email addresses and phone numbers in a question are blanked out before it goes to the AI service, and the module's page says what each service does with what it's sent.
- **Try it before buyers do.** Ask a question in Studio and see the answer, how long it took, the tokens, the estimated cost and every passage it read.
- **Check it, then keep it.** What the AI answered lands in Chat questions. Keep a good answer as a fixed one in one step, with {price} still in it, and the next buyer gets it at once, for free.
- **Use and problems at a glance.** A table of answers, held-back replies, failures, requests a limit turned away, tokens and estimated spend for each day, and the latest problems with their reason.
- **On or off for each chat.** Each Chat block can use AI answers when no answer fits, or never.

</details>

<details>
<summary><b>Look and branding</b> · 12</summary>

- **Accent colour.** Pick one of 7 ready colours or your own, and buttons, marks and highlights follow it.
- **Page background.** Choose one of 6 soft backgrounds or your own colour.
- **Fonts.** Choose from 4 font styles for your pages.
- **Heading width.** Show headlines and prices at normal width, narrow so a long headline fits a phone, or wide.
- **Corners.** Make buttons and boxes square, soft, round or pill shaped.
- **Dark pages.** Switch a store's pages to a dark look with one toggle.
- **Always readable.** Text, button and highlight colours are picked for you so they stay easy to read on any colour you choose.
- **No unreadable backgrounds.** A page background too dark for dark text is refused, so a page never becomes hard to read by accident.
- **Your logo everywhere.** Your logo shows in the browser tab and at the top of your emails.
- **Page footer.** Every page ends with your store name, the year, your own footer text and links to your Terms, Privacy, Refunds and Contact pages.
- **Nice link previews.** Set a share title, description and picture for each page, so links look good when shared in chats and social posts.
- **Coloured phone browser bar.** Phones tint their browser bar with your accent colour.

</details>

<details>
<summary><b>Checkout</b> · 24</summary>

- **One-page order form.** Product choice, buyer details, address, add-on offer, discount code, payment and a live total sit together in one short form.
- **Let buyers choose.** Offer several products on one form, such as sizes, bundles or 1 or 3 bottles, each with a picture and its saving.
- **Ask only what you need.** Make phone and email required, optional or hidden, and ask for an address always, never or only when something must be shipped.
- **Address only when needed.** The address fields appear only when the buyer picks something that ships.
- **Every country.** Buyers pick their country from a list of 256 countries and regions.
- **Live total.** Subtotal, delivery, discount and total update as the buyer changes their choice.
- **Prices checked on your server.** The final price is always worked out on your server, never trusted from the buyer's browser.
- **No surprise totals.** If a price changed while the buyer had the order form open, they see the new total before they pay, on the form or on the payment service's page.
- **Sold-out protection.** A product that runs out of stock can't be ordered.
- **Free orders go straight through.** An order that comes to zero is confirmed at once, with no payment step.
- **Nothing to retype.** If a payment fails, the form keeps what the buyer typed so they can try again quickly.
- **A declined card stays on the page.** When the card fields are on your order form, the reason shows right there in the buyer's language, and they try again on the same order.
- **Clear mistakes.** Wrong or missing fields are highlighted, the page scrolls to them, and each says what to fix ("Enter a valid email.") in the buyer's language.
- **No double orders.** A second click on the order button is ignored while the first one is on its way.
- **No second charge after a dropped line.** If the card was charged but the buyer's connection dropped before their page heard, pressing the button again takes them to the next page instead of charging again.
- **Payment methods per form.** Choose which payment methods each order form offers.
- **Reassuring secure note.** The form tells buyers that checkout is secure and their details are encrypted.
- **Payment check page.** While a payment is being confirmed, buyers see a page in your colours that checks every 3 seconds and explains a slow bank after about a minute and a half.
- **Thank-you page with the order.** Buyers see their order, its status, how to pay if they still need to, and their download buttons.
- **Finish later, from a link.** A buyer who filled in the form but didn't pay gets a link to their saved order: their items, the ways to pay and one button, nothing to type again.
- **A code in the link, applied for them.** A discount code sent in a reminder link is already taken off when the buyer opens it, and the link only works for that order and that code.
- **Cash on delivery not offered to risky numbers.** Numbers on your blocked list, or with too many parcels refused or sent back, are asked to pay another way.
- **Works on fussy phones.** The thank-you link carries the order with it, because some phones lose cookies on the way back from a payment page.
- **Many currencies.** Prices show correctly in 47 currencies, each with its own number of decimals, like none for yen and three for dinar.

</details>

<details>
<summary><b>Order bumps, upsells and downsells</b> · 9</summary>

- **Order bump.** Add a tick-box offer to the order form with its own wording and picture, like "Yes, add this for RM 19".
- **One-click upsells.** With payment methods that support it, buyers say yes to an upsell and pay with the card they just used, without typing it again.
- **Bank checks handled.** If the buyer's bank asks for an extra check on an upsell, they are sent to confirm it and come back.
- **Upsells with any method.** When a payment method has no one-click option, the upsell takes a quick second payment instead.
- **Upsells on cash orders.** For cash on delivery and bank transfer orders, a yes simply adds the item to the same order.
- **Downsells.** Offer something smaller to buyers who said no to the upsell.
- **Never charged twice.** An upsell can't be taken twice on the same order, even if the buyer presses again.
- **One receipt with everything.** When upsells follow the order form, the receipt waits about 4 minutes so it includes what the buyer added.
- **See what sold where.** Each order marks which items were the bump, the upsell or the downsell.

</details>

<details>
<summary><b>Payment methods</b> · 33</summary>

- **17 payment methods built in.** Take payments through 14 online payment services, cash on delivery, bank transfer and a test method, all included.
- **Stripe.** Buyers pay by card or any method you turn on in Stripe, on Stripe's own page or right on your order form, with one-click upsells for card payments and refunds from Studio.
- **Card fields on your order form.** Pick *Right on your order form* and Stripe's fields sit inside your form, in your page's colours, font and language, with Apple Pay, Google Pay and Link where the buyer's device has them. Card numbers go straight to Stripe, never to your server.
- **Set up when you save.** Venturi checks that Stripe's two keys belong together, tells Stripe your shop's address so Apple Pay, Google Pay and Link can show, and adds the payment events to your webhook.
- **Always a way to pay.** If the card fields can't load in a buyer's browser, the order goes on to Stripe's page with everything they typed.
- **Compare the two.** Each order form can keep the service's page while the others show the card fields, so a split test tells you which sells more.
- **Choose Stripe's ways to pay.** Untick any of 41 ways (card, Apple Pay, Google Pay, Link, FPX, GrabPay, PayPal, Klarna, Pix, UPI and more) to stop offering it. Apple Pay and Google Pay go through a payment method configuration Venturi copies from your Stripe Dashboard when you save.
- **The order form names the ways that are on.** With four or fewer left on, the order form says "Card or FPX" in the store's language, unless you wrote your own name.
- **PayPal.** Buyers pay with their PayPal account in 25 currencies, and you can refund from Studio.
- **CHIP.** Malaysian buyers pay in ringgit with FPX online banking, a card or an e-wallet, with one-click upsells and refunds.
- **Bayarcash.** Malaysian buyers pay in ringgit by FPX or a channel you pick, such as DuitNow, cards, e-wallets or pay later, from RM 1 to RM 30,000 per payment.
- **Billplz.** Malaysian buyers pay a bill on Billplz's secure page with FPX online banking, or the cards and e-wallets on your collection, and the order counts as paid only when Billplz's signed notice arrives.
- **ToyyibPay.** Malaysian buyers pay with FPX online banking or a card, you choose who pays the FPX fee, and every payment is checked with ToyyibPay itself before the order counts.
- **senangPay.** Malaysian buyers pay by FPX, card or e-wallet, each payment address is signed so its amount can't be changed, and Studio shows the one return address to paste into senangPay.
- **Mollie.** Buyers pay with the methods you switch on in Mollie, in 29 currencies, with refunds from Studio.
- **Razorpay.** Buyers pay by UPI, card, netbanking or wallet in 113 currencies, with refunds from Studio.
- **Xendit.** Buyers in Indonesia, the Philippines, Thailand, Vietnam and Malaysia pay by card, bank transfer, e-wallet or QR in their own currency.
- **Paystack.** Buyers pay by card, bank transfer, USSD or mobile money in NGN, GHS, KES, ZAR, USD or XOF, with one-click upsells and refunds.
- **Flutterwave.** Buyers pay by card, mobile money or bank transfer in 18 currencies, with one-click upsells and refunds.
- **Mercado Pago.** Buyers in Argentina, Brazil, Chile, Colombia, Mexico, Peru and Uruguay pay with a card, their Mercado Pago account or local methods, with refunds from Studio.
- **Square.** Buyers pay by card or wallet on Square's page in USD, CAD, GBP, EUR, AUD or JPY, with refunds from Studio.
- **Cash on delivery.** Buyers pay the courier when the parcel arrives, and you mark the order paid when the money comes in.
- **Bank transfer.** Buyers see your bank details, or a DuitNow, PIX, UPI or other QR code you add, and you mark the order paid when the money is in.
- **Your own payment instructions.** Write what buyers read for cash on delivery and bank transfer, and it shows on the thank-you page and in the receipt.
- **Test payments.** Try a whole funnel, upsells and refunds included, with a Pay and Decline page and no real money.
- **Test mode switch.** Every online payment method has a Test mode switch, and several warn you when a test key and Test mode don't match.
- **Only methods that work.** Buyers only see payment methods that are switched on, accept your store's currency and are fully set up.
- **Payment names in the buyer's language.** Labels like "Card" and their short hints appear in the store's language.
- **Exact amount check.** An order is only marked paid when the payment service confirms exactly the right amount in the right currency, and anything else is flagged for you to check by hand.
- **Signed confirmations.** Online payment methods check that a payment notice really came from the payment service before it counts.
- **Setup help in Studio.** Each payment method shows its notification address to copy and a step-by-step setup guide.
- **Clear warnings.** Studio tells you when buyers can't pay yet, or when only test payments are on.
- **Safe removal.** A payment method can't be removed while orders are still waiting to be paid with it.

</details>

<details>
<summary><b>Products and delivery</b> · 14</summary>

- **Three kinds of product.** Sell things you ship, files to download, or services like coaching, classes and bookings.
- **Was price.** Show an old price crossed out next to the real one, and Studio makes sure it is higher.
- **Stock counting.** Count stock if you want to, and the product sells out at zero.
- **Hide a product.** Switch a product off and it can't be bought until you switch it back on.
- **Sell files.** Sell a file up to 1 GB in any of 23 common types, such as PDF, ZIP, e-book, audio and video.
- **Safe download links.** Buyers get private download links that only work for paid orders and expire after 30 days.
- **Description where it matters.** A short product description shows on the order form and in emails.
- **SKU.** Keep your own stock code on each shipped product.
- **Price changes go live.** Changing a price updates the live pages that sell it.
- **Where it sells.** Each product lists the flows that sell it.
- **Add several quickly.** Save a product and start the next one with one button.
- **Delete safely.** Removing a product keeps its details on past orders.
- **Product list at a glance.** See price, stock, how many sold and which products are hidden or sold out.
- **Delivery fee and free delivery.** Charge a flat delivery fee and give free delivery above an amount you choose, only on orders with something to ship.

</details>

<details>
<summary><b>Subscriptions and memberships</b> · 20</summary>

- **Sell it again and again.** Any product can be paid every day, week, month or year, or every few of them: memberships, monthly coaching, a course paid monthly, a subscription box.
- **Payment plans.** Split a big price into a set number of payments, such as 3 payments of RM 100. The buyer keeps what they bought once it's paid off.
- **Free days or an intro price.** Start with free days and take nothing today, or charge a different first payment such as RM 1 for the first month or a setup fee.
- **Buyers see what they agree to.** The order form shows how it's paid in the store's language, such as "7 free days, then RM 49.00 every month", and charges today's price only.
- **Works with every way to pay.** Venturi charges each renewal itself: a card saved with Stripe, CHIP, Paystack or Flutterwave is charged on the day; FPX, e-wallets and bank transfers get an email with a link to pay a few days before.
- **Each renewal is a real order.** Every payment is an order of its own, with its receipt, invoice, webhooks and place in your reports. Renewals don't count again as ad conversions.
- **Late payments chased for you.** A declined card is tried again 1, 3 and 5 days later, and the buyer is emailed a link to pay another way each time. Still unpaid after the grace days (7 by default), it ends.
- **Dates that land on the right day.** A subscription started on 31 January renews on 28 February (29 in a leap year), then 31 March.
- **The buyer's own page.** Each subscription has a private page with the next payment, past payments, Pay now and Cancel, linked from every email and receipt.
- **Cancel without a support ticket.** Buyers can cancel for the end of what they paid for, and change their mind until then. You choose whether buyers may cancel themselves.
- **Your rules per store.** Set the grace days, how many days before a payment by link the buyer is reminded, and whether buyers can cancel, in Settings › Store.
- **A Subscriptions page in Studio.** See what comes in each month, how many run, which are late and what started and ended in the last 30 days, then open any one.
- **Change one in a click.** Charge the card now or email the link to pay, add free days, cancel at the end or cancel now. A full refund of the order ends it too.
- **Members-only pages.** Make any page open only to buyers of the products you tick. A running subscription opens it while it runs; a product bought once opens it for good.
- **Drip a course.** A page can open a number of days after the buyer first got access, so a course is released week by week.
- **Sign in without a password.** Buyers sign in with a link emailed to the address they bought with. It works once, for 30 minutes, and only its fingerprint is kept.
- **Nobody learns who bought.** The sign-in form gives the same answer for every email, and tries are limited.
- **Locked pages stay locked.** Members-only pages are never written as files a fast page server could hand out: each visit is checked, never cached and never indexed by search engines.
- **The buyer's account.** One page lists their subscriptions, the members-only pages they can open (and the date the next one opens), and their orders with downloads.
- **Every word yours.** The subscription emails and the sign-in email are in Settings › Wording, in 7 languages.

</details>

<details>
<summary><b>Orders and fulfilment</b> · 24</summary>

- **Order lists that match your work.** Switch between All sales, To confirm, To be paid, To send, Sent, Unfinished and Returned.
- **Find any order.** Search by order number, name, email, phone, tracking number or discount code, and filter by flow.
- **Spreadsheet export.** Download orders as a CSV file that opens cleanly in spreadsheets.
- **Order timeline.** See everything that happened to an order, step by step.
- **Mark paid.** Mark cash on delivery and bank transfer orders as paid when the money arrives.
- **Mark sent with tracking.** Mark an order as sent with its tracking number, and undo it if you clicked too soon.
- **Copy the courier address.** Copy the buyer's name, address and phone in one click for your courier.
- **Refunds from Studio.** Refund through the payment service when it supports it, or record a refund you made yourself.
- **Stock comes back.** Cancelling, refunding or marking an order returned puts its stock back, and only when it was taken.
- **Confirm before you ship.** Cash-on-delivery buyers confirm or cancel their order from a link in WhatsApp or in their receipt, so fewer parcels go out to people who won't take them.
- **Unconfirmed orders tidy themselves.** Cash-on-delivery orders nobody confirmed can cancel themselves after 2, 3 or 7 days, stock back.
- **Returned parcels.** Mark a cash-on-delivery order returned when the buyer didn't take it: its stock comes back and the number is remembered.
- **Warning on risky numbers.** An order from a phone number with parcels sent back or refused before shows a warning, with links to those orders, in every store.
- **Blocked numbers.** Keep a list of phone numbers that can't order with cash on delivery, written any way you like.
- **No accidental cancels.** An order with money paid on it can't be cancelled by mistake: Studio asks you to refund it instead.
- **Private notes.** Keep a note on any order that only your team sees.
- **Resend the receipt.** Send the receipt again, to a corrected email if the buyer made a typo.
- **Message buyers on WhatsApp.** Open a WhatsApp chat with the buyer and a ready message: a link to finish paying for an order that didn't go through, or a link to confirm a cash-on-delivery order.
- **Ad click on each order.** See whether an order came from a Meta, Google or TikTok ad click.
- **Their other orders.** See the buyer's earlier orders from the same page.
- **Payments on the order.** See each payment taken for the order, from the checkout and from upsells.
- **Your own order numbers.** Each store counts its orders with its own numbers.
- **Abandoned checkouts sorted.** Orders left at the payment page for two days are marked abandoned automatically.
- **Work waiting badge.** The Orders menu shows how many orders are waiting to be shipped or confirmed.

</details>

<details>
<summary><b>Contacts and leads</b> · 10</summary>

- **Every buyer and lead in one list.** Each order and sign-up becomes a contact, matched by email or phone so the same person isn't listed twice.
- **Buyers and not-yet buyers.** Filter contacts by Everyone, Bought or Not bought yet, by tag, or by search.
- **Automatic tags.** Lead forms tag every sign-up as a lead, plus any tags you choose for that form.
- **Contact history.** See what each person spent, how many orders they placed, when they last ordered and every form they filled in.
- **Edit contacts.** Change a contact's name, email, phone, tags and notes.
- **Contacts export.** Download contacts as a spreadsheet, with a ready WhatsApp link for each one.
- **Reach out fast.** Message a contact on WhatsApp or by email from their page.
- **Lead forms with phone.** Ask for a phone number on lead forms as well as a name and email, and make it optional or required.
- **Welcome email.** Send each new sign-up your own message (a guide link, a coupon) with their name filled in.
- **Phone numbers that work.** Local numbers like 012-345 6789 are turned into full international numbers for WhatsApp and ad matching.

</details>

<details>
<summary><b>Ads tracking and attribution</b> · 16</summary>

- **Ad clicks remembered.** Meta, TikTok and Google ad click ids are kept for 90 days, so a sale is matched to the ad even if the buyer comes back later.
- **Campaign tags kept.** The campaign tags of the last ad link a buyer clicked (source, campaign, campaign ID and ad), the referrer and the landing page are kept for 90 days and sent with each order to your apps.
- **See which ad sold.** Each order and contact shows its source, campaign and ad, also in the new-order email and the spreadsheet exports.
- **Counted once.** Browser and server events share the same event id, so ad platforms count each lead and sale only once.
- **Meta Pixel.** Page views, offer views, checkout starts, leads and purchases go to Meta from every published page.
- **Meta Conversions API.** Leads and sales are also sent straight from your server, so ad blockers, iPhones and closed tabs can't hide them.
- **TikTok Pixel and Events API.** TikTok gets the same page views, leads and sales from the browser and from your server.
- **Google Analytics.** Every visit, offer view, checkout start, lead and sale reaches Google Analytics with its value and items.
- **Google Ads conversions.** Each sale counts as a Google Ads conversion with its value, once per order number, and leads can count too.
- **Better matching, kept private.** The buyer's email and phone are hashed before they go to Meta, TikTok and Google, helping them match more sales to ad clicks.
- **Upsells counted.** An upsell taken after the sale was already sent to Meta or TikTok is sent as a purchase of its own.
- **Test before you spend.** Use a test event code and a "Send a test event" button to check your Meta or TikTok setup without touching real data.
- **See what was sent.** A log shows the latest leads and sales sent from your server, and whether each arrived.
- **Retries when platforms are down.** If an ad platform is busy or down, the event is tried again later instead of being lost.
- **Ad settings per store.** Each store can have its own pixel, tag and conversion settings.
- **No fake visits.** Editor previews never send tracking events.

</details>

<details>
<summary><b>Split tests and stats</b> · 15</summary>

- **Split tests.** Test up to 4 versions of any page against each other.
- **Control the traffic.** Give each version its own share of visitors, or switch a version off.
- **Fair tests.** Each visitor keeps seeing the same version for 30 days.
- **Clear results.** See each version's visitors, conversions, rate and sales per visitor, so a version that sells bigger bundles shows even when its rate is lower.
- **How sure you can be.** Each version shows how sure Studio is that it beats the original, and one sentence says when the winner is clear (95% sure), ahead but not sure yet, or too early to tell.
- **How long to wait.** Studio says about how many more visitors per version should settle a close test.
- **Pick a winner.** End a test with one click: the winning version stays and gets every visitor.
- **Flow numbers.** See visitors, sales, conversion, revenue and revenue per visitor for each flow.
- **Pick the period.** View a flow's numbers for 1, 7, 30 or 90 days.
- **Today page.** Start each day with sales, orders, visitors and conversion. Today is compared with this time yesterday, not the whole of yesterday, so a quiet morning doesn't look like a bad day; a week or a month with the one before.
- **Sales chart.** See the last 14 days of sales as a chart, with a table for screen readers.
- **Your time zone.** Days in every report follow your store's time zone.
- **Real visitors only.** Unique visitors are counted per day, and bots and link previews are left out.
- **Flows at a glance.** Every flow card shows its visitors, sales, revenue and conversion.
- **Sales per discount code.** See how much each discount code brought in.

</details>

<details>
<summary><b>Speed and publishing</b> · 15</summary>

- **Ready-made pages.** Published pages are saved as finished HTML and sent without touching the database, so they load fast even on small hosting.
- **Pictures sized for every screen.** Uploaded pictures are turned into WebP at three sizes, and each screen loads the size it needs, only when it scrolls into view.
- **Phone photos the right way up.** Photos taken sideways on a phone are turned upright.
- **Fonts from your own server.** The page font is loaded from your server, not from an outside font service.
- **Text that doesn't jump.** Until the page font arrives, text is drawn in the phone's own Arial or Roboto, sized to match it weight by weight, prices and Narrow or Wide headings included, so lines don't move when it swaps in.
- **Payment scripts only where they're used.** A card form's script loads on order forms only, after the page itself, once the buyer gets near the payment part.
- **Checkout and Studio start quickly.** Payment methods and modules start from a list kept ready on disk, without rereading their files or asking the database again for each one, so every order and Studio page answers sooner.
- **Long browser caching.** Pictures, fonts, styles and scripts are kept by browsers for a year.
- **Slow work in the background.** Emails, ad events, webhooks and publishing run in the background, so buyers never wait for them.
- **Changes show at once.** Pages you change are published right after you save, ahead of any emails or webhooks still waiting.
- **Works without cron.** On hosting without scheduled tasks, Studio and checkout visits run waiting jobs now and then.
- **Updates reach live pages.** After a Venturi update with a new page design, every page is published again on its own.
- **Search engine basics.** Pages get a canonical address and description, and order forms and thank-you pages are hidden from search engines by default.
- **Never half a page.** A page is written completely before it goes live, so a buyer never loads a broken one.
- **Your own domain or folder.** Run each store on its own domain or under a folder of your main site.

</details>

<details>
<summary><b>Wording and languages</b> · 6</summary>

- **7 languages.** Buyer pages, emails and messages come in English, Malay, Indonesian, Spanish, Portuguese, French and German.
- **Language per store.** Each store picks its own language.
- **Your own words.** Change any phrase on order forms, upsells, thank-you pages and footers, and your words replace the translation.
- **Easy wording page.** Search phrases, see how many you changed in each group, and reset to the original at any time.
- **Emails and messages too.** Reword receipt emails, reminder emails, the payment check page and your WhatsApp messages, with fill-ins for the name, order, store, total and link.
- **Translated chat greeting.** The WhatsApp button's first message is written in the store's language.

</details>

<details>
<summary><b>Custom code</b> · 8</summary>

- **Your own CSS.** Add CSS to every page, with a list of the classes and colour settings you can use.
- **Code in the head and before the end.** Add code to the head of every live page and before the end of the body.
- **Code for one page.** Add CSS, head code and end code to a single page.
- **Custom code block.** Admins can drop their own HTML anywhere on a page, and scripts in it stay off in the editor preview.
- **Outside scripts allowed safely.** Addresses found in your code are allowed on your pages automatically, you can list more (wildcards included), or allow any secure address.
- **Live pages only.** Your code runs on live pages and not in the editor preview, so a broken script can't lock you out of editing.
- **Anchors and classes.** Give any block an anchor for links and up to 8 CSS classes for your own styling.
- **Recolour with CSS.** Buttons follow the accent colour setting, so one line of CSS can recolour them.

</details>

<details>
<summary><b>Modules and packages</b> · 24</summary>

- **Extra features when you want them.** Modules stay off until you need them, and a module that's off isn't even loaded, so it never slows a page.
- **13 modules built in.** Couriers, invoices, ad spend and ROAS, discount codes, unfinished order reminders, affiliates, backups, WhatsApp chat button, Meta, TikTok, Google, webhooks and a developer API come included.
- **Discount codes.** Make codes for a percent off, an amount off or free delivery.
- **Code limits.** Set a minimum order, how many times a code works and the day it ends in your time zone.
- **Make one up.** Let Venturi invent an easy-to-read code like SAVE20-K7QX.
- **Switch codes on and off.** Pause a code without deleting it, and buyers are told it isn't valid.
- **Codes where buyers can use them.** The discount codes page tells you which order forms ask for a code and which don't.
- **Unfinished order reminders.** Buyers who filled in the order form but didn't pay get one or two friendly emails, when you choose, with a button to their order, ready to pay.
- **A code to bring them back.** Offer a discount code in the last email or in every one, and the email's link applies it.
- **Never after they bought.** No reminder goes out once the order is paid, or when the buyer placed another order since.
- **WhatsApp list for the rest.** Buyers who left a phone number are listed with a WhatsApp button, the message and link typed in.
- **See what came back.** The reminders page counts what is still unfinished, who was reminded, and the orders and money won back in 30 days.
- **WhatsApp chat button.** Put a round WhatsApp button in a corner of your pages so buyers with a question can chat with you, with a first message already typed.
- **Button your way.** Choose the number, first message, a short label, the corner and which pages show it.
- **Light button.** The chat button needs no script, so pages stay fast.
- **Upload your own.** Upload a module or payment method as a zip; it is checked before anything is installed and starts switched off.
- **Careful zip checks.** Uploads are checked for unsafe paths, links, file types, size, PHP errors and risky functions before they install.
- **Updates keep settings.** Uploading a newer version keeps its saved settings.
- **Crash guard.** A package that crashes PHP stays off until its files change, so one bad package can't take your site down.
- **Settings per store.** Modules like ad tracking and discount codes keep separate settings for each store.
- **Download as zip.** Download any module or payment method as a zip to back it up or move it.
- **Make a payment method with AI.** Studio gives you a blueprint and ready instructions to hand to an AI assistant, which writes a payment method zip for any payment service you use, with its card fields on your order form if the service has them.
- **Three-step guide.** The AI page walks you through downloading the blueprint, copying the instructions and uploading the result.
- **Build your own modules.** A module can add blocks to the editor, background jobs, its own tables, Studio pages with their own place in the menu, cards on the Today page and code on your pages, all documented with every hook it can use.

</details>

<details>
<summary><b>Affiliates</b> · 13</summary>

- **People sell for you.** Turn on Affiliates and each affiliate gets their own link to any of your pages, earning a commission on each sale it brings. One level only, no affiliates of affiliates.
- **Fast pages kept fast.** A link is noticed by the page server from a small ready-made file, without the database, so an ad sending a crowd is served as quickly as before.
- **Your rules per store.** Pick the percent, whether it's paid on the products after discounts or on the whole order, how long a link counts (1 to 90 days) and whether the first or last affiliate earns the sale.
- **A rate for each affiliate.** Give a top seller their own percent or a fixed amount per order.
- **Upsells count.** Upsells taken in the same order add to the commission.
- **Paid only for real sales.** A commission waits until the order is paid and your return time is over (14 days by default); cancelled, refunded and returned orders earn nothing, and cash-on-delivery orders count once you mark them paid.
- **No self-buying.** A buyer who uses their own affiliate link, with the same email or phone number, earns nothing.
- **Join your way.** A join page where you approve each person, a join page that gives the link straight away, or only affiliates you add yourself.
- **Their own page.** Each affiliate has a private page with their links to every live offer, clicks in the last 30 days, sales, and money waiting, approved and paid, never showing your buyers' details.
- **Emails that keep them selling.** Affiliates get their link by email when approved and a note for each sale, if you want.
- **Pay them, mark it paid.** Pay affiliates your usual way, then press Paid on their row: their approved commissions are marked paid and the payment shows on their page.
- **Every word yours.** The join page, the affiliate's page and their emails are in Settings › Wording, in 7 languages.
- **Download as CSV.** Download the commissions as a spreadsheet file.

</details>

<details>
<summary><b>Backups</b> · 13</summary>

- **Backups on their own.** Turn on Backups and the database is backed up daily or weekly, and the pictures and files weekly or daily, keeping as many as you choose.
- **Copies off this server.** Send each backup to Amazon S3, Cloudflare R2, Backblaze B2, Wasabi or any S3-compatible storage, or to an SFTP server, so one server failing can't take your shop and its backups together.
- **Sealed with your passphrase.** Off-site copies are encrypted with a passphrase only you know (AES-256-GCM), and a changed or cut-short copy is refused, not restored.
- **Only your own server.** Pin an SFTP server's host key so copies never go to another machine, and storage addresses must use https.
- **Big shops too.** Large backups go to S3 in parts, and nothing half-sent is left behind.
- **Test the connection.** One button sends a test file and says plainly what's wrong if it fails.
- **Told when it fails.** A backup or copy that fails is listed, and the owner gets one email a day about it.
- **Restore with care.** Restoring asks you to type RESTORE and your password, saves the database as it is first so one more restore undoes it, and puts everything back if the backup can't be read in.
- **Move to a new server.** A sealed copy carries the site's key, so a backup restored on a fresh install keeps saved payment keys and passwords working.
- **Bring copies back.** List the copies off-site, bring one back, download any backup (plain or sealed), or upload one to restore.
- **Pictures restored safely.** Only pictures go back into the media folder, and nothing goes outside the backup's folders.
- **Owner only.** Admins can back up, but only the owner can download or restore.
- **No add-ons.** mysqldump when the server has it, else the same in plain PHP, with PHP's own zip and encryption.

</details>

<details>
<summary><b>Couriers</b> · 12</summary>

- **Book couriers from the order.** Turn on Couriers and book EasyParcel or Delyva in Malaysia, at your own account's prices, without leaving Venturi.
- **Every price, then one click.** See each courier's price for the parcel's weight and box, cheapest first, and book it; change the weight or box for one order when you need to.
- **Many at once, or by themselves.** Tick several orders and they're booked in the background with the cheapest courier or the one you prefer, or let each order book itself once it's paid.
- **Cash on delivery handled.** Only couriers that collect cash are offered, the amount to collect goes with the booking, and the order is marked paid once the parcel is delivered.
- **Risky orders wait.** Cash-on-delivery orders waiting for the buyer's yes, or from a number that had parcels sent back, are never booked by themselves.
- **Marked sent for you.** A booked order is marked sent with its tracking number, and its timeline says who booked it.
- **Labels ready to print.** Print each label in A6 for label printers or A4, and with Delyva get several labels in one PDF.
- **A tracking page in your look.** Buyers get an email and a page with the steps, the latest scans and the courier's link, in your store's language and colours, with no scripts on it.
- **Tracking on WhatsApp.** Send the buyer a ready message with their tracking link in one click.
- **Updates that can't be faked.** Tracking updates are checked against your courier account's secret, and an old update never moves a parcel back.
- **Returns noticed.** A cash-on-delivery parcel that comes back is marked returned, its stock comes back and the number is remembered.
- **Cancel from Studio.** Ask the courier to cancel a booking, or mark it cancelled after cancelling on their site, and the order can be booked again.

</details>

<details>
<summary><b>Invoices and tax</b> · 13</summary>

- **Tax on orders.** Charge sales tax, SST, VAT or GST at your store's rate, with prices that include it or the tax added at checkout.
- **A rate per product.** Give a product its own rate, or none.
- **Tax worked out fairly.** Discount codes lower the tax, delivery can be taxed too, and receipts show the tax in each order.
- **An invoice for every paid order.** Turn on Invoices and each store numbers its own, with no gaps and your own prefix, like INV-2026-00042. Two orders paid at the same moment never share a number.
- **Upsells included.** An order paid online gets its invoice once the buyer is past the upsells, so it lists everything they bought.
- **Invoices that never change.** Each invoice keeps the seller, buyer, lines and money as they were when it was issued, and a refund is marked on it.
- **A link and a PDF for buyers.** The thank-you page and the receipt link to the invoice, in the buyer's language, with an A4 PDF made without any add-on.
- **For your accountant.** Download every invoice of the year as a spreadsheet file.
- **LHDN MyInvois e-invoices.** In Malaysia, send e-invoices to LHDN MyInvois, trying the sandbox first.
- **Buyers ask for their own.** A buyer gives their TIN or MyKad number on their invoice page and gets an e-invoice, with LHDN's QR code once it's validated.
- **The monthly consolidated e-invoice.** Every other sale goes into one consolidated e-invoice, sent for you from the 1st of the next month.
- **Refunds sent too.** A full refund within 72 hours cancels the e-invoice; later refunds send a refund note.
- **Signed when you have a certificate.** With a digital certificate, e-invoices are signed as LHDN's version 1.1; without one they go as version 1.0.

</details>

<details>
<summary><b>Ad spend and ROAS</b> · 12</summary>

- **See which ads pay.** Turn on Ad spend and ROAS and each campaign's spend sits next to the orders its ads brought: sales, ROAS and cost per order.
- **Import any export.** Bring in a CSV or Excel export from Meta, TikTok or Google, with its columns in any order, under any title lines, and amounts written like 1,234.56 or 1.234,56.
- **You choose the columns when needed.** When a file uses other column names, pick the day, campaign and spend columns and the header row, then import.
- **Straight from Meta and TikTok.** Add your Meta ad account or connect TikTok, and each day's spend comes in by itself every night.
- **Orders find their campaign.** By the campaign's ID first, so a renamed campaign still matches, then by its name; a tag you match by hand is remembered.
- **Ad tags ready to copy.** Copy the link tags for Meta, TikTok and Google from the report.
- **Paying or Losing.** Set your break-even ROAS and every campaign shows whether it pays.
- **Blended ROAS too.** See every sale ÷ ad spend, counting buyers who came back without an ad link.
- **Day by day.** See spend, sales from ads and every sale for each day, in your store's time zone.
- **On the Today page.** A card shows the period's spend, ROAS and best campaign.
- **Download as CSV.** Download the campaigns and the tags with no campaign as a spreadsheet file.
- **Undo an import.** Remove one platform's spend for the days you choose. The orders stay.

</details>

<details>
<summary><b>Team and access</b> · 13</summary>

- **Three roles.** Owners do everything, admins do everything but the team and code uploads, and staff see only orders and contacts.
- **Staff start where they work.** Staff land straight on the orders list.
- **Refunds by admins only.** Only owners and admins can refund money.
- **Add a teammate.** Add a person with a one-time password and copy their sign-in details in one click for a private message.
- **Switch someone off.** Pause a person's access for a while, or remove them while keeping what they did in the log.
- **Never locked out.** There must always be at least one active owner.
- **Who did what.** An activity log shows the latest changes made in Studio and who made them.
- **Your account.** Change your name, email and password, and see what you did lately.
- **Last seen.** The team list shows when each person last signed in.
- **Two-step sign-in.** After the password, Studio asks for a code from an authenticator app on the phone: scan a QR code to set it up.
- **Recovery codes.** Ten one-time codes for a lost phone, shown once and kept only as fingerprints.
- **Ask everyone to use it.** The owner can require two-step sign-in, and team members without it set it up before anything else.
- **Lost phone help.** The owner can turn two-step sign-in off for a teammate, and the command line can for anyone.

</details>

<details>
<summary><b>Stores and Studio</b> · 9</summary>

- **Several stores.** Run several stores from one install, each with its own currency, country, language and time zone.
- **Switch stores fast.** Change stores from the menu at the top of Studio.
- **Safe currency changes.** Studio stops a currency change that would mix up prices on existing products and orders.
- **Delete a store safely.** Deleting a store needs its name typed in and keeps its orders.
- **Search or jump.** Press Ctrl+K, Cmd+K or / to find pages, flows, products, orders and contacts, or jump to any part of Studio.
- **Light and dark Studio.** Studio follows your device's light or dark setting, and you can switch it yourself.
- **Works on your phone.** On a phone, Studio has a bottom menu for the main pages.
- **First sale checklist.** A short checklist guides you to your first sale, and you can hide it when you are done.
- **Unsaved change warnings.** Studio forms warn you before you leave with changes you didn't save.

</details>

<details>
<summary><b>Email</b> · 10</summary>

- **Branded receipts.** Buyers get a receipt with your logo, your colour, the items, totals and their address.
- **How to pay in the receipt.** Cash on delivery and bank transfer buyers get the payment instructions in their receipt.
- **Downloads in the receipt.** Digital products arrive as download buttons in the receipt.
- **Confirm button in the receipt.** When you ask cash-on-delivery buyers to confirm, their receipt carries the button.
- **Replies come to you.** Buyers who reply to a receipt reach your store email.
- **New order alerts.** Get an email for each new order, at your own address or another one, or switch them off.
- **Send your way.** Send email through your server, through any SMTP service with STARTTLS or SSL, or write it to a log while testing.
- **Test email.** Send yourself a test email to check the setup.
- **Emails never block a sale.** Emails are queued and sent in the background, and tried again if sending fails.
- **Told when emails don't go out.** If emails fail to send, Today says how many and why, with a link to fix how they're sent, so buyers aren't left without receipts.

</details>

<details>
<summary><b>Developer API and webhooks</b> · 15</summary>

- **Developer API.** Let your own app read orders, contacts, products and stores, and mark orders as sent.
- **Keys you control.** Make a key per app, shown only once and stored as a fingerprint, and revoke it at any moment.
- **Read-only by default.** A key can only read unless you turn on "Allow changes".
- **One store or all.** Limit a key to one store or let it see every store.
- **Fair use limit.** Each key can make 120 requests a minute, and every answer says how many are left.
- **Mark sent from your app.** Your app can mark an order as sent with a tracking number, just like Studio does.
- **Filters and pages.** Filter orders by status, number or date, search contacts, and page through long lists.
- **Works on picky hosts.** If a host drops the usual key header, the key can be sent in another header instead.
- **Webhooks.** Tell your other apps the moment there is a new order, a sale, an upsell, a status change, a refund, a new contact, a new lead, or a subscription started, renewed, declined, cancelled or ended.
- **Signed deliveries.** Each webhook is signed with its own secret, so your app can prove it came from your store.
- **Retries.** A failed delivery is tried again, six tries over about 9 hours.
- **Test and resend.** Send a test to check a webhook, and send any delivery again from the log.
- **Delivery log.** See the last 25 deliveries and whether each arrived.
- **Per store or every store.** Send a webhook for one store, or for every store including ones you add later.
- **Pause a webhook.** Stop sending to an address without deleting it.

</details>

<details>
<summary><b>Security and privacy</b> · 23</summary>

- **Secrets locked away.** Payment keys, saved cards, webhook secrets and the email password are encrypted, so a copied database is useless without your config file.
- **Sign-in protection.** Sign-in tries are limited per address and per email, and the answer takes the same time whether an account exists or not.
- **Password change signs out others.** Changing your password, or turning on two-step sign-in, signs you out on every other device.
- **Each code works once.** A two-step code is refused the second time, even when two sign-ins send it at the same moment.
- **Codes in links are signed.** A discount code in a reminder link only works for the order it was sent for.
- **Link previews change nothing.** Opening a confirm link only shows the order: chat apps that preview links can't confirm or cancel it.
- **Forms can't be forged.** Every Studio form carries a secret token, so other sites can't act in your name.
- **Safe session cookies.** Studio cookies are hidden from scripts, sent only to your site and only over HTTPS when you use it.
- **Locked-down pages.** Every buyer page has a strict security policy that only runs scripts you added on purpose. A payment service's script is allowed only on the order forms that show its card fields.
- **Studio can't be framed.** Studio pages can't be shown inside another site.
- **Payments can't be faked.** A return from a payment page only counts for its own payment, and each payment service's answer is checked.
- **Your PHP version stays private.** Venturi removes the header many hosts add to every answer naming the PHP version.
- **Counted once.** Each sale is announced once, even if a payment service sends its notice several times.
- **Spam stopped.** Order and lead forms carry hidden spam traps, and orders, discount codes, sign-ups and downloads are limited to a sensible number of tries.
- **Safe spreadsheets.** Exported spreadsheets can't run hidden formulas.
- **Webhooks stay on the internet.** Webhooks refuse addresses inside a private network, even through DNS tricks.
- **Secure outside calls.** Calls to payment services and ad platforms only go over HTTPS, with certificate checks and time limits.
- **Email links can't be redirected.** Links in emails, such as download links in receipts, use the address you sign in to Studio at: a request with a made-up host name can't change it.
- **Private folders blocked.** Code, data and storage folders can't be opened from the web.
- **Hard-to-guess links.** Order pages and downloads use long random links.
- **Visit counts without IP addresses.** The visit log keeps a random visitor id, not the visitor's IP address.
- **No calling home.** Venturi doesn't send your data anywhere you didn't set up.
- **Wrong API keys slowed down.** Too many tries with a wrong API key from one address are blocked for 10 minutes.

</details>

<details>
<summary><b>Install, update and command line</b> · 22</summary>

- **Browser installer.** Open your site and a one-page installer checks the server, creates the database tables, your account and your first store, and writes the config file.
- **Server check first.** The installer tells you what your server is missing before you start.
- **Smart defaults.** The installer guesses your currency from your browser's language.
- **Works on locked-down hosting.** If the folder isn't writable, the installer shows the config file for you to save yourself.
- **Install from the command line.** `php venturi install` sets everything up without a browser, for scripts and hosting panels, with passwords read from standard input so they stay off the command line.
- **A zip with every release.** Download venturi.zip from the latest release and upload it through any hosting panel's file manager, with step-by-step instructions for cPanel and a checksum to check it.
- **cPanel's cron works as pasted.** Where `php` in a cron job is PHP's web build, the worker hands itself to the command-line PHP beside it, and Studio's cron line names the command-line PHP of your site's version. Tried on a real shared cPanel account.
- **Plain words when PHP lacks something.** Studio and the command line say which PHP version or extension is missing and where to turn it on in cPanel, instead of a blank error page.
- **Pictures upload without fileinfo.** On hosts that leave PHP's fileinfo off, Venturi reads a picture's type from the picture itself.
- **Apache, nginx or OpenLiteSpeed.** Run on Apache with the included files, on nginx with the example settings, or on OpenLiteSpeed with its .htaccess support on and the settings in the README.
- **HTTPS, HTTP/2 and HTTP/3.** Works over all three as it is. Move to https later and your pages are published again with https links.
- **Send http:// visitors to https://.** One switch moves pages and Studio to https, campaign tags kept, while forms and payment notices sent to http still arrive.
- **Keep your address.** The site address is set at install and can be kept, so signing in from an IP address or another name never changes your links.
- **Database updates on their own.** After an update, database changes run once, on the first visit that needs them, so no order meets a half-updated database. When you copy a new version in by hand, they wait until all their files have arrived.
- **Command line tools.** Install without a browser, run the background worker, update the database, publish every page again, reset a password, turn off two-step sign-in, check the status, make a new app key, check a package zip, make and restore backups, move the site to a new address, or run the public demo.
- **Clear upload limits.** A file bigger than the server takes is told plainly, with the PHP settings to raise, not shown as an expired page.
- **Worker as a service.** Keep the worker running as a service, and it picks up updates and new packages within a minute without a restart.
- **Health page.** See if anything needs a look (a plain http address, no https redirect, reminders on without cron, Cloudflare in front without TRUST_PROXY), waiting and failed jobs, when the cron worker last ran, the cron line to copy, server checks and packages that didn't load.
- **Retry failed jobs.** Try failed background jobs again, or clear them, with one button.
- **Public demo mode.** Run a demo where each visitor gets a store of their own, full of a month of sales, for an hour. It refuses shared settings, runs nobody's code, sends no email, calls no outside service, and removes each store with every row and picture when its time is up. See [docs/DEMO.md](DEMO.md).
- **Daily tidy-up.** Old visit marks, finished jobs, temporary files and old logs are cleared once a day.
- **Nothing extra to install.** Plain PHP and MySQL, with no add-on packages to download.

</details>

<details>
<summary><b>Quality (tests)</b> · 10</summary>

- **Built-in checks.** One command runs Venturi's own checks and says which pass.
- **Whole sales tested.** With a test database, the checks run real cash-on-delivery and online sales, discount codes, publishing and modules from start to finish, plus finishing a left order, confirming and returns, reminders, two-step sign-in, affiliates, backups with restores and off-site copies, tax, invoices and e-invoices, courier bookings, ad spend, the chat sales page and its AI answers, card payments on the order form, and subscriptions with renewals, declined cards, reminders, payment plans and members' sign-in, with stand-ins for the courier, MyInvois, ad platform, AI and Stripe services.
- **Tested on every push.** GitHub runs the checks on PHP 8.3, 8.4 and 8.5, against MySQL 8.4 and MariaDB 10.6, 11.4 and 11.8.
- **Codes checked against the standard.** Two-step codes are tested against the RFC 6238 examples, and split-test numbers against known values.
- **Your shop is safe from tests.** The checks refuse to run on your shop's own database and write only to a temporary folder.
- **Colours checked.** Every colour choice is tested so words, marks and buttons stay readable on every background.
- **Translations complete.** Each language is checked for missing, empty or broken phrases.
- **Bad packages refused.** The checks prove that unsafe or broken package zips are turned away.
- **Guides match the code.** The checks make sure the module and payment blueprints only describe things that exist.
- **Security rules tested.** Page security policies, encryption and address handling are checked on every run.

</details>

## Payment methods

| Method | Where | One-click upsells, renewals charged on the day | Refund from Studio |
|---|---|---|---|
| Stripe | Wherever Stripe works; cards and the methods you turn on in Stripe, on Stripe's page or right on your order form | Yes | Yes |
| PayPal | 25 currencies | | Yes |
| CHIP | Malaysia: FPX, cards, e-wallets | Yes | Yes |
| Bayarcash | Malaysia: FPX, DuitNow and the channel you pick | | |
| Billplz | Malaysia: FPX, and the cards and e-wallets on your collection | | |
| ToyyibPay | Malaysia: FPX and cards, you choose who pays the FPX fee | | |
| senangPay | Malaysia: FPX, cards, e-wallets | | |
| Mollie | 29 currencies: cards, iDEAL, Bancontact and more | | Yes |
| Razorpay | India, Malaysia, Singapore and the US: UPI, cards, netbanking, wallets | | Yes |
| Xendit | Indonesia, the Philippines, Thailand, Vietnam, Malaysia | | |
| Paystack | Nigeria, Ghana, Kenya, South Africa, Côte d'Ivoire | Yes | Yes |
| Flutterwave | African currencies plus USD, EUR, GBP, CAD and COP | Yes | Yes |
| Mercado Pago | Argentina, Brazil, Chile, Colombia, Mexico, Peru, Uruguay | | Yes |
| Square | US, Canada, UK, Ireland, France, Spain, Australia, Japan | | Yes |
| Cash on delivery | Anywhere | Added to the same order | |
| Bank transfer | Anywhere (add a DuitNow, PIX, UPI or other QR to the text) | Added to the same order | |
| Test payments | Try a whole funnel without real money | Yes | Yes |

Online methods send the buyer to the payment service's own secure page. With Stripe you choose: its page, or its card fields right on your order form. Either way, card details go straight to the service and never touch your server.

**Choose where buyers pay.** In Studio > Payments > Stripe, set *Where buyers pay* to *Right on your order form* and paste your publishable key. The fields take your page's colours, font and language, a declined card is explained on the spot, and if the fields can't load, the order goes on to Stripe's page with everything the buyer typed. Saving also tells Stripe your shop's address, which Apple Pay, Google Pay and Link need. Stripe's page stays the standard choice, because Stripe's fields are heavy: about 2.3 MB to download the first time, so they load last and only on order forms. To see which sells more for you, split test the two.

**Choose the ways to pay.** On Stripe, untick any way you don't want to offer: card, Apple Pay, Google Pay, Link, PayPal, Klarna, FPX, GrabPay, Alipay, WeChat Pay and 31 more, from Pix and UPI to iDEAL and Konbini. Stripe still shows only the ways that are on in your Stripe Dashboard and fit the order's currency. With four or fewer left, the order form names them for the buyer ("Card or FPX"), in the store's language.

## Add your own payment method or module

A package is a small folder, zipped: `venturi.json`, `gateway.php` (a payment method) or `module.php` (a module), and `icon.svg`. Upload the zip in Studio > Payments or Studio > Modules.

You don't have to write it yourself. Studio > Payments > **Make one with AI** gives you a guide to paste into any AI assistant together with the payment service's documentation; the AI writes the package and you upload the zip. The same guides are here:

- [docs/PAYMENT_PACKAGE_BLUEPRINT.md](docs/PAYMENT_PACKAGE_BLUEPRINT.md): payment methods
- [docs/MODULES.md](docs/MODULES.md): modules (hooks into orders, leads and pages, settings, background jobs, page blocks)

Before anything is installed, Venturi checks the zip: the manifest, a safe file list, PHP that parses, the right namespace, no scripts in the icon, no Composer. You can run the same checks first with `php venturi check my-package.zip`. A package runs PHP on your server, so only upload packages whose code you have read or trust.

## Questions

<details>
<summary><b>Is it really free, for my business and my clients' shops?</b></summary>

Yes. Venturi is free software under the AGPL-3.0: use it, change it, and run it for your shops or your clients' shops, with no fee per funnel, contact or store. If you change Venturi and let other people use your changed version over a network, you must offer them its source code under the same license.

</details>

<details>
<summary><b>What do I need to run it?</b></summary>

PHP 8.3 or newer, MySQL 8.0 or MariaDB 10.6 or newer, Apache, nginx or OpenLiteSpeed, and a cron line. No Node, no Redis, no queue server and no build step, so ordinary shared hosting will do.

</details>

<details>
<summary><b>My payment service isn't on the list. Can I still use it?</b></summary>

Yes. Studio > Payments > **Make one with AI** gives you a guide to hand to an AI assistant with your payment service's documentation. It writes a payment method zip, and you upload it. Until then, cash on delivery and bank transfer (with your own QR code) work anywhere.

</details>

<details>
<summary><b>Can buyers pay without leaving my page?</b></summary>

With Stripe, yes: set **Where buyers pay** to **Right on your order form** and the card fields sit inside your form. Buyers only go elsewhere when their bank asks for a check on its own page, or when they pick a way to pay that has a page of its own, such as FPX. Live payments need https. The other services built in send buyers to their own page. A payment method you add yourself can put its fields on the order form too: the guide for AI covers it.

</details>

<details>
<summary><b>Will my ads still see the sales from iPhones and ad blockers?</b></summary>

Switch on the Meta or TikTok module and each lead and sale is also sent from your server (Meta Conversions API, TikTok Events API), with the same event id as the browser's, so it reaches the ad platform once even when the browser's pixel is blocked. Google Ads counts each sale from the thank-you page, once per order number, with the buyer's email and phone hashed for better matching.

</details>

<details>
<summary><b>Can I sell memberships, monthly courses or payment plans?</b></summary>

Yes. Open a product, choose **Again and again** under How it's paid, and pick how often: every day, week, month or year, until cancelled or for a set number of payments. Start with free days or a different first payment if you like. Venturi charges each renewal itself, so it works with every way to pay: a card saved with Stripe, CHIP, Paystack or Flutterwave is charged on the day, and FPX, e-wallets and bank transfers get an email with a link to pay a few days before. A declined card is tried again and the buyer is emailed a link; still unpaid after the grace days, it ends. Each renewal is an order of its own, with its receipt and invoice. Lock any page to buyers of a product and it opens for them while their subscription runs (or for good, for a product bought once); buyers sign in with a link sent to their email.

</details>

<details>
<summary><b>Can I run shops for clients?</b></summary>

Yes. One install runs several stores, each with its own currency, country, language, time zone, look and orders, on its own domain or under a folder. Give your team the right access: owners, admins, and staff who see orders and contacts only.

</details>

<details>
<summary><b>Can my clients try it before I set it up for them?</b></summary>

Yes. Turn on demo mode on a spare install and anyone can press **Open my demo store**: they get a store of their own with four live funnels and a month of sales, change anything for an hour, and it's removed after. Nobody else sees their store, no emails are sent and nobody's code runs. [docs/DEMO.md](docs/DEMO.md) has the steps.

</details>

<details>
<summary><b>Does Venturi send data anywhere?</b></summary>

No. Venturi doesn't call home. It only talks to the payment services and modules you switch on, and published pages load nothing from other servers unless you add a module, a video or your own code that does, or put Stripe's card fields on your order form.

</details>

<details>
<summary><b>Do I need a cache plugin or a CDN?</b></summary>

No cache plugin: Publish already turns each page into a ready-made file, the order form included, so a visit costs 0 database queries. On LiteSpeed servers, LSCache has nothing to add for the same reason. A CDN works well: pictures, scripts and fonts are sent with a one-year cache header, so the CDN keeps them. Pages themselves go out uncached on purpose, so every visit can keep the ad click (fbclid, ttclid, UTM tags) and be counted; they answer from your server in under a millisecond anyway. Behind Cloudflare or a load balancer, turn on `TRUST_PROXY` (see [Install](#install)).

</details>

<br>

<picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/band-07-dark.svg"><img src=".github/readme/band-07-light.svg" width="830" alt="Section 7 of 7: Install"></picture>

## Install

**What you need**

- PHP 8.3 or newer with `pdo_mysql`, `curl`, `openssl`, `sodium` and `mbstring`. `gd` (resized WebP pictures) and `zip` (uploading packages) are recommended.
- MySQL 8.0 or newer, or MariaDB 10.6 or newer (the job queue uses `SKIP LOCKED`).
- Every push runs the checks on GitHub with PHP 8.3, 8.4 and 8.5, against MySQL 8.4 and MariaDB 10.6, 11.4 and 11.8.
- Apache (the `.htaccess` files are included), nginx or OpenLiteSpeed.
- A cron job, or another way to run the background worker (below).
- To upload big pictures, downloads or backups through Studio, raise PHP's `upload_max_filesize` and `post_max_size` (many hosts start at 2 MB and 8 MB), and nginx's `client_max_body_size` (1 MB unless set). A file bigger than the server takes gets a clear message saying so.

**Steps**

1. Download [venturi.zip](https://github.com/zaimzamzuri/venturi/releases/latest/download/venturi.zip) from the latest release and unzip it on your server (each release also has `venturi-X.Y.Z.zip` and a `SHA256SUMS` file), or `git clone` the repository.
2. Point your site's web root at the `public/` folder. If your host can't do that, put Venturi in the web root: the included `.htaccess` sends visitors to `public/` and blocks every other folder.
3. Create an empty database and a user for it.
4. Open your site in a browser. The installer checks the server, then asks for the database details, your first store (name, currency, country, time zone) and your account. It writes `config.php` for you.
5. Add the background worker, which sends emails, ad events and webhooks:

   ```
   * * * * * php /path/to/venturi/venturi worker
   ```

   Or run `php venturi worker --forever` as a service.

**Without a browser.** Scripts and hosting panels can install from the command line instead of step 4:

```sh
php venturi install --url=https://shop.example.com --db-name=shop --db-user=shop --db-pass=SECRET \
  --name="Aina Rahman" --email=aina@example.com --password=SECRET --store="Glow Lab" \
  --currency=MYR --country=MY --timezone=Asia/Kuala_Lumpur
```

`--db-host` (127.0.0.1) and `--db-port` (3306) are optional. To keep passwords off the command line, where other users of the server can see them, add `--stdin` and send any of the values as JSON on standard input, such as `{"db_pass": "...", "password": "..."}`. It checks the server and the values first, says what's wrong for each, and writes `config.php` only when everything is in place. An `https://` address is kept: signing in from another address doesn't change it.

### In one click

- **On your own server, with [Project OWN (Open Web Node)](https://zaimzamzuri.my/project-own/)** 0.31.0 or newer, a free, open-source server panel. Add a site, pick Venturi from its one-click PHP apps and give a store name and an owner email. It checks the release zip against a pinned SHA-256, installs with Venturi's own installer, keeps the code, settings and orders beside the public folder where the web server can't reach them, and runs the background jobs every minute. The owner's password is shown once. A staging copy of the shop gets its own database and address. From 0.33.0 on, it updates your shop in one click too.
- **On a Windows PC, with [OWN DevKit](https://zaimzamzuri.my/own-devkit/)** 0.21.0 or newer, a free, portable web development kit. Make a new project from the Venturi template: it downloads the newest release, checks it against the release's `SHA256SUMS`, installs it with the kit's MariaDB and keeps the owner's sign-in in the project's notes. The background worker runs whenever the project runs.

### On cPanel hosting

Venturi runs on ordinary cPanel hosting, with the tools cPanel already has. These steps were tried on a real shared cPanel account (CloudLinux, LiteSpeed, MySQL 8.4, behind Cloudflare) on 5 December 2026: install, pictures, a cash-on-delivery order, the cron worker and http-to-https all worked.

1. **PHP version:** choose PHP 8.3 or newer and tick `pdo_mysql`, `curl`, `openssl`, `sodium` and `mbstring` (and `gd` and `zip`) where you can pick extensions.
   - *Select PHP Version* (CloudLinux) sets the version for **the whole account**: every site on it moves with it, so check your other sites run on 8.3 first.
   - *MultiPHP Manager* sets it per domain.
   - Don't pick a version for one folder with an `AddHandler` line in `.htaccess`. That version comes without the extensions you ticked, and a mistyped handler shows your PHP files to visitors as plain text.
2. **Files:** in *File Manager*, upload [venturi.zip](https://github.com/zaimzamzuri/venturi/releases/latest/download/venturi.zip) and choose *Extract*. You get a `venturi` folder.
3. **Address:**
   - For an addon domain or a subdomain, set its *Document Root* (under *Domains*) to the `public` folder inside `venturi`.
   - Many hosts only allow document roots inside `public_html`. Extract the zip there, then use `public_html/venturi/public`. Venturi's `.htaccess` files keep every folder but `public` out of reach.
   - For the main domain, whose root is `public_html`, move everything inside `venturi/` up into `public_html`: the included `.htaccess` sends visitors to `public/`.
4. **Database:** in *MySQL Database Wizard*, make a database and a user with *All privileges*. cPanel puts your account name in front of both (such as `myacct_shop`): use the full names.
5. **Install:** open the site. The installer checks the server; the database host is `localhost`.
6. **Worker:** in *Cron Jobs*, add a job for *Once Per Minute* and paste the line Studio shows in *Settings › System*.
   - Studio names the command-line PHP of the version your site runs, such as `/usr/local/bin/php` or `/opt/alt/php83/usr/bin/php`.
   - On cPanel, a plain `php` in cron is often PHP's web build (`php-cgi`). Venturi 0.9.0 and newer hand themselves over to the command-line PHP beside it, so `php …/venturi worker` works too.
   - *Settings › System* says when the worker last ran.
7. **Behind Cloudflare:** add `define('TRUST_PROXY', true);` to `config.php`, so Venturi sees each buyer's address instead of Cloudflare's. *Settings › System* reminds you when it's missing. With Cloudflare's SSL/TLS mode on *Full* or *Full (strict)*, *Send http:// visitors to https://* works in one step, with no loop.

To update later, upload the new zip, extract it into a folder of its own, and copy its files over the old ones in *File Manager*, keeping `config.php`, `storage/` and `public/media/`.

For nginx, use a server block like this:

```nginx
server {
    server_name shop.example.com;
    root /var/www/venturi/public;
    index index.php;

    # Uploads in Studio (pictures, downloads, backups): nginx refuses bodies over 1 MB unless told.
    # Keep it in step with PHP's post_max_size.
    client_max_body_size 64m;

    location / {
        try_files $uri /index.php$is_args$args;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }

    # Pictures, fonts, styles and scripts never change under the same address: keep them a year.
    location ~* \.(?:woff2|svg|css|js|webp|jpe?g|png|gif|avif)$ {
        add_header Cache-Control "public, max-age=31536000, immutable";
        add_header X-Content-Type-Options nosniff;
        try_files $uri =404;
    }

    gzip on;
    gzip_types text/css application/javascript image/svg+xml application/json;

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}
```

On a port other than 80 or 443, also set the address in `config.php`, for example `define('APP_URL', 'http://shop.example.com:8080');`. Debian's and Ubuntu's nginx don't pass the port on to PHP.

**On OpenLiteSpeed**, turn on *Rewrite* and *Auto Load from .htaccess* in the virtual host (most OpenLiteSpeed panels already do). Venturi then works with the web root at `public/` or at the Venturi folder: the private folders stay blocked, as on Apache. Two more settings, tested with OpenLiteSpeed 1.9.5 and LiteSpeed's PHP 8.4:

- In *Server Configuration > External App > lsphp*, set *Persistent Connection* to *No* (`persistConn 0`). With it on, OpenLiteSpeed 1.9.5 left some PHP requests unanswered on our test box once about 10 visitors arrived together, even for a one-line PHP file, and more over HTTPS: over HTTP/3, 219 of 400 visits to the Studio sign-in page in one run. With it off, every request was answered, over HTTP, HTTPS and HTTP/3, and a published page answered in 0.80 ms (about 0.2 ms more than with it on).
- OpenLiteSpeed reads only the rewrite rules from `.htaccess`, so give pictures, fonts, styles and scripts their one-year cache header in the virtual host's settings (`vhconf.conf`, with the web root at `public/`):

  ```
  context /assets/ {
    location                $DOC_ROOT/assets/
    allowBrowse             1
    enableExpires           0
    extraHeaders            <<<END_extraHeaders
  set Cache-Control "public, max-age=31536000, immutable"
  set X-Content-Type-Options nosniff
    END_extraHeaders
  }

  context /media/ {
    location                $DOC_ROOT/media/
    allowBrowse             1
    enableExpires           0
    extraHeaders            <<<END_extraHeaders
  set Cache-Control "public, max-age=31536000, immutable"
  set X-Content-Type-Options nosniff
    END_extraHeaders
  }
  ```

**HTTPS, HTTP/2 and HTTP/3** need nothing from Venturi. Put your certificate on the server (OpenLiteSpeed: on the listener, and turn on HTTP/3 there if you like) and Venturi sees the https: its cookies are marked Secure and its links say https. We tested sign-in, orders, downloads and 400 visitors 10 at a time over HTTP/2 and over HTTP/3, on OpenLiteSpeed, and a buyer in Chrome on Windows over HTTP/3: sales page, order form, upsell, thank-you page and Studio, every file over HTTP/3. Two things to do:

- Send `http://` visitors on to `https://`: turn on *Send http:// visitors to https://* in Studio's *Settings > System*, or use your hosting panel's switch. Once a site is on https, Venturi marks its visitor cookies Secure, and browsers don't keep those over plain http. Venturi's switch moves pages and Studio only: forms and payment notices sent to an http address still arrive.
- Added the certificate after publishing? Sign in to Studio once at the `https://` address, or set the address in *Settings > System*. Venturi publishes your pages again, so their canonical and share links say https. Turn on *Keep this address* there and signing in from an IP address or another name never changes it.

**Behind Cloudflare, another CDN or a load balancer,** add `define('TRUST_PROXY', true);` to `config.php`. Venturi then takes the buyer's real address and https from the proxy's headers (`CF-Connecting-IP`, `X-Forwarded-For`, `X-Forwarded-Proto`), so Meta and TikTok can match buyers by their real address and the limits against abuse (such as 40 checkout tries per address in 10 minutes) count each buyer on their own instead of everyone behind one proxy address. Only turn it on when every visitor reaches your server through the proxy: otherwise anyone could send a made-up address. Pictures, scripts and fonts already carry a one-year cache header for the CDN to keep; leave pages uncached, so each visit keeps its ad click and gets counted.

**Keep `config.php` private and backed up.** Its `APP_KEY` unlocks the payment keys Venturi stores: a copy of the database is useless without it. The **Backups** module (Studio > Modules) takes care of this: its sealed copies carry the key, so restoring one on a new install switches that install to the shop's key, and saved payment keys and passwords keep working. Keep the passphrase somewhere safe: without it, nobody can open a sealed copy, us included.

## Update

**On [Project OWN](https://zaimzamzuri.my/project-own/) 0.33.0 or newer,** it's one click on the site's page. A safety copy is taken first, your shop stays open, and the version before comes back by itself if the new one doesn't work.

**Anywhere else,** replace every file except `config.php`, `storage/` and `public/media/`. Unpack the new zip on your server (your hosting panel's file manager can), then copy its files over the old ones there. Sending them one by one over FTP takes minutes, and your shop is between two versions all that time.

Database changes wait until all their files are there. Then they run by themselves on the next visit that reaches PHP (an order, Studio or the cron worker), one visit at a time, and published pages are written again in the background with the new design.

## Command line

```
php venturi worker            run due background jobs (cron, every minute)
php venturi worker --forever  keep running them (as a service)
php venturi migrate           apply database changes now
php venturi publish           write every live page again
php venturi password EMAIL    set a new password for an account
php venturi status            versions, waiting jobs and database changes
php venturi key               a new random APP_KEY
php venturi check FILE.zip    check a package before uploading it
php venturi backup [--files]  make a backup now (with the Backups module on)
php venturi restore FILE --yes  put a backup back: a database .sql or a pictures-and-files .zip
php venturi demo setup|status|sweep|new|reset --yes  the public demo (docs/DEMO.md)
php venturi install --url=... --db-name=... ...  install without a browser (see Install)
php venturi address [URL]     the site's address, for a new domain or a copy (pages are published again)
```

## Checks

```
php tests/run.php
VENTURI_TEST_DB=venturi_tests php tests/run.php
```

The first form checks what needs no database: money, phone numbers, translations, every built-in package, the upload checks, and that the guides for AI match the code. The first also tests two-step codes against the RFC 6238 examples and the split-test numbers against known values. The second also runs whole sales (cash on delivery and online payments), discount codes, background jobs, modules, publishing, finishing a left order, confirming and returns, reminder emails, two-step sign-in, affiliates, backups with restores, undoing them and sending copies to an S3 stand-in that checks each signature, tax, invoices and MyInvois e-invoices, courier bookings and tracking, ad spend imports and pulls, subscriptions (renewals charged and declined, reminders, payment plans paid off, cancelling, refunds and members signing in), the chat sales page (answers left off until they're finished, questions kept without contact details, teaching it from Studio), AI answers on the owner's key (both API formats, prices filled in, replies naming an amount the shop doesn't state held back, failures kept from buyers, daily, visitor and spend limits with the owner told once, a made-up chat so far dropped, search by meaning), Stripe's card fields on the order form (paid, declined and tried again, a price changed meanwhile, a notice that arrives before the buyer is back), and the public demo (each visitor's store built, refused what's shared, removed with nothing left behind), against stand-ins for those services, in an empty database of its own: 1182 checks in all. It refuses the shop's database and any database holding tables it didn't make.

## Security

- Payment keys and other secrets are encrypted with libsodium, using the `APP_KEY` in `config.php`.
- Published pages carry a strict Content-Security-Policy: inline scripts are allowed by their hash only, and outside addresses only when a module or your own code needs them.
- Studio forms are protected against cross-site requests, sign-in and checkout are rate-limited, and API keys are stored as keyed hashes.
- Two-step sign-in uses standard 6-digit codes (TOTP, RFC 6238): each code works once, recovery codes are stored as hashes, and turning it on signs out every other device.
- The address used in emailed links, such as download links in receipts, is the one a signed-in Studio user reached the site at: a request with a made-up host name can't change it.

Please report security problems privately (on GitHub: Security > Report a vulnerability), not in a public issue.

## License

Venturi is free software under the [GNU Affero General Public License v3.0](LICENSE). You can use it, change it, and run it for your shops or your clients' shops. If you change Venturi and let other people use your changed version over a network, you must offer them its source code under the same license.

<div align="center">
<br>

<a href="https://zaimzamzuri.my/venturi/"><img src="public/assets/favicon.svg" width="72" height="72" alt="Venturi"></a>

**Narrow the path. Speed up the sale.**<br>Your pages, your orders, your server: free, fast, and yours to change.

**[Get Venturi](#install)** · [Website](https://zaimzamzuri.my/venturi/) · [Every feature](#every-feature)

<br>
<sub>More free tools by zaimzamzuri: <a href="https://zaimzamzuri.my/project-own/">Project OWN (Open Web Node)</a> · <a href="https://zaimzamzuri.my/own-devkit/">OWN DevKit</a> · <a href="https://zaimzamzuri.my/launch-x/">LaunchX</a> · <a href="https://zaimzamzuri.my/riftline/">Riftline</a> · <a href="https://zaimzamzuri.my/oled-saver/">OLED Saver</a> · <a href="https://zaimzamzuri.my/dns-picker/">DNS Picker</a> · <a href="https://zaimzamzuri.my/">All projects</a></sub>
</div>
