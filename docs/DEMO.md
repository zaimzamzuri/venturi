# The public demo

Venturi can run as a public demo: anyone presses **Open my demo store** on the sign-in page and gets a
store of their own, already full of a month of sales, for an hour. They can change anything in it: the
pages in the editor, the products, the funnels, the wording, the look. Nobody else sees their store, and
when the hour is up it's removed with every row, page and picture it had.

It's how Venturi's own live demo runs, and you can run one too, to show clients or a team what Venturi
does before they install it.

**Use a separate install for the demo, with its own database and its own address** (for example
`demo.example.com`). Never turn demo mode on for a shop that sells: it refuses changes to payment
settings, sends no emails and calls no outside services.

## Set it up

1. Install Venturi as usual (see [Install](../README.md#install)), on its own database.
2. Add one line to `config.php`:

   ```php
   define('DEMO_MODE', true);
   ```

   Two more are optional:

   ```php
   define('DEMO_MINUTES', 60);  // how long each demo store lives: 10 to 1440 minutes (60 if left out)
   define('DEMO_MAX', 200);     // how many demo stores may run at once (200 if left out)
   ```

3. Get the install ready:

   ```sh
   php venturi demo setup
   ```

   This makes the demo account and turns on what's worth trying: test payments, cash on delivery and
   bank transfer, and the Discount codes, Unfinished order reminders, Affiliates, Ad spend and ROAS, and
   Invoices modules.
   Every other payment method is turned off, and so are Backups, Webhooks and the API. If the first
   store has no funnels yet, it fills it with the demo kit too, so the sign-in page has a showcase
   behind it.

4. Run the background worker every minute, as for any install:

   ```
   * * * * * php /path/to/venturi/venturi worker
   ```

   Besides its usual work, it removes the demo stores whose time is up.

Then open `/studio/login`. Visitors see **Open my demo store**; your own account signs in under
**Team sign-in**.

## What each visitor gets

A store called Glow Lab, a skincare shop, with:

- **Four live funnels:** a sales page with an order bump, an upsell and a downsell, and a split test on
  the sales page; a cash-on-delivery order form; a membership with 7 free days and members-only pages
  that unlock week by week; and a free guide that collects leads.
- **A month of history:** orders paid online, by bank transfer and cash on delivery (some confirmed,
  some returned), visits and conversions for every page, split-test results, subscriptions (on free days, running, late
  on payment and cancelled), discount codes in use, affiliates with their sales, and ad spend from Meta, TikTok and Google
  matched to the orders it brought in.
- **Five products and two discount codes,** with pictures.

Their pages are live at `/try-xxxxxx/...` (each store has its own folder), so they can open them as a
buyer, buy with a test payment or cash on delivery, and see the order arrive in Studio.

## What the demo does differently

| | In the public demo |
|---|---|
| Payment methods and modules | Their settings can't be changed, and they can't be uploaded, removed or switched on and off: they're shared by every visitor. |
| Team, email settings, system settings, the account | Can't be changed. |
| Stores | Each visitor sees only their own store and can't add another. |
| Custom code | Refused in Settings. A custom code block on a page shows a note instead of running, so nobody's script runs on a page someone else opens. Custom CSS still works. |
| Emails | None are sent (they'd go to made-up buyers). |
| Outside services | None are called: no ad platforms, couriers, MyInvois or webhooks. |
| Pictures | Up to 3 MB each, 40 per store. Files for sale (digital products) can't be uploaded. |
| Pages | Every live page has a ribbon saying it's a demo store, is never indexed by search engines, and `robots.txt` asks them to stay out. |
| Limits | 6 new demo stores per address per hour, and 1,500 Studio saves per address per hour. When `DEMO_MAX` stores are running, new visitors are asked to try again in a few minutes. |
| Statistics | The system page shows no failed jobs or activity, and the account page no recent activity, as these are shared. |

Everything else works as on any install: the editor, publishing, products, orders, discount codes,
affiliates, ad spend imports, invoices, wording, the look.

These rules also apply to your own account while demo mode is on. To change a payment method's settings,
for example, remove `DEMO_MODE` from `config.php`, make the change, and put it back.

## Commands

```
php venturi demo status       how many demo stores are running, and when the next one is removed
php venturi demo setup        get the install ready (safe to run again)
php venturi demo sweep        remove the stores whose time is up now (the worker does this every minute)
php venturi demo new          build one demo store from the command line, to check the kit
php venturi demo reset --yes  remove every demo store now, visitors' too
```

## What's kept

Each demo store lives in the same database as the rest, marked with the time it's removed. When it's
removed, every row of it goes, in every table, modules' tables included, with its published pages and
its pictures. The demo account's activity is removed a day later. To slow down floods, Venturi keeps a
count per address for an hour, in its `throttle` table, as it does for sign-ins.

Visitors all use the same demo account, so it has a long random password nobody knows; they get in only
through the button, and each one's browser session is tied to the store it opened.
