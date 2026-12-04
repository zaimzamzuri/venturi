# Venturi

**Sales funnels and checkout you own.** Build the path from ad to sale: a sales page, an order form, one-click upsells and a thank-you page. Take payments with the services your buyers already trust, and keep every page, order and contact on your own server.

Open source (AGPL-3.0). Plain PHP and MySQL: nothing to install but PHP, and it runs on ordinary hosting.

---

## Why Venturi

- **Pages stay fast when an ad sends a crowd.** When you publish, Venturi writes each page as a ready-made file. Visitors get that file straight away: no database, no session, no framework in the way.
- **Sell in the way your buyers pay.** Stripe, PayPal, CHIP, Bayarcash, Mollie, Razorpay, Xendit, Paystack, Flutterwave, Mercado Pago and Square are built in, plus cash on delivery and bank transfer. If a service is missing, add it as a zip (an AI can write it for you, see below).
- **More from every buyer.** Order bumps on the order form, then one-click upsells and downsells after it. With Stripe, CHIP, Paystack and Flutterwave, a buyer who paid by card says yes to an upsell without typing the card again.
- **Your ads learn who buys.** Switch on Meta, TikTok or Google and every lead and sale is sent from your server as well as from the browser, so ad blockers and iPhones don't hide them, and each one is counted once.
- **Every word is yours.** Every text a buyer reads can be reworded, per store. Buyer pages come in English, Bahasa Melayu, Bahasa Indonesia, Spanish, Portuguese, French and German. Add your own CSS, scripts and tracking code to a store or to one page.
- **No surprises with money.** A payment counts only when the payment service confirms exactly the amount and currency of that order, and a sale counts once, however many times the service confirms it.
- **Your data stays with you.** Venturi doesn't call home. It only talks to the payment services and modules you switch on.

## What's inside

**Flows and pages**
- Start from a template: a sales page and checkout, a checkout with upsells, a one-page order form (made for cash on delivery), a lead magnet, an event sign-up, or an empty page.
- A visual editor with 18 blocks: headlines, text, pictures, video, benefits, reviews, a guarantee, questions, a price box, a countdown, buttons, the order form, a sign-up form, yes/no buttons for upsells, order details for the thank-you page, spacing and custom code.
- Seven colour themes and four font styles, set per store.
- Split tests: up to four versions of a page, each visitor keeps seeing the same one, and Studio compares views and sales.
- Several stores in one install, each on its own domain or under its own path.

**Checkout and orders**
- Order form with the fields you choose (phone, email, address), an order bump and discount codes.
- Physical and digital products: stock, flat delivery fees with free delivery over an amount you set, and download links for files.
- Orders to ship, mark sent with a tracking number, refund from Studio (where the payment service supports it), and unfinished orders to follow up on WhatsApp.
- Receipts by email (SMTP or PHP mail), always sent in the background so a slow mail server never slows a checkout.
- Contacts from every order and lead form, with tags and where they came from (UTM tags, Facebook, TikTok and Google click ids). Download them for your email tool or ad audiences at any time.

**Modules** (switch on what you need, in Studio > Modules)
- Meta Pixel and Conversions API, TikTok Pixel and Events API, Google Analytics and Google Ads.
- Discount codes, a WhatsApp chat button, webhooks (Zapier, Make, n8n or your own app) and a developer API with private keys.

**Team**
- Owners, admins and staff. Staff see orders and contacts only.

## Payment methods

| Method | Where | One-click upsells | Refund from Studio |
|---|---|---|---|
| Stripe | Wherever Stripe works; cards and the methods you turn on in Stripe | Yes | Yes |
| PayPal | 25 currencies | | Yes |
| CHIP | Malaysia: FPX, cards, e-wallets | Yes | Yes |
| Bayarcash | Malaysia: FPX, DuitNow and the channel you pick | | |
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

Every online method sends the buyer to the payment service's own secure page, so card details never touch your server.

## Add your own payment method or module

A package is a small folder, zipped: `venturi.json`, `gateway.php` (a payment method) or `module.php` (a module), and `icon.svg`. Upload the zip in Studio > Payments or Studio > Modules.

You don't have to write it yourself. Studio > Payments > **Make one with AI** gives you a guide to paste into any AI assistant together with the payment service's documentation; the AI writes the package and you upload the zip. The same guides are here:

- [docs/PAYMENT_PACKAGE_BLUEPRINT.md](docs/PAYMENT_PACKAGE_BLUEPRINT.md): payment methods
- [docs/MODULES.md](docs/MODULES.md): modules (hooks into orders, leads and pages, settings, background jobs, page blocks)

Before anything is installed, Venturi checks the zip: the manifest, a safe file list, PHP that parses, the right namespace, no scripts in the icon, no Composer. You can run the same checks first with `php venturi check my-package.zip`. A package runs PHP on your server, so only upload packages whose code you have read or trust.

## Requirements

- PHP 8.3 or newer with `pdo_mysql`, `curl`, `openssl`, `sodium` and `mbstring`. `gd` (resized WebP pictures) and `zip` (uploading packages) are recommended.
- MySQL 8.0 or newer, or MariaDB 10.6 or newer (the job queue uses `SKIP LOCKED`).
- Apache (the `.htaccess` files are included) or nginx.
- A cron job, or another way to run the background worker (below).

## Install

1. Upload the Venturi folder to your server, or clone it.
2. Point your site's web root at the `public/` folder. If your host can't do that, put Venturi in the web root: the included `.htaccess` sends visitors to `public/` and blocks every other folder.
3. Create an empty database and a user for it.
4. Open your site in a browser. The installer checks the server, then asks for the database details, your first store (name, currency, country, time zone) and your account. It writes `config.php` for you.
5. Add the background worker, which sends emails, ad events and webhooks:

   ```
   * * * * * php /path/to/venturi/venturi worker
   ```

   Or run `php venturi worker --forever` as a service.

For nginx, use a server block like this:

```nginx
server {
    server_name shop.example.com;
    root /var/www/venturi/public;
    index index.php;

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

**Keep `config.php` private and backed up.** Its `APP_KEY` unlocks the payment keys Venturi stores: a copy of the database is useless without it.

## Update

Replace every file except `config.php`, `storage/` and `public/media/`, then open Studio. Database changes run by themselves, and published pages are written again in the background with the new design.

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
```

## Checks

```
php tests/run.php
VENTURI_TEST_DB=venturi_tests php tests/run.php
```

The first form checks what needs no database: money, phone numbers, translations, every built-in package, the upload checks, and that the guides for AI match the code. The second also runs whole sales (cash on delivery and online payments), discount codes, background jobs, modules and publishing, in an empty database of its own. It refuses the shop's database and any database holding tables it didn't make.

## Security

- Payment keys and other secrets are encrypted with libsodium, using the `APP_KEY` in `config.php`.
- Published pages carry a strict Content-Security-Policy: inline scripts are allowed by their hash only, and outside addresses only when a module or your own code needs them.
- Studio forms are protected against cross-site requests, sign-in and checkout are rate-limited, and API keys are stored as keyed hashes.

Please report security problems privately (on GitHub: Security > Report a vulnerability), not in a public issue.

## License

Venturi is free software under the [GNU Affero General Public License v3.0](LICENSE). You can use it, change it, and run it for your shops or your clients' shops. If you change Venturi and let other people use your changed version over a network, you must offer them its source code under the same license.
