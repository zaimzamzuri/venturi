<?php
// Google Analytics 4 and Google Ads conversions through the Google tag (gtag.js), on every
// published page. Each store has its own IDs.
//
// Analytics: page views, view_item on sales and landing pages, begin_checkout on the order form,
// generate_lead when a lead form is sent, purchase on the thank-you page.
// Google Ads: a purchase conversion with the order's value and number (Google counts an order
// number once, so a reload of the thank-you page doesn't count twice), and a lead conversion.
// The buyer's email and phone go hashed with the purchase (enhanced conversions).

declare(strict_types=1);

namespace Pkg\Google;

use Venturi\Countries;
use Venturi\Db;

final class Module extends \Venturi\Module
{
    /**
     * Google Ads also pings the Google site of the buyer's country (www.google.com.my). A content
     * security policy can't say "every Google country", so the store's country is allowed.
     */
    private const GOOGLE = [
        'MY' => 'com.my', 'SG' => 'com.sg', 'ID' => 'co.id', 'TH' => 'co.th', 'PH' => 'com.ph', 'VN' => 'com.vn', 'BN' => 'com.bn',
        'KH' => 'com.kh', 'IN' => 'co.in', 'PK' => 'com.pk', 'BD' => 'com.bd', 'LK' => 'lk', 'HK' => 'com.hk', 'TW' => 'com.tw',
        'JP' => 'co.jp', 'KR' => 'co.kr', 'AU' => 'com.au', 'NZ' => 'co.nz', 'AE' => 'ae', 'SA' => 'com.sa', 'QA' => 'com.qa',
        'KW' => 'com.kw', 'EG' => 'com.eg', 'MA' => 'co.ma', 'NG' => 'com.ng', 'KE' => 'co.ke', 'ZA' => 'co.za', 'GH' => 'com.gh',
        'GB' => 'co.uk', 'IE' => 'ie', 'FR' => 'fr', 'DE' => 'de', 'NL' => 'nl', 'BE' => 'be', 'ES' => 'es', 'IT' => 'it', 'PT' => 'pt',
        'CH' => 'ch', 'AT' => 'at', 'SE' => 'se', 'NO' => 'no', 'DK' => 'dk', 'FI' => 'fi', 'PL' => 'pl', 'TR' => 'com.tr', 'CA' => 'ca',
        'MX' => 'com.mx', 'BR' => 'com.br', 'AR' => 'com.ar', 'CL' => 'cl', 'CO' => 'com.co', 'PE' => 'com.pe',
    ];

    public function fields(): array
    {
        return [
            ['key' => 'measurement_id', 'label' => 'Google Analytics measurement ID', 'type' => 'text', 'placeholder' => 'G-ABC123XYZ9',
                'help' => 'Google Analytics › Admin › Data streams › your website: the Measurement ID. Leave it empty if you only want Google Ads.'],
            ['key' => 'ads_id', 'label' => 'Google Ads tag ID', 'type' => 'text', 'placeholder' => 'AW-123456789',
                'help' => 'Google Ads › Goals › Conversions › your purchase conversion › Set up the tag yourself: the AW- number in send_to (before the slash).'],
            ['key' => 'purchase_label', 'label' => 'Purchase conversion label', 'type' => 'text', 'placeholder' => 'AbC-D_efG-h12_34-567',
                'help' => 'From the same send_to: the part after the slash.'],
            ['key' => 'lead_label', 'label' => 'Lead conversion label', 'type' => 'text', 'placeholder' => 'XyZ-1_abC-d23',
                'help' => 'Only if you made a conversion for leads (a lead form sent): the part after the slash in its send_to.'],
        ];
    }

    public function ready(): ?string
    {
        $ga = trim($this->setting('measurement_id'));
        $ads = trim($this->setting('ads_id'));
        if ($ga === '' && $ads === '') {
            return 'Add your Google Analytics measurement ID, your Google Ads tag ID, or both.';
        }
        if ($ga !== '' && !self::isGa($ga)) {
            return 'The measurement ID starts with G-, like G-ABC123XYZ9.';
        }
        if ($ads !== '' && !self::isAds($ads)) {
            return 'The Google Ads tag ID is AW- and digits, like AW-123456789.';
        }
        foreach (['purchase_label' => 'purchase', 'lead_label' => 'lead'] as $key => $what) {
            $l = trim($this->setting($key));
            if ($l !== '' && !self::isLabel($l)) {
                return "The $what conversion label is letters, digits, - and _ only (the part after the slash, without it).";
            }
        }
        return null;
    }

