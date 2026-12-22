<?php
// The order form on checkout pages, the price worked out on the server (never trusted from the
// page), and the order details on thank-you pages.

declare(strict_types=1);

namespace Venturi;

final class Checkout
{
    /** A checkout step's settings with defaults. */
    public static function settings(array $step): array
    {
        return json_col($step['settings'] ?? null) + ['products' => [], 'bump' => null, 'bump_text' => '', 'phone' => 'required', 'email' => 'required',
            'address' => 'auto', 'coupons' => false, 'methods' => [], 'button' => ''];
    }

    /** The ways to pay a checkout step offers: its own choice of them, else every one that's on. */
    public static function methods(array $step, array $gateways): array
    {
        $only = (array) self::settings($step)['methods'];
        return $only ? array_values(array_filter($gateways, fn($g) => in_array($g['id'], $only, true))) : $gateways;
    }

    /**
     * The payment methods whose own form shows on this page's order form (card fields right here):
     * none when every order form among $blocks sends buyers to the service's page.
     */
    public static function onPage(array $blocks, array $ctx): array
    {
        if (!array_filter($blocks, fn($b) => ($b['t'] ?? '') === 'checkout' && ($b['d']['pay'] ?? 'auto') !== 'away')) {
            return [];
        }
        return array_values(array_filter(self::methods($ctx['step'], $ctx['gateways'] ?? []), fn($g) => !empty($g['on_page'])));
    }

