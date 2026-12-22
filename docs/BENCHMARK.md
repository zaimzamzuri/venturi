# Venturi next to WordPress + WooCommerce

One test server, one product, both shops measured the same way on 5 December 2026. This page lists how, so you can
check it or run it yourself.

## What was compared

| | Venturi | WordPress + WooCommerce |
|:---|:---|:---|
| Version | 0.1.0 | WordPress 7.1.5, WooCommerce 11.3.1 |
| Look | Venturi's demo sales funnel | Twenty Twenty-Five 1.5, the default theme |
| Extras | none | none: no other plugins, no page cache (as it comes) |
| Product | Glow Serum 30 ml, RM49.90 (was RM69.90), the same 9 KB WebP picture | the same |
| Payment and delivery | cash on delivery, flat delivery fee | WooCommerce's built-in cash on delivery, a flat delivery fee |
| Page your ad opens | the published sales page | the product page |
| Where the buyer orders | the published order form | the checkout, with the serum in the cart |

Both ran on the same machine at the same time: Debian 13 in WSL on an AMD Ryzen 7 5700X3D, nginx 1.26.3, one
PHP 8.4.28 PHP-FPM pool for both (Debian's defaults: 5 workers, OPcache on), MariaDB 11.8.9.

To keep WordPress's numbers steady, two settings that only make it faster were used: WP-Cron off
(`DISABLE_WP_CRON`, so visits don't start background requests) and outside HTTP calls blocked
(`WP_HTTP_BLOCK_EXTERNAL`). The WordPress and WP-CLI downloads matched their published checksums, and
`wp core verify-checksums` and `wp plugin verify-checksums woocommerce` passed.

## Results

### On the server

| | Venturi sales page | WordPress product page | Venturi order form | WordPress checkout |
|:---|---:|---:|---:|---:|
| Time to first byte (median of 500) | **0.6 ms** | 122 ms | **0.6 ms** | 98 ms |
| Visitors answered per second, 10 at once | **6,126** | 33 | **6,170** | 44 |
| Database queries per visit | **0** | 100 | **0** | 87 |
| Memory per visit | **0.38 MB** | 13.0 MB | **0.38 MB** | 13.0 MB |
| PHP files loaded per visit | **2** | 1,487 | **2** | 1,476 |

### On the buyer's phone (first visit)

| | Venturi sales page | WordPress product page | Venturi order form | WordPress checkout |
|:---|---:|---:|---:|---:|
| Files downloaded | **4** | 46 | **4** | 74 |
| Data transferred | **123 KB** | 293 KB | **120 KB** | 980 KB |
| JavaScript | **1 file, 12 KB** | 24 files, 132 KB | **1 file, 12 KB** | 61 files, 823 KB |
| Files from other servers | **0** | 1 (an emoji picture) | **0** | 0 |
| Main content shows (LCP), Slow 4G, 4x slower CPU | **1.40 s** | 5.71 s | **1.16 s** | 10.43 s |
| Layout shift (CLS) | 0.00 | 0.00 | 0.01 | 0.00 |

Google counts a page as good when LCP is 2.5 s or less and CLS 0.1 or less.

Venturi's two columns here were measured again on 22 December 2026 with Venturi 0.12.0, because its pages have
gained features since: with 0.1.0 they were 110 and 107 KB, with 4 KB of script. WordPress's are from 5 December. The
order form is Venturi's own, with a payment method that sends the buyer to the payment service (or cash on delivery).
If you turn on Stripe's card form on the order form, Stripe's own script and card fields come on top: about 2.3 MB
the first time, all from Stripe, loaded after everything else, once the buyer comes near the payment part.

The server's side was measured again too: still 0 database queries, 2 PHP files and 0.38 MB (0.39 MB for the order
form), and no slower. That table keeps the numbers of the day both shops ran side by side.

### Every page of the buyer's journey

The head-to-head covers the two pages both shops have. A Venturi funnel has two more after the order: the one-time
offer (upsell) and the thank-you page. All four, measured the same way on 5 December 2026 with Venturi 0.8.2 and its
demo funnel:

| | Sales page | Order form | Upsell | Thank-you page |
|:---|---:|---:|---:|---:|
| Time to first byte (median of 500) | **0.54 ms** | **0.54 ms** | **0.51 ms** | **7.24 ms** |
| Main content shows (LCP), Slow 4G, 4x slower CPU | **1.38 s** | **1.11 s** | **1.02 s** | **0.96 s** |
| Layout shift (CLS) | **0.00** | **0.01** | **0.00** | **0.00** |

The first three are files written when you press Publish. The thank-you page is different for every order (it shows
what this buyer bought and how they pay), so it runs PHP and reads the order from the database. In 0.8.1 that took
12.6 ms; 0.8.2 starts payment methods and modules from a list kept ready on disk instead of reading their files and
asking the database for each one, which brings it to 7.2 ms. Any request that runs PHP gains the same: one that does
nothing else (an address with no page) went from 8.6 ms to 3.8 ms.

The layout shift comes from the font. Until Archivo arrives the phone draws text in its own Arial or Roboto, and in
0.8.1 that text took a different amount of room, so the thank-you page moved by 0.09 when Archivo swapped in. 0.8.2
sizes the stand-in to match Archivo at each weight the pages use, and separately for the figures 0 to 9, which are
wider in Archivo. The order form's 0.01 is one line in its narrow order summary: "Light, fast to absorb," is 128.1 px
wide in Archivo and 126.7 px in the stand-in, and the column is 127.9 px, so that line breaks one word earlier
once Archivo arrives. Pick the System font and there is no swap at all.

Don't add these up into one time for the whole journey: between pages the buyer reads, fills in the form and
decides, and those pauses are theirs.

### Size

| | Venturi | WordPress + WooCommerce |
|:---|---:|---:|
| Download | **1.3 MB** (the zip, Venturi 0.12.0) | 49.5 MB (33.7 + 15.8, the two zips) |
| Unpacked | **3.4 MB, 303 files** (162 PHP, Venturi 0.12.0) | 159 MB, 9,239 files (5,174 PHP) |
| Database tables | **41** (30, and 11 for the built-in modules) | 52 |

### With a page cache

Many WordPress shops add a page-cache plugin. To see what that changes, the same WordPress site was also served
through nginx's own full-page cache, which works the way those plugins do: it saves each page's HTML and hands it
out without running PHP, and skips the cart, checkout, account pages and anyone with something in the cart.

| | WordPress product page, cached | WordPress checkout, cached |
|:---|---:|---:|
| Time to first byte (median of 500) | 0.25 ms | 98 ms (the cache skips it) |
| Visitors answered per second, 10 at once | 5,427 | not measured (the cache skips it) |
| Main content shows (LCP), Slow 4G, 4x slower CPU | 5.69 s | not measured (the cache skips it) |

So a cache makes the WordPress product page answer as fast as Venturi's, a little faster in fact. It can't help the
checkout, which is different for every cart, and the buyer's phone still downloads the same 46 files.
Venturi's order form is a ready-made file like its sales page, so both answer in under a millisecond without a
cache to set up.

## How each number was taken

- **Time to first byte:** 20 warm-up requests, then 500 requests one after another with curl over the server's own
  network (no internet in between), median of `time_starttransfer`. It shows the work each app does, not the
  distance to your visitors.
- **Visitors per second:** ApacheBench, 10 at a time, no keep-alive: `ab -n 20000 -c 10` for Venturi,
  `-n 2000` for the WordPress product page and `-n 1000` for its checkout (with the cart's cookies). No failed
  requests in any run.
- **Database queries:** MariaDB's own `Questions` counter before and after 100 visits, minus what reading the
  counter adds.
- **Memory and PHP files:** measured inside PHP-FPM with OPcache warm, at the end of each request:
  `memory_get_peak_usage()` and `count(get_included_files())`. For WordPress a must-use plugin did this, for
  Venturi an `auto_prepend_file`; both were removed before the timing runs.
- **Phone:** Chrome with a 412 px wide phone screen in a fresh profile each time (empty cache). Files and data from the
  browser's Resource Timing (each address counted once, compressed size as sent). LCP and CLS from a Chrome
  performance trace with the Slow 4G network profile and the processor slowed 4 times, cache bypassed (Venturi's on
  22 December: the browser's own paint and layout-shift records under the same profile, median of 5 visits). For the
  WordPress checkout the serum was put in the cart first, without loading any page assets.
- These are lab measurements on one machine with one product, not data from real visitors. Your hosting, theme,
  plugins and visitors' connections all change the numbers.

## Run it yourself

1. Install both on the same server, behind the same web server and PHP-FPM pool. For WordPress:
   `wp core download`, `wp core install`, `wp rewrite structure '/%postname%/'`,
   `wp plugin install woocommerce --activate`, `wp option update woocommerce_coming_soon no`, then create the
   product. On Debian's nginx add `fastcgi_param HTTP_HOST $http_host;` for WordPress, or it redirects forever on a
   port other than 80.
2. Time each page: `for i in $(seq 500); do curl -s -o /dev/null -w '%{time_starttransfer}\n' URL; done | sort -n | sed -n 250p`
3. Load: `ab -q -n 2000 -c 10 URL` (add `-H "Cookie: ..."` with the cart's cookies for the checkout).
4. Queries: `mysql -N -e "SHOW GLOBAL STATUS LIKE 'Questions'"` before and after 100 visits.
5. Phone: Chrome DevTools, phone screen, Slow 4G, 4x CPU slowdown, Performance panel, reload with an empty cache.

The page cache used for the cached runs:

```nginx
fastcgi_cache_path /var/cache/nginx/wp levels=1:2 keys_zone=WP:10m inactive=60m;
# in the server block:
set $skip 0;
if ($request_method = POST) { set $skip 1; }
if ($query_string != "") { set $skip 1; }
if ($request_uri ~* "/(cart|checkout|my-account)/") { set $skip 1; }
if ($http_cookie ~* "wordpress_logged_in|woocommerce_items_in_cart|wp_woocommerce_session") { set $skip 1; }
# in the PHP location:
fastcgi_cache WP;
fastcgi_cache_key "$scheme$request_method$host$request_uri";
fastcgi_cache_valid 200 60m;
fastcgi_cache_bypass $skip;
fastcgi_no_cache $skip;
fastcgi_ignore_headers Cache-Control Expires Set-Cookie;
```