    public function boot(): void
    {
        $this->on('page.head', fn(string $html, array $page) => $html . $this->tag($page));
        $this->on('page.csp', function (array $csp, array $page) {
            [$ga, $ads] = $this->ids($page['store']);
            if ($ga === '' && $ads === '') {
                return $csp;
            }
            // From Google's content security policy guide for the Google tag.
            $csp['script'][] = 'https://*.googletagmanager.com';
            $csp['connect'][] = 'https://*.googletagmanager.com';
            if ($ga !== '') {
                array_push($csp['connect'], 'https://*.google-analytics.com', 'https://*.analytics.google.com');
            }
            if ($ads !== '') {
                array_push($csp['script'], 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://www.google.com');
                array_push($csp['connect'], 'https://www.googleadservices.com', 'https://www.google.com', 'https://google.com', 'https://googleads.g.doubleclick.net', 'https://*.doubleclick.net');
                $tld = self::GOOGLE[strtoupper((string) $page['store']['country'])] ?? '';
                if ($tld !== '') {
                    $csp['connect'][] = 'https://www.google.' . $tld;
                }
                $csp['frame'][] = 'https://td.doubleclick.net';
                $csp['frame'][] = 'https://www.googletagmanager.com';
            }
            return $csp;
        });
    }

    private function tag(array $page): string
    {
        $store = $page['store'];
        [$ga, $ads] = $this->ids($store);
        if (($ga === '' && $ads === '') || !empty($page['preview'])) {
            return '';
        }
        $kind = (string) ($page['step']['kind'] ?? '');
        $order = $page['order'] ?? null;
        $currency = (string) $store['currency'];
        $purchase = $ads !== '' ? trim($this->setting('purchase_label', '', $store)) : '';
        $lead = $ads !== '' ? trim($this->setting('lead_label', '', $store)) : '';

        $js = 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());';
        foreach (array_filter([$ga, $ads]) as $id) {
            $js .= 'gtag("config",' . self::js($id) . ($id === $ads ? ',{allow_enhanced_conversions:true}' : '') . ');';
        }

        if (in_array($kind, ['sales', 'landing', 'checkout'], true)) {
            $data = ['currency' => $currency, 'items' => [['item_name' => (string) $page['step']['name']]]];
            if ($p = $this->mainProduct($page['step'])) {
                $value = self::major((int) $p['price_minor'], $currency);
                $data = ['currency' => $currency, 'value' => $value, 'items' => [['item_id' => (string) $p['id'], 'item_name' => (string) $p['name'], 'price' => $value, 'quantity' => 1]]];
            }
            $js .= 'gtag("event",' . ($kind === 'checkout' ? '"begin_checkout"' : '"view_item"') . ',' . self::js($data) . ');';
        }
        if (is_array($order) && in_array($order['status'], ['paid', 'fulfilled', 'awaiting'], true)) {
            $value = self::major((int) $order['total_minor'], (string) $order['currency']);
            $country = (string) (($order['address']['country'] ?? '') ?: $store['country']);
            $who = array_filter(['sha256_email_address' => self::hash(self::email((string) $order['email'])),
                'sha256_phone_number' => self::hash(self::phone((string) $order['phone'], $country))]);
            if ($who) {
                $js .= 'gtag("set","user_data",' . self::js($who) . ');';
            }
            if ($ga !== '') {
                $items = [];
                foreach ($order['items'] as $i) {
                    $items[] = array_filter(['item_id' => $i['product_id'] ? (string) $i['product_id'] : null, 'item_name' => (string) $i['name'],
                        'price' => self::major((int) $i['unit_minor'], (string) $order['currency']), 'quantity' => (int) $i['qty']], fn($v) => $v !== null);
                }
                $data = ['send_to' => $ga, 'transaction_id' => (string) $order['number'], 'value' => $value, 'currency' => (string) $order['currency'],
                    'shipping' => self::major((int) ($order['shipping_minor'] ?? 0), (string) $order['currency']), 'items' => $items];
                if ((string) ($order['coupon'] ?? '') !== '') {
                    $data['coupon'] = (string) $order['coupon'];
                }
                $js .= 'gtag("event","purchase",' . self::js($data) . ');';
            }
            if ($purchase !== '') {
                $js .= 'gtag("event","conversion",' . self::js(['send_to' => $ads . '/' . $purchase, 'value' => $value,
                    'currency' => (string) $order['currency'], 'transaction_id' => (string) $order['number']]) . ');';
            }
        }

        // A lead form being sent: Analytics' generate_lead and the lead conversion. The page moves on
        // right away, so the hits go with transport "beacon".
        $leadJs = ($ga !== '' ? 'gtag("event","generate_lead",{send_to:' . self::js($ga) . ',transport_type:"beacon"});' : '')
            . ($lead !== '' ? 'gtag("event","conversion",{send_to:' . self::js($ads . '/' . $lead) . ',transport_type:"beacon"});' : '');
        if ($leadJs !== '') {
            $js .= 'document.addEventListener("submit",function(e){var f=e.target;if(!f||!f.action||f.action.indexOf("/_v/optin/")<0)return;' . $leadJs . '},true);';
        }
        // The chat (page.js sends vt:track): chat_start, chat_answer, and working_lead when a buyer
        // opens WhatsApp or email from it to reach a person. Never what the buyer typed.
        if ($ga !== '') {
            $js .= 'document.addEventListener("vt:track",function(e){var d=e.detail||{},n={ChatStart:"chat_start",ChatAnswer:"chat_answer",Contact:"working_lead"}[d.name];'
                . 'if(n)gtag("event",n,Object.assign({send_to:' . self::js($ga) . '},d.data||{}));});';
        }

        return '<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($ga !== '' ? $ga : $ads) . '"></script><script>' . $js . '</script>';
    }