    /** The order form (the "Order form" block). */
    public static function form(array $d, array $ctx): string
    {
        $step = $ctx['step'];
        $s = self::settings($step);
        $store = $ctx['store'];
        $cur = $store['currency'];
        $t = fn(string $k) => e(Lang::t($k, $ctx));
        $products = array_values(array_filter(array_map(fn($id) => $ctx['products'][(int) $id] ?? null, (array) $s['products']), fn($p) => $p && $p['active']));
        $preview = !empty($ctx['preview']);
        if (!$products) {
            return $preview ? '<div class="w text"><div class="pv-empty"><b>The order form shows here.</b><br>Pick what it sells in this step\'s settings (Products).</div></div>' : '';
        }
        $bump = $s['bump'] ? ($ctx['products'][(int) $s['bump']] ?? null) : null;
        $methods = self::methods($step, $ctx['gateways'] ?? []);
        // Card fields right here, for methods that can, unless this form sends buyers to the service's page.
        $here = ($d['pay'] ?? 'auto') === 'away' ? [] : array_filter(array_column($methods, 'on_page', 'id'));
        $shipping = $store['settings']['shipping'] ?? [];
        $dec = Money::decimals($cur);
        $num = fn(int $minor) => '<span class="num">' . e(money($minor, $cur)) . '</span>';
        // Tax: each product's rate for the live total, and the row's name ("SST 8%", or "SST" when the rates differ).
        $tax = Tax::of($store);
        $taxOf = fn(array $p) => ($tax['on'] ? ' data-tax="' . Tax::rate($store, $p) . '"' : '') . ($here && Subscriptions::repeats($p) ? ' data-repeats' : '');
        $rates = array_unique(array_map(fn($p) => Tax::rate($store, $p), array_merge($products, $bump ? [$bump] : [])));
        $taxName = $tax['name'] . (count($rates) === 1 && (!$tax['shipping'] || reset($rates) === $tax['rate']) ? ' ' . Tax::pct((int) reset($rates)) : '');
        // Repeating products: today's price in the total, and how it repeats under the name. Renewals
        // are emailed, so an email is asked for.
        $today = fn(array $p) => Subscriptions::todayPrice($p);
        $every = fn(array $p) => Subscriptions::repeats($p) ? '<small class="every">' . e(Subscriptions::priceLine($p, $cur, $ctx)) . '</small>' : '';
        if (array_filter(array_merge($products, $bump ? [$bump] : []), [Subscriptions::class, 'repeats'])) {
            $s['email'] = 'required';
        }

        $h = '<div class="w co-wrap">' . (($d['heading'] ?? '') !== '' ? '<h2>' . Blocks::inline($d['heading']) . '</h2>' : '')
            . '<form class="co" method="post" action="' . e(site_path('_v/checkout/' . (int) $step['id'])) . '" data-checkout data-busy'
            . ' data-cur="' . e($cur) . '" data-dec="' . $dec . '" data-sym="' . e(Money::symbol($cur)) . '" data-locale="' . e($store['locale'] ?: 'en') . '"'
            . ' data-msg-pay="' . $t('The payment didn\'t go through. Try again or pick another way to pay.') . '" data-msg-start="' . $t('Could not start the payment. Try again or pick another way to pay.') . '"'
            . ' data-msg-gone="' . $t('Sorry, this is sold out.') . '" data-msg-fields="' . $t('Please check the highlighted fields.') . '"'
            . ' data-msg-name="' . $t('Enter your name.') . '" data-msg-email="' . $t('Enter a valid email.') . '" data-msg-phone="' . $t('Enter your phone number.') . '" data-msg-addr="' . $t('Enter your delivery address.') . '"'
            . ' data-msg-code="' . $t('That code isn\'t valid.') . '" data-msg-method="' . $t('Pick a way to pay.') . '"'
            . ' data-msg-cod="' . $t('Cash on delivery isn\'t available for this order. Please pick another way to pay.') . '"'
            . ($here ? ' data-msg-total="' . $t('The total is now %s. Please check your order, then press the button again.') . '" data-msg-many="' . $t('Too many tries. Wait a minute, then try again.') . '"'
                . (self::offersFollow($step) ? ' data-offers' : '') : '')
            . ' data-ship="' . (int) ($shipping['flat'] ?? 0) . '" data-free="' . (int) ($shipping['free_over'] ?? 0) . '" data-address="' . e($s['address']) . '"' . Tax::formData($store) . '>'
            . '<input type="hidden" name="v" value="' . (int) ($ctx['variant_id'] ?? 0) . '">';

        // What they're buying.
        if (count($products) > 1) {
            $h .= '<fieldset class="co-pick"><legend>' . $t('Choose your option') . '</legend>';
            foreach ($products as $i => $p) {
                $h .= '<label class="pick"><input type="radio" name="product" value="' . (int) $p['id'] . '" data-price="' . $today($p) . '" data-kind="' . e($p['kind']) . '"' . $taxOf($p) . ($i === 0 ? ' checked' : '') . '>'
                    . ($p['image'] ? '<img src="' . e(Media::url($p['image'], 480)) . '" alt="" loading="lazy">' : '<span class="dot"></span>')
                    . '<span class="nm"><b>' . e($p['name']) . '</b>' . ($p['compare_minor'] ? '<small>' . e(Blocks::save($p)) . '</small>' : '') . $every($p) . '</span>'
                    . '<span class="pr">' . $num($today($p)) . ($p['compare_minor'] ? '<s>' . e(money($p['compare_minor'], $cur)) . '</s>' : '') . '</span></label>';
            }
            $h .= '</fieldset>';
        } else {
            $p = $products[0];
            $h .= '<input type="hidden" name="product" value="' . (int) $p['id'] . '" data-price="' . $today($p) . '" data-kind="' . e($p['kind']) . '"' . $taxOf($p) . '>'
                . '<div class="co-item">' . ($p['image'] ? '<img src="' . e(Media::url($p['image'], 480)) . '" alt="" loading="lazy">' : '')
                . '<span class="nm"><b>' . e($p['name']) . '</b>' . ($p['description'] ? '<small>' . e(str_limit((string) $p['description'], 110)) . '</small>' : '') . $every($p) . '</span>'
                . '<span class="pr">' . $num($today($p)) . ($p['compare_minor'] ? '<s>' . e(money($p['compare_minor'], $cur)) . '</s>' : '') . '</span></div>';
        }

        // Who they are.
        $opt = ' <i>(' . $t('optional') . ')</i>';
        $h .= '<fieldset class="co-fields"><legend>' . $t('Your details') . '</legend>'
            . '<label class="f"><span>' . $t('Full name') . '</span><input name="name" autocomplete="name" required maxlength="160"></label>';
        if ($s['phone'] !== 'off') {
            $h .= '<label class="f"><span>' . $t('Phone') . ($s['phone'] === 'optional' ? $opt : '') . '</span><input name="phone" type="tel" autocomplete="tel" inputmode="tel" maxlength="40"' . ($s['phone'] === 'required' ? ' required' : '') . '></label>';
        }
        if ($s['email'] !== 'off') {
            $h .= '<label class="f"><span>' . $t('Email') . ($s['email'] === 'optional' ? $opt : '') . '</span><input name="email" type="email" autocomplete="email" maxlength="190"' . ($s['email'] === 'required' ? ' required' : '') . '></label>';
        }
        $h .= '</fieldset>';

        // Where it goes.
        if ($s['address'] !== 'off') {
            $h .= '<fieldset class="co-address" data-address-fields><legend>' . $t('Delivery address') . '</legend>'
                . '<label class="f"><span>' . $t('Address') . '</span><input name="line1" autocomplete="address-line1" maxlength="190" data-req></label>'
                . '<label class="f"><span>' . $t('Apartment, unit, floor') . $opt . '</span><input name="line2" autocomplete="address-line2" maxlength="190"></label>'
                . '<div class="two"><label class="f"><span>' . $t('Postcode') . '</span><input name="postcode" autocomplete="postal-code" maxlength="20" data-req></label>'
                . '<label class="f"><span>' . $t('City') . '</span><input name="city" autocomplete="address-level2" maxlength="120" data-req></label></div>'
                . '<div class="two"><label class="f"><span>' . $t('State / region') . '</span><input name="state" autocomplete="address-level1" maxlength="120"></label>'
                . '<label class="f"><span>' . $t('Country') . '</span><select name="country" autocomplete="country">' . Countries::options($store['country']) . '</select></label></div>'
                . '</fieldset>';
        }

        // The extra offer (order bump).
        if ($bump && $bump['active']) {
            $h .= '<label class="co-bump"><input type="checkbox" name="bump" value="1" data-price="' . $today($bump) . '" data-kind="' . e($bump['kind']) . '"' . $taxOf($bump) . '>'
                . '<span class="box" aria-hidden="true"></span><span class="txt"><b>' . e(sprintf(Lang::t('Yes, add %s for %s', $ctx), $bump['name'], Subscriptions::repeats($bump) ? Subscriptions::priceLine($bump, $cur, $ctx) : money($bump['price_minor'], $cur))) . '</b>'
                . (($s['bump_text'] ?? '') !== '' ? '<small>' . Blocks::inline((string) $s['bump_text']) . '</small>' : '') . '</span>'
                . ($bump['image'] ? '<img src="' . e(Media::url($bump['image'], 480)) . '" alt="" loading="lazy">' : '') . '</label>';
        }

        if ($s['coupons'] && Packages::on('coupons')) {
            $h .= '<details class="co-coupon"><summary>' . $t('Have a discount code?') . '</summary><div class="row"><input name="coupon" maxlength="40" autocomplete="off" aria-label="' . $t('Discount code') . '">'
                . '<button type="button" class="btn ghost" data-coupon="' . e(site_path('_v/coupon/' . (int) $step['id'])) . '">' . $t('Apply') . '</button></div><p class="co-msg" data-coupon-msg></p></details>';
        }

        // How they pay.
        $h .= '<fieldset class="co-pay"><legend>' . $t('Payment') . '</legend>';
        if (!$methods) {
            $h .= '<p class="co-none">' . ($preview ? 'No payment method is on for ' . e($cur) . ' yet. Turn one on in Studio &rsaquo; Payments.' : $t('Payments are not available right now.')) . '</p>';
        }
        foreach ($methods as $i => $g) {
            $h .= '<label class="paym"><input type="radio" name="method" value="' . e($g['id']) . '"' . ($i === 0 ? ' checked' : '') . ' required>'
                . '<span class="ic">' . $g['icon'] . '</span><span class="nm"><b>' . e($g['label']) . '</b>' . ($g['hint'] !== '' ? '<small>' . e($g['hint']) . '</small>' : '') . '</span><span class="radio" aria-hidden="true"></span></label>';
            if (isset($here[$g['id']])) {
                $h .= self::payForm($g, $i === 0, $preview);
            }
        }
        $h .= '</fieldset>';

        // The total.
        $h .= '<div class="co-sum" aria-live="polite">'
            . '<div class="r"><span>' . $t('Subtotal') . '</span><span data-sum="sub"></span></div>'
            . '<div class="r" data-row="ship" hidden><span>' . $t('Delivery') . '</span><span data-sum="ship"></span></div>'
            . '<div class="r" data-row="disc" hidden><span>' . $t('Discount') . '</span><span data-sum="disc"></span></div>'
            . ($tax['on'] ? '<div class="r" data-row="tax" hidden><span>' . e($tax['included'] ? sprintf(Lang::t('Includes %s', $ctx), $taxName) : $taxName) . '</span><span data-sum="tax"></span></div>' : '')
            . '<div class="r tot"><span>' . $t('Total') . '</span><span data-sum="total">' . e(money($today($products[0]), $cur)) . '</span></div></div>'
            . '<div class="hp" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>'
            . ($here ? '<p class="co-alert" role="alert" data-pay-msg hidden></p>' : '')
            . '<button class="btn lg block" type="submit"' . (!$methods ? ' disabled' : '') . '><span>' . e(($d['button'] ?? '') ?: Lang::t('Complete my order', $ctx)) . '</span>'
            . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13m-5-5.5L18.5 12 13 17.5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>'
            . '<p class="co-secure"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>'
            . (($d['note'] ?? '') !== '' ? e($d['note']) : $t('Secure checkout. Your details are encrypted.')) . '</p>'
            . '</form></div>';
        return $h;
    }