    // ---- Studio -----------------------------------------------------------------------------------

    public function panel(): string
    {
        $store = current_store();
        [$ga, $ads] = $this->ids($store);
        $purchase = trim($this->setting('purchase_label'));
        $lead = trim($this->setting('lead_label'));
        $li = fn(bool $on, string $title, string $text) => '<li class="' . ($on ? '' : 'opt') . '">' . icon($on ? 'check' : 'info', 'sm')
            . '<span><b>' . $title . '</b> <span class="muted">' . $text . '</span></span></li>';

        $h = '<section class="card"><div class="card-head"><div><h2 class="h3">How it\'s set up</h2><div class="sub">For ' . e($store['name']) . '</div></div></div><div class="card-body"><ul class="ticks syschecks">';
        $h .= $li($ga !== '', 'Google Analytics', $ga !== '' ? 'page views, views of the offer, the order form, leads and sales with their value and items' : 'add the measurement ID above');
        $h .= $li($ads !== '' && $purchase !== '', 'Google Ads sales', $ads === '' ? 'add the tag ID and the purchase conversion label above'
            : ($purchase !== '' ? 'each sale counts with its value, and the buyer\'s email and phone (hashed) help Google match it to an ad click' : 'add the purchase conversion label, or Google Ads won\'t see sales'));
        $h .= $li($ads !== '' && $lead !== '', 'Google Ads leads', $ads !== '' && $lead !== '' ? 'each lead form sent counts' : 'optional: add a lead conversion label');
        $h .= '</ul><p class="small muted" style="margin-top:14px">To check it, open your page with Google Tag Assistant (tagassistant.google.com): it lists each event as it fires.</p></div></section>';
        return $h;
    }

    // ---- Helpers ----------------------------------------------------------------------------------

    /** [measurement ID, Google Ads tag ID] for a store, each '' when missing or mistyped. */
    private function ids(array $store): array
    {
        $ga = strtoupper(trim($this->setting('measurement_id', '', $store)));
        $ads = strtoupper(trim($this->setting('ads_id', '', $store)));
        return [self::isGa($ga) ? $ga : '', self::isAds($ads) ? $ads : ''];
    }

    private static function isGa(string $v): bool
    {
        return (bool) preg_match('/^G-[A-Z0-9]{4,16}$/i', $v);
    }

    private static function isAds(string $v): bool
    {
        return (bool) preg_match('/^AW-\d{6,15}$/i', $v);
    }

    private static function isLabel(string $v): bool
    {
        return (bool) preg_match('/^[\w-]{4,60}$/', $v);
    }

    private static function hash(string $v): string
    {
        return $v === '' ? '' : hash('sha256', $v);
    }

    /** Google's rules for enhanced conversions: lower case, no spaces; dots in a gmail.com name removed. */
    private static function email(string $v): string
    {
        $v = strtolower(trim($v));
        if (!filter_var($v, FILTER_VALIDATE_EMAIL)) {
            return '';
        }
        [$name, $domain] = explode('@', $v, 2);
        return in_array($domain, ['gmail.com', 'googlemail.com'], true) ? str_replace('.', '', $name) . '@' . $domain : $v;
    }

    /** E.164 with the plus ("+60123456789"): a local "012-345 6789" gets the buyer's or the store's code. */
    private static function phone(string $v, string $country): string
    {
        $d = Countries::intl($v, $country);
        return strlen($d) >= 8 ? '+' . $d : '';
    }

    private static function major(int $minor, string $currency): float
    {
        return round($minor / 10 ** \Venturi\Money::decimals($currency), 3);
    }

    private static function js(mixed $v): string
    {
        return (string) json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