    /**
     * The place for a payment method's own form, under its name. pay.js draws the form when the buyer
     * gets near it; without scripts the place stays away (page.css) and the button goes to the service's page.
     */
    private static function payForm(array $g, bool $first, bool $preview): string
    {
        $wait = '<span class="ph" aria-hidden="true"><i></i><i></i><i></i></span>';
        if ($preview) {
            return '<div class="pay-form' . ($first ? '' : ' on') . '">' . ($first ? $wait : '') . '<p class="pv-note">' . e($g['label']) . ': '
                . ($first ? 'the card form shows here on the live page.' : 'the card form opens here when a buyer picks it.') . '</p></div>';
        }
        return '<div class="pay-form" data-pay-form="' . e($g['id']) . '" data-src="' . e($g['on_page']['src']) . '"' . ($g['on_page']['keeps'] ? ' data-keeps' : '')
            . ' data-with="' . e((string) json_encode((object) $g['on_page']['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"' . ($first ? '' : ' hidden') . '>' . $wait . '</div>'
            . ($g['on_page']['test'] !== null ? '<p class="pay-test">Test mode: no real money moves. ' . e($g['on_page']['test']) . '</p>' : '');
    }

    /** Whether one-click offers follow this order form (a card is then kept with the payment service for them). */
    public static function offersFollow(array $step): bool
    {
        $n = Flow::nextStep($step);
        return $n !== null && in_array($n['kind'], ['upsell', 'downsell'], true);
    }

    /**
     * Work out an order from what was sent: the items, prices from the database, delivery, discount.
     * Returns ['items' => [...], 'subtotal', 'shipping', 'discount', 'total', 'physical' => bool, 'coupon' => ?array, 'error' => ?string].
     */
    public static function quote(array $step, array $store, array $in): array
    {
        $s = self::settings($step);
        $allowed = array_map('intval', (array) $s['products']);
        $pid = (int) ($in['product'] ?? 0);
        if (!in_array($pid, $allowed, true)) {
            $pid = $allowed[0] ?? 0;
        }
        $p = Db::one('SELECT * FROM products WHERE id = ? AND store_id = ? AND deleted_at IS NULL AND active = 1', [$pid, $store['id']]);
        if (!$p) {
            return ['error' => 'This product is no longer available.'];
        }
        if ($p['stock'] !== null && (int) $p['stock'] <= 0) {
            return ['error' => 'Sorry, this is sold out.'];
        }
        // A repeating product costs today what its first payment is (nothing during free days).
        $items = [['product_id' => (int) $p['id'], 'kind' => 'main', 'name' => $p['name'], 'qty' => 1, 'unit_minor' => Subscriptions::todayPrice($p), 'total_minor' => Subscriptions::todayPrice($p),
            'tax_bp' => Tax::rate($store, $p), 'ptype' => $p['kind'], 'repeats' => Subscriptions::repeats($p)]];
        if (!empty($in['bump']) && $s['bump']) {
            $b = Db::one('SELECT * FROM products WHERE id = ? AND store_id = ? AND deleted_at IS NULL AND active = 1', [(int) $s['bump'], $store['id']]);
            if ($b && ($b['stock'] === null || (int) $b['stock'] > 0)) {
                $items[] = ['product_id' => (int) $b['id'], 'kind' => 'bump', 'name' => $b['name'], 'qty' => 1, 'unit_minor' => Subscriptions::todayPrice($b), 'total_minor' => Subscriptions::todayPrice($b),
                    'tax_bp' => Tax::rate($store, $b), 'ptype' => $b['kind'], 'repeats' => Subscriptions::repeats($b)];
            }
        }
        $subtotal = array_sum(array_column($items, 'total_minor'));
        $physical = (bool) array_filter($items, fn($i) => $i['ptype'] === 'physical');
        $ship = $store['settings']['shipping'] ?? [];
        $shipping = $physical && (int) ($ship['flat'] ?? 0) > 0 && !((int) ($ship['free_over'] ?? 0) > 0 && $subtotal >= (int) $ship['free_over']) ? (int) $ship['flat'] : 0;
        $discount = 0;
        $coupon = null;
        if ($s['coupons'] && Packages::on('coupons') && trim((string) ($in['coupon'] ?? '')) !== '') {
            $coupon = self::coupon($store, (string) $in['coupon'], $subtotal, $shipping);
            if (is_string($coupon)) {
                return ['error' => $coupon];
            }
            $discount = $coupon['discount'];
        }
        $onShip = ($coupon['kind'] ?? '') === 'shipping';
        $tax = Tax::work($store, $items, $onShip ? 0 : $discount, $shipping, $onShip ? $discount : 0);
        return ['items' => $items, 'subtotal' => $subtotal, 'shipping' => $shipping, 'discount' => $discount, 'tax' => $tax['tax'], 'tax_detail' => $tax['detail'],
            'total' => max(0, $subtotal + $shipping - $discount) + $tax['added'], 'physical' => $physical, 'coupon' => $coupon, 'error' => null,
            'repeats' => (bool) array_filter($items, fn($i) => $i['repeats'])];
    }

    /** A discount code: ['code', 'discount' (minor)] or the reason it doesn't apply. */
    public static function coupon(array $store, string $code, int $subtotal, int $shipping = 0): array|string
    {
        $c = Db::one('SELECT * FROM coupons WHERE store_id = ? AND code = ? AND active = 1', [$store['id'], strtoupper(trim($code))]);
        if (!$c || ($c['ends_at'] && $c['ends_at'] < now()) || ($c['max_uses'] !== null && (int) $c['used'] >= (int) $c['max_uses'])) {
            return 'That code isn\'t valid.';
        }
        if ($subtotal < (int) $c['min_minor']) {
            return sprintf(Lang::t('That code needs an order of at least %s.', $store), money($c['min_minor'], $store['currency']));
        }
        $off = match ($c['kind']) {
            'percent' => (int) round($subtotal * min(100, (int) $c['value']) / 100),
            'shipping' => $shipping,
            default => min($subtotal, (int) $c['value']),
        };
        return ['id' => (int) $c['id'], 'code' => $c['code'], 'discount' => $off, 'kind' => (string) $c['kind']];
    }

    /** Order details on the thank-you page. */
    public static function receipt(array $ctx): string
    {
        $o = $ctx['order'] ?? null;
        $t = fn(string $k) => e(Lang::t($k, $ctx));
        if (!$o) {
            return !empty($ctx['preview'])
                ? '<div class="pv-empty"><b>The buyer\'s order shows here:</b> what they bought, the total, how they paid, download links and payment instructions.</div>'
                : '<p class="muted">' . $t('We couldn\'t find your order on this device, but it went through: check your email for the details.') . '</p>';
        }
        $cur = $o['currency'];
        $rows = '';
        foreach ($o['items'] as $i) {
            $rows .= '<div class="r"><span>' . e($i['name']) . ($i['qty'] > 1 ? ' × ' . (int) $i['qty'] : '') . '</span><span class="num">' . e(money($i['total_minor'], $cur)) . '</span></div>';
        }
        if ((int) $o['shipping_minor'] > 0) {
            $rows .= '<div class="r"><span>' . $t('Delivery') . '</span><span class="num">' . e(money($o['shipping_minor'], $cur)) . '</span></div>';
        }
        if ((int) $o['discount_minor'] > 0) {
            $rows .= '<div class="r"><span>' . $t('Discount') . '</span><span class="num">−' . e(money($o['discount_minor'], $cur)) . '</span></div>';
        }
        if ((int) ($o['tax_minor'] ?? 0) > 0) {
            $rows .= '<div class="r"><span>' . e(Tax::label(json_col($o['tax'] ?? null), $ctx)) . '</span><span class="num">' . e(money((int) $o['tax_minor'], $cur)) . '</span></div>';
        }
        $status = match ($o['status']) {
            'paid', 'fulfilled' => '<span class="badge ok">' . $t('Paid') . '</span>',
            'awaiting' => '<span class="badge wait">' . $t('Awaiting payment') . '</span>',
            default => '<span class="badge">' . $t('Processing') . '</span>',
        };
        $h = '<div class="receipt"><div class="rh"><span>' . $t('Order') . ' <b>#' . (int) $o['number'] . '</b></span>' . $status . '</div>' . $rows
            . '<div class="r tot"><span>' . $t('Total') . '</span><span class="num">' . e(money($o['total_minor'], $cur)) . '</span></div></div>';
        if (($o['instructions'] ?? '') !== '') {
            $h .= '<div class="instructions"><b>' . $t('How to pay') . '</b><p>' . nl2br(e($o['instructions'])) . '</p></div>';
        }
        if (!empty($o['downloads'])) {
            $h .= '<div class="downloads"><b>' . $t('Your downloads') . '</b>';
            foreach ($o['downloads'] as $dl) {
                $h .= '<a class="btn block" href="' . e($dl['url']) . '">' . e($dl['name']) . '</a>';
            }
            $h .= '</div>';
        }
        // Links modules add for the buyer (the Invoices module: "Invoice"), once the order allows it.
        $links = empty($ctx['preview']) && !empty($ctx['store']) ? self::links($o, $ctx['store']) : [];
        if ($links) {
            $h .= '<div class="receipt-links">';
            foreach ($links as $l) {
                $h .= '<a class="btn block" href="' . e($l['url']) . '" target="_blank" rel="noopener">' . e($l['label']) . '</a>';
            }
            $h .= '</div>';
        }
        return $h;
    }

    /** What the receipt.links filter gives for an order: [['label', 'url' (absolute https)]], cleaned. */
    public static function links(array $o, array $store): array
    {
        $out = [];
        foreach ((array) Hooks::filter('receipt.links', [], $o, $store) as $l) {
            $url = (string) ($l['url'] ?? '');
            $label = trim((string) ($l['label'] ?? ''));
            if ($label !== '' && preg_match('#^(https?://|/)#', $url)) {
                $out[] = ['label' => mb_substr($label, 0, 80), 'url' => $url];
            }
        }
        return $out;
    }
}
