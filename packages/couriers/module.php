<?php
// Couriers: book an order's delivery with EasyParcel or Delyva without leaving Studio. The order's
// page shows every courier's price for the parcel (its weight comes from the products, its size
// from the settings), one click books it, and the label opens to print. Once the tracking number
// is in, the order is marked sent with it. The courier's updates (checked: each one is signed) move
// the parcel along, and every few hours the module asks for news itself, for updates that don't
// arrive. Buyers follow their parcel on the store's own tracking page, in its language, and get
// an email once it's on its way. For cash on delivery the courier collects the money: the order is
// marked paid when delivered, or returned when it comes back. Several orders book at once from the
// module's page, or each one automatically once it's ready to send.

declare(strict_types=1);

namespace Pkg\Couriers;

use Venturi\Core;
use Venturi\Countries;
use Venturi\Db;
use Venturi\Lang;
use Venturi\Mailer;
use Venturi\Orders;
use Venturi\Packages;
use Venturi\Publisher;
use Venturi\Settings;
use Venturi\Theme;
use Venturi\Words;

require_once __DIR__ . '/Carriers.php';

final class Module extends \Venturi\Module
{
    public const SERVICES = ['easyparcel' => 'EasyParcel', 'easyparcel_key' => 'EasyParcel', 'delyva' => 'Delyva'];

    /** What a buyer reads for each state of their parcel (app/Lang.php, group "Parcel tracking"). */
    public const HEADLINES = ['booked' => 'Booked: waiting for the courier to pick it up', 'collected' => 'Picked up by the courier', 'transit' => 'On the way',
        'delivery' => 'Out for delivery', 'hold' => 'Delayed: the courier will try again', 'returning' => 'On its way back to us', 'delivered' => 'Delivered',
        'returned' => 'Returned to us', 'cancelled' => 'Cancelled', 'failed' => 'Cancelled'];

    /** The same for the team in Studio: [label, pill tone]. */
    public const PILLS = ['booked' => ['Booked', 'info'], 'collected' => ['Picked up', 'info'], 'transit' => ['On the way', 'info'], 'delivery' => ['Out for delivery', 'info'],
        'hold' => ['Delayed', 'warn'], 'returning' => ['Coming back', 'warn'], 'delivered' => ['Delivered', 'ok'], 'returned' => ['Returned', 'bad'],
        'cancelled' => ['Cancelled', 'plain'], 'failed' => ['Failed', 'bad']];

    /** For tests: "now" in the store's time zone, to pick the collection day. */
    public static ?string $clock = null;

    public function fields(): array
    {
        return [
            ['key' => 'service', 'label' => 'Courier service', 'type' => 'select', 'default' => '',
                'options' => ['' => 'Choose one', 'easyparcel' => 'EasyParcel', 'easyparcel_key' => 'EasyParcel with an API key (older accounts)', 'delyva' => 'Delyva']],
            ['key' => 'ep_client_id', 'label' => 'EasyParcel client ID', 'type' => 'text', 'when' => 'service=easyparcel',
                'help' => 'EasyParcel\'s Developer Hub (developer.easyparcel.com) › Applications › Create New Application. Give it the Redirect URI shown under this form.'],
            ['key' => 'ep_client_secret', 'label' => 'EasyParcel client secret', 'type' => 'secret', 'when' => 'service=easyparcel',
                'help' => 'On the same page. It also proves the tracking updates come from EasyParcel.'],
            ['key' => 'ep_point', 'label' => 'Drop-off point code', 'type' => 'text', 'when' => 'service=easyparcel',
                'help' => 'Only for drop-off services: the point where you hand in parcels. Without it, only pick-up services are offered.'],
            ['key' => 'label', 'label' => 'Label size', 'type' => 'select', 'default' => 'A6', 'when' => 'service=easyparcel', 'options' => ['A6' => 'A6, for label printers', 'A4' => 'A4 paper']],
            ['key' => 'ep_key', 'label' => 'EasyParcel API key', 'type' => 'secret', 'when' => 'service=easyparcel_key', 'help' => 'EasyParcel › Integrations › API.'],
            ['key' => 'ep_demo', 'label' => 'It\'s a demo account\'s key', 'type' => 'toggle', 'default' => '0', 'when' => 'service=easyparcel_key',
                'help' => 'Bookings go to EasyParcel\'s demo: nothing is really sent or charged.'],
            ['key' => 'dv_key', 'label' => 'Delyva API key', 'type' => 'secret', 'when' => 'service=delyva',
                'help' => 'Delyva\'s customer portal › Settings › API Integrations › Add new key. To try it first, sign up at demo.delyva.app: its key works the same way.'],
            ['key' => 'dv_customer', 'label' => 'Delyva customer ID', 'type' => 'text', 'when' => 'service=delyva', 'placeholder' => '12345',
                'help' => 'A number, on the same page (the customer ID, not the user ID).'],
            ['key' => 'dv_company', 'label' => 'Delyva company ID', 'type' => 'text', 'when' => 'service=delyva',
                'help' => 'Optional, on the same page. With it, the buyer\'s tracking page lists every scan.'],
            ['key' => 'dv_secret', 'label' => 'Delyva API secret', 'type' => 'secret', 'when' => 'service=delyva',
                'help' => 'Optional: it\'s read from your account when you press Test connection. It proves the tracking updates come from Delyva.'],
            ['key' => 'from_name', 'label' => 'Send from: name', 'type' => 'text', 'when' => 'service', 'help' => 'Who the courier collects from, as it shows on the label.'],
            ['key' => 'from_company', 'label' => 'Company', 'type' => 'text', 'when' => 'service'],
            ['key' => 'from_phone', 'label' => 'Phone', 'type' => 'text', 'when' => 'service', 'placeholder' => '012-345 6789'],
            ['key' => 'from_email', 'label' => 'Email', 'type' => 'text', 'when' => 'service', 'help' => 'Leave it empty to use the store\'s email.'],
            ['key' => 'from_line1', 'label' => 'Address', 'type' => 'text', 'when' => 'service'],
            ['key' => 'from_line2', 'label' => 'Address, second line', 'type' => 'text', 'when' => 'service'],
            ['key' => 'from_postcode', 'label' => 'Postcode', 'type' => 'text', 'when' => 'service'],
            ['key' => 'from_city', 'label' => 'City', 'type' => 'text', 'when' => 'service'],
            ['key' => 'from_state', 'label' => 'State', 'type' => 'select', 'default' => '10', 'when' => 'service', 'options' => Countries::MY_STATES],
            ['key' => 'weight', 'label' => 'Weight of a product without one (grams)', 'type' => 'text', 'default' => '500', 'when' => 'service',
                'help' => 'A parcel weighs what its products weigh (Products › each product\'s weight). This counts for products without a weight.'],
            ['key' => 'packing', 'label' => 'Packing weight (grams)', 'type' => 'text', 'default' => '0', 'when' => 'service', 'help' => 'Added to every parcel: the box, the bubble wrap.'],
            ['key' => 'size', 'label' => 'Box size (cm)', 'type' => 'text', 'default' => '20 x 15 x 10', 'when' => 'service',
                'help' => 'Length x width x height. You can change it, and the weight, for one order when you book it.'],
            ['key' => 'content', 'label' => 'Contents, for the courier', 'type' => 'text', 'when' => 'service', 'placeholder' => 'Skincare',
                'help' => 'Leave it empty to use the product names.'],
            ['key' => 'choose', 'label' => 'Booking several orders at once, or automatically, uses', 'type' => 'select', 'default' => 'cheapest', 'when' => 'service',
                'options' => ['cheapest' => 'The cheapest courier', 'service' => 'The courier named below (else the cheapest)']],
            ['key' => 'prefer', 'label' => 'Preferred courier', 'type' => 'text', 'when' => 'choose=service', 'placeholder' => 'J&T',
                'help' => 'Part of its name as the price list shows it, like "J&T", "Pos Laju" or "Ninja Van".'],
            ['key' => 'method', 'label' => 'Hand parcels over by', 'type' => 'select', 'default' => 'any', 'when' => 'service',
                'options' => ['any' => 'Pick-up or drop-off', 'pickup' => 'Pick-up only', 'dropoff' => 'Drop-off only']],
            ['key' => 'collect', 'label' => 'Collection day', 'type' => 'select', 'default' => 'auto', 'when' => 'service',
                'options' => ['auto' => 'Today when booked before 12:00, else the next working day', 'next' => 'Always the next working day']],
            ['key' => 'auto', 'label' => 'Book each order automatically', 'type' => 'toggle', 'default' => '0', 'when' => 'service',
                'help' => 'Once it\'s ready to send: paid, or placed with cash on delivery (after the buyer confirms, when confirming is asked). Bookings are paid from your courier account.'],
            ['key' => 'cod', 'label' => 'The courier collects cash on delivery', 'type' => 'toggle', 'default' => '1', 'when' => 'service',
                'help' => 'For cash-on-delivery orders, only couriers that collect cash are offered, and the amount owed goes with the booking.'],
            ['key' => 'cod_paid', 'label' => 'Mark cash-on-delivery orders paid once delivered', 'type' => 'toggle', 'default' => '1', 'when' => 'service'],
            ['key' => 'cod_returned', 'label' => 'Mark them returned when the parcel comes back', 'type' => 'toggle', 'default' => '1', 'when' => 'service',
                'help' => 'Their items go back in stock, and new orders from that phone number show a warning.'],
            ['key' => 'email', 'label' => 'Email buyers their tracking', 'type' => 'select', 'default' => 'booked', 'when' => 'service',
                'options' => ['booked' => 'As soon as it\'s booked', 'collected' => 'When the courier picks it up', '' => 'Don\'t email']],
            ['key' => 'link', 'label' => 'Tracking link on the thank-you page', 'type' => 'toggle', 'default' => '1', 'when' => 'service',
                'help' => 'It opens your own tracking page, in your store\'s language.'],
        ];
    }

    public function ready(): ?string
    {
        $store = current_store();
        return $store ? $this->problem($store) : null;
    }

    /** What stops booking for a store, in a sentence for the owner, or null. */
    public function problem(array $store): ?string
    {
        $s = fn(string $k) => trim($this->setting($k, '', $store));
        $why = match ($s('service')) {
            'easyparcel' => $s('ep_client_id') === '' || $s('ep_client_secret') === '' ? 'Add your EasyParcel client ID and client secret.'
                : (!$this->tokens($store) ? 'Connect your EasyParcel account: the button is under the settings.' : null),
            'easyparcel_key' => $s('ep_key') === '' ? 'Add your EasyParcel API key.' : null,
            'delyva' => $s('dv_key') === '' || !ctype_digit($s('dv_customer')) ? 'Add your Delyva API key and customer ID.' : null,
            default => 'Choose EasyParcel or Delyva.',
        };
        if ($why === null && ($s('from_name') === '' || $s('from_phone') === '' || $s('from_line1') === '' || !preg_match('/^\d{5}$/', $s('from_postcode')) || $s('from_city') === '')) {
            $why = 'Fill in where parcels are sent from: name, phone, address, a 5-digit postcode and city.';
        }
        return $why;
    }

    /** The store's courier service, or null while none is chosen. */
    public function carrier(array $store): ?Carrier
    {
        $s = fn(string $k, string $d = '') => trim($this->setting($k, $d, $store));
        return match ($s('service')) {
            'easyparcel' => new EasyParcel(['client_id' => $s('ep_client_id'), 'client_secret' => $s('ep_client_secret'), 'point' => $s('ep_point'), 'label' => $s('label', 'A6'),
                'tokens' => $this->tokens($store)], fn(array $t) => $this->saveTokens($store, $t)),
            'easyparcel_key' => new EasyParcelKey(['api_key' => $s('ep_key'), 'demo' => $s('ep_demo', '0'), 'point' => $s('ep_point')]),
            'delyva' => new Delyva(['key' => $s('dv_key'), 'customer_id' => $s('dv_customer'), 'company_id' => $s('dv_company')]),
            default => null,
        };
    }

    // ---- EasyParcel's sign-in ("Connect"): its tokens, sealed, per store ---------------------------

    private function tokens(array $store): array
    {
        $t = json_decode((string) Settings::get('couriers_ep_' . (int) $store['id'], ''), true);
        return is_array($t) && !empty($t['access_token']) && ($t['client'] ?? '') === trim($this->setting('ep_client_id', '', $store)) ? $t : [];
    }

    private function saveTokens(array $store, ?array $t): void
    {
        $key = 'couriers_ep_' . (int) $store['id'];
        if ($t === null) {
            Settings::set($key, null);
            return;
        }
        $old = json_decode((string) Settings::get($key, ''), true);
        Settings::set($key, (string) json_encode($t + ['client' => trim($this->setting('ep_client_id', '', $store)), 'since' => is_array($old) ? ($old['since'] ?? now()) : now()]), true);
    }

    private function delyvaSecret(array $store): string
    {
        return trim($this->setting('dv_secret', '', $store)) ?: (string) Settings::get('couriers_dv_' . (int) $store['id'], '');
    }

    /** Where a service sends its tracking updates for this store. */
    public function hookUrl(string $carrier, array $store): string
    {
        return url('_v/couriers/' . $carrier . '/' . (int) $store['id']);
    }

    // ---- Hooks and routes ----------------------------------------------------------------------------

    public function boot(): void
    {
        $auth = ['auth'];
        $admin = ['auth', 'role:admin'];
        $this->get('/_v/track/{token}', fn(string $t) => $this->trackPage($t));
        $this->post('/_v/couriers/easyparcel/{store}', fn(string $s) => $this->hookEasyParcel((int) $s));
        $this->post('/_v/couriers/delyva/{store}', fn(string $s) => $this->hookDelyva((int) $s));
        $this->get('/studio/modules/couriers/connect', fn() => $this->connect(), $admin);
        $this->get('/studio/modules/couriers/callback', fn() => $this->callback(), $admin);
        $this->post('/studio/modules/couriers/disconnect', fn() => $this->disconnect(), $admin);
        $this->post('/studio/modules/couriers/test', fn() => $this->testNow(), $admin);
        $this->post('/studio/modules/couriers/book', fn() => $this->bookMany(), $auth);
        $this->get('/studio/modules/couriers/labels', fn() => $this->labels(), $auth);
        $this->get('/studio/modules/couriers/label/{id}', fn(string $id) => $this->labelOne((int) $id), $auth);
        $this->post('/studio/modules/couriers/order/{id}/quote', fn(string $id) => $this->quoteNow((int) $id), $auth);
        $this->post('/studio/modules/couriers/order/{id}/book', fn(string $id) => $this->bookNow((int) $id), $auth);
        $this->post('/studio/modules/couriers/shipment/{id}/check', fn(string $id) => $this->checkNow((int) $id), $auth);
        $this->post('/studio/modules/couriers/shipment/{id}/cancel', fn(string $id) => $this->cancelNow((int) $id), $auth);

        $this->on('studio.order', fn(string $html, array $o = [], array $store = []) => $html . $this->orderCard($o, $store));
        $this->on('receipt.links', fn(array $links, array $o = [], array $store = []) => $this->receiptLink($links, $o, $store));
        $this->on('order.paid', fn(array $o, $store = null) => $this->whenReady((int) $o['id']));
        $this->on('order.confirmed', fn(array $o, $by = '') => $this->whenReady((int) $o['id']));
        $this->on('order.status', function (array $o, $from = '', $to = '') {
            if ($to === 'paid') {
                $this->whenReady((int) $o['id']); // a bank transfer seen, cash collected before sending
            }
        });
        $this->handle('book', fn(array $p) => $this->bookJob((int) ($p['id'] ?? 0), (string) ($p['by'] ?? '')));
        $this->handle('track', fn(array $p) => $this->trackJob((int) ($p['id'] ?? 0)));
        $this->on('daily', fn() => $this->daily());
    }

    // ---- The parcel ----------------------------------------------------------------------------------

    /** Paid, or to be paid on delivery, and not sent yet: it can be booked. */
    public function bookable(array $o): bool
    {
        return in_array($o['status'], ['awaiting', 'paid'], true) && $o['fulfillment'] !== 'fulfilled' && ($o['status'] === 'paid' || $o['payment_method'] === 'cod');
    }

    /** True when the order has something to deliver (not only downloads). */
    public function physical(int $orderId): bool
    {
        return (bool) Db::value("SELECT 1 FROM order_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.order_id = ? AND COALESCE(p.kind, 'physical') = 'physical' LIMIT 1", [$orderId]);
    }

    /** The order's live booking (not cancelled, not failed), or null. */
    public function active(int $orderId): ?array
    {
        return Db::one("SELECT * FROM shipments WHERE order_id = ? AND status NOT IN ('cancelled', 'failed') ORDER BY id DESC LIMIT 1", [$orderId]);
    }

    /** A cash-on-delivery order that waits for the buyer's yes: when Payments › Cash on delivery asks for it, or the number had parcels sent back. */
    private function mustConfirm(array $o): bool
    {
        if (!Orders::needsConfirming($o)) {
            return false;
        }
        $cod = Packages::on('cod') ? Packages::gateway('cod') : null;
        if ($cod && method_exists($cod, 'asksToConfirm') && $cod->asksToConfirm()) {
            return true;
        }
        $h = Orders::history((string) $o['phone'], (int) $o['id']);
        return $h['returned'] + $h['refused'] > 0;
    }

    /** "20 x 15 x 10" as [length, width, height] in whole centimetres. */
    public static function size(string $text): array
    {
        preg_match_all('/\d+(?:[.,]\d+)?/', $text, $m);
        $n = array_map(fn($v) => max(1, (int) ceil((float) str_replace(',', '.', $v))), array_slice($m[0], 0, 3));
        return count($n) === 3 ? $n : [20, 15, 10];
    }

    /** What the courier needs about an order's parcel (Carriers.php explains the shape). $over: weight_g, size, for this one booking. */
    public function parcel(array $o, array $store, array $over = []): array
    {
        $s = fn(string $k, string $d = '') => trim($this->setting($k, $d, $store));
        $items = Db::all('SELECT i.name, i.qty, i.total_minor, p.weight_g, p.kind FROM order_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.order_id = ? ORDER BY i.id', [$o['id']]);
        $per = max(1, (int) $s('weight', '500'));
        $grams = max(0, (int) $s('packing', '0'));
        $value = 0;
        $names = [];
        foreach ($items as $i) {
            if (($i['kind'] ?? 'physical') !== 'physical' && $i['kind'] !== null) {
                continue;
            }
            $grams += (int) $i['qty'] * ((int) $i['weight_g'] ?: $per);
            $value += (int) $i['total_minor'];
            $names[] = ((int) $i['qty'] > 1 ? (int) $i['qty'] . ' x ' : '') . $i['name'];
        }
        if ((int) ($over['weight_g'] ?? 0) > 0) {
            $grams = (int) $over['weight_g'];
        }
        [$l, $w, $h] = self::size((string) ($over['size'] ?? $s('size', '20 x 15 x 10')));
        $a = is_array($o['address'] ?? null) ? $o['address'] : json_col($o['address'] ?? null);
        $country = strtoupper(trim((string) ($a['country'] ?? '')) ?: (string) ($store['country'] ?? 'MY') ?: 'MY');
        $from = (string) $s('from_state', '10');
        return [
            'from' => ['name' => $s('from_name'), 'company' => $s('from_company'), 'phone' => $s('from_phone'), 'email' => $s('from_email') ?: (string) ($store['email'] ?? ''),
                'line1' => $s('from_line1'), 'line2' => $s('from_line2'), 'postcode' => $s('from_postcode'), 'city' => $s('from_city'), 'state' => $from,
                'state_name' => Countries::MY_STATES[$from] ?? '', 'country' => 'MY'],
            'to' => ['name' => trim((string) $o['name']), 'company' => '', 'phone' => trim((string) $o['phone']), 'email' => trim((string) $o['email']),
                'line1' => trim((string) ($a['line1'] ?? '')), 'line2' => trim((string) ($a['line2'] ?? '')), 'postcode' => trim((string) ($a['postcode'] ?? '')),
                'city' => trim((string) ($a['city'] ?? '')), 'state' => $country === 'MY' ? Countries::myState((string) ($a['state'] ?? '')) : '',
                'state_name' => trim((string) ($a['state'] ?? '')), 'country' => $country],
            'weight_g' => max(1, $grams), 'l' => $l, 'w' => $w, 'h' => $h, 'value_minor' => $value, 'currency' => (string) $o['currency'],
            'content' => mb_substr($s('content') ?: implode(', ', $names), 0, 60) ?: 'Goods', 'cod_minor' => $this->codFor($o, $store),
            'date' => $this->collectDate($store), 'reference' => 'Order ' . $o['number'],
        ];
    }

    /** Cash the courier collects: what's still owed on a cash-on-delivery order, when the courier collects it. */
    private function codFor(array $o, array $store): int
    {
        return $this->setting('cod', '1', $store) === '1' && $o['payment_method'] === 'cod' && $o['status'] === 'awaiting'
            ? max(0, (int) $o['total_minor'] - (int) $o['paid_minor']) : 0;
    }

    /** The collection day (Y-m-d): today before noon on a working day when the settings allow, else the next working day. */
    public function collectDate(array $store): string
    {
        $tz = new \DateTimeZone((string) ($store['timezone'] ?? '') ?: 'Asia/Kuala_Lumpur');
        $now = new \DateTimeImmutable(self::$clock ?? 'now', $tz);
        if ($this->setting('collect', 'auto', $store) === 'auto' && (int) $now->format('G') < 12 && (int) $now->format('N') <= 5) {
            return $now->format('Y-m-d');
        }
        $d = $now->modify('+1 day');
        while ((int) $d->format('N') > 5) {
            $d = $d->modify('+1 day');
        }
        return $d->format('Y-m-d');
    }

    /** What's missing for the courier, in a sentence, or null. */
    private function checkParcel(array $p, Carrier $c): ?string
    {
        $t = $p['to'];
        if ($t['line1'] === '' || $t['postcode'] === '' || $t['city'] === '') {
            return 'The order has no full delivery address (address, postcode and city). Add it in a note to the buyer, or book it on the courier\'s own site.';
        }
        if (preg_replace('/\D+/', '', $t['phone']) === '') {
            return 'The order has no phone number: couriers need one to deliver.';
        }
        if ($t['country'] === 'MY' && !preg_match('/^\d{5}$/', $t['postcode'])) {
            return 'The postcode "' . $t['postcode'] . '" isn\'t a Malaysian postcode (5 digits).';
        }
        if ($c instanceof EasyParcelKey && $t['country'] === 'MY' && $t['state'] === '') {
            return 'EasyParcel needs the state, and "' . $t['state_name'] . '" isn\'t one it knows. Correct the address, or book it on EasyParcel\'s site.';
        }
        return null;
    }

    /** The services that fit: how parcels are handed over, cash on delivery, cheapest first. */
    public function usable(array $list, array $p, array $store, Carrier $c): array
    {
        $method = $this->setting('method', 'any', $store);
        $point = $c instanceof EasyParcel ? trim($this->setting('ep_point', '', $store)) !== '' : true;
        $out = array_values(array_filter($list, function (array $s) use ($method, $point, $p, $c) {
            if (!empty($s['to_point']) || (int) $s['price_minor'] <= 0) {
                return false; // to a pick-up point: the buyer would have to choose one
            }
            $dropOnly = empty($s['pickup']) && !empty($s['dropoff']);
            if (($method === 'pickup' && empty($s['pickup'])) || ($method === 'dropoff' && empty($s['dropoff']))) {
                return false;
            }
            if ($dropOnly && (!$point || ($c instanceof EasyParcelKey && ($s['point'] ?? '') === ''))) {
                return false;
            }
            $cod = (int) $p['cod_minor'];
            return $cod === 0 || (!empty($s['cod']) && ($cod >= (int) $s['cod_min'] || (int) $s['cod_min'] === 0) && ((int) $s['cod_max'] === 0 || $cod <= (int) $s['cod_max']));
        }));
        usort($out, fn($a, $b) => [(int) $a['price_minor'], $a['courier']] <=> [(int) $b['price_minor'], $b['courier']]);
        return $out;
    }

    /** Why no service fits, for the owner. */
    private function noneWhy(array $p, array $store): string
    {
        if ((int) $p['cod_minor'] > 0) {
            return 'No courier here collects cash on delivery of ' . money((int) $p['cod_minor'], $p['currency']) . ' to this address. Turn off "The courier collects cash on delivery" to book it without, or book it on the courier\'s own site.';
        }
        return match ($this->setting('method', 'any', $store)) {
            'pickup' => 'No courier offers a pick-up for this parcel. Allow drop-off in the Couriers settings, or check its weight and size.',
            'dropoff' => 'No courier offers a drop-off for this parcel' . ($this->setting('service', '', $store) === 'easyparcel' && trim($this->setting('ep_point', '', $store)) === '' ? ': add your drop-off point code in the settings.' : '.'),
            default => 'No courier offers this parcel. Check its weight, its size and the address.',
        };
    }

    /** The service to book: the one chosen, or by the settings' rule (the preferred courier, else the cheapest). */
    private function pick(array $list, string $id, array $store, array $p): array
    {
        if (!$list) {
            throw new Refused($this->noneWhy($p, $store));
        }
        if ($id !== '') {
            foreach ($list as $s) {
                if ($s['id'] === $id) {
                    return $s;
                }
            }
            throw new Refused('That courier isn\'t offered for this parcel any more. Get the prices again.');
        }
        $want = strtolower(trim($this->setting('prefer', '', $store)));
        if ($this->setting('choose', 'cheapest', $store) === 'service' && $want !== '') {
            foreach ($list as $s) {
                if (str_contains(strtolower($s['courier'] . ' ' . $s['name']), $want)) {
                    return $s;
                }
            }
        }
        return $list[0];
    }

    // ---- Booking -------------------------------------------------------------------------------------

    /**
     * Book an order's parcel ($serviceId from the price list, or by the settings' rule). Returns the
     * shipment; throws Refused (why not, for the owner) or Busy (try again later).
     */
    public function book(array $o, array $store, string $serviceId = '', array $over = [], string $by = ''): array
    {
        $c = $this->carrier($store);
        if (!$c || ($why = $this->problem($store)) !== null) {
            throw new Refused($why ?? 'Set up the Couriers module first.');
        }
        $lock = 'venturi-ship-' . (int) $o['id'];
        if (!(int) Db::value('SELECT GET_LOCK(?, 8)', [$lock])) {
            throw new Busy('This order is being booked right now.');
        }
        try {
            $o = Orders::find((int) $o['id']) ?? throw new Refused('That order is gone.');
            if ($this->active((int) $o['id'])) {
                throw new Refused('Order #' . $o['number'] . ' is booked already.');
            }
            if (!$this->bookable($o)) {
                throw new Refused($o['fulfillment'] === 'fulfilled' ? 'Order #' . $o['number'] . ' is marked sent already. Mark it not sent first, then book it.'
                    : 'Only orders that are paid, or to be paid on delivery, can be booked.');
            }
            if (!$this->physical((int) $o['id'])) {
                throw new Refused('Order #' . $o['number'] . ' has nothing to deliver.');
            }
            $p = $this->parcel($o, $store, $over);
            if (($bad = $this->checkParcel($p, $c)) !== null) {
                throw new Refused($bad);
            }
            $s = $this->pick($this->usable($c->quote($p), $p, $store, $c), $serviceId, $store, $p);
            $n = (int) Db::value('SELECT COUNT(*) FROM shipments WHERE order_id = ?', [$o['id']]);
            $b = $c->book($p, $s, 'venturi-' . (int) $o['id'] . '-' . ($n + 1));
            $id = Db::insert('shipments', ['store_id' => (int) $store['id'], 'order_id' => (int) $o['id'], 'carrier' => $this->setting('service', '', $store),
                'service_id' => mb_substr((string) $s['id'], 0, 40), 'service' => mb_substr((string) $s['name'], 0, 120), 'courier' => mb_substr((string) ($s['courier'] ?: $c->name()), 0, 80),
                'ref' => mb_substr((string) $b['ref'], 0, 80), 'ref2' => mb_substr((string) ($b['ref2'] ?? ''), 0, 80), 'price_minor' => (int) $b['price_minor'],
                'currency' => substr((string) ($b['currency'] ?: $s['currency']), 0, 3), 'cod_minor' => (int) $p['cod_minor'], 'weight_g' => (int) $p['weight_g'],
                'status' => 'booked', 'status_at' => now(), 'booked_by' => mb_substr($by, 0, 120), 'created_at' => now(), 'updated_at' => now()]);
        } finally {
            Db::value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        $sh = Db::one('SELECT * FROM shipments WHERE id = ?', [$id]);
        $sh = $this->apply($sh, ['awb' => $b['awb'], 'label' => $b['label'], 'tracking_url' => $b['tracking_url']]);
        $this->remember('booked', 'ok', 'Order #' . $o['number'] . ': booked with ' . $sh['courier'] . ' (' . money((int) $sh['price_minor'], $sh['currency']) . ')'
            . ($by !== '' ? ', ' . ($by === 'automatically' ? 'automatically' : 'by ' . $by) : '') . '.', 'order:' . $o['id'], (int) $store['id']);
        Core::activity('order.booked', 'order:' . $o['id'], array_filter(['courier' => $sh['courier'], 'tracking' => $sh['awb']]));
        $delay = $sh['awb'] === '' ? 900 : 4 * 3600;
        Db::update('shipments', ['next_check' => gmdate('Y-m-d H:i:s', time() + $delay)], 'id = ?', [$id]);
        $this->queue('track', ['id' => (int) $id], $delay, 3);
        return $sh;
    }

    /**
     * News about a shipment (a courier's update, or our own look): the tracking number, the label,
     * where it is. Moves forward only (an older update doesn't undo a newer one), keeps the scans,
     * then does what follows: marks the order sent, emails the buyer, marks it paid or returned.
     */
    public function apply(array $sh, array $u): array
    {
        $set = [];
        foreach (['awb' => 'awb', 'label' => 'label_url', 'tracking_url' => 'tracking_url'] as $k => $col) {
            $v = trim((string) ($u[$k] ?? ''));
            if ($v !== '' && $v !== (string) $sh[$col] && ($col === 'awb' || preg_match('#^https://#', $v))) {
                $set[$col] = mb_substr($v, 0, $col === 'awb' ? 60 : 500);
            }
        }
        $st = (string) ($u['status'] ?? '');
        $at = (string) ($u['at'] ?? '');
        if ($st !== '' && $st !== $sh['status'] && in_array($st, Carrier::STATUSES, true) && !in_array($sh['status'], Carrier::FINAL, true)
            && ($at === '' || empty($sh['status_at']) || $at >= $sh['status_at'])) {
            $set['status'] = $st;
            $set['status_at'] = $at ?: now();
        }
        $text = trim((string) ($u['text'] ?? ''));
        if ($text !== '' && $text !== $sh['status_text'] && (isset($set['status']) || $st === $sh['status'])) {
            $set['status_text'] = mb_substr($text, 0, 190);
        }
        if (!empty($u['events'])) {
            $old = json_col($sh['events']);
            $all = [];
            foreach (array_merge((array) $u['events'], $old) as $e) {
                if (is_array($e) && trim((string) ($e['text'] ?? '')) !== '') {
                    $all[($e['at'] ?? '') . '|' . trim((string) $e['text'])] = ['at' => (string) ($e['at'] ?? ''), 'text' => mb_substr(trim((string) $e['text']), 0, 190),
                        'where' => mb_substr(trim((string) ($e['where'] ?? '')), 0, 120)];
                }
            }
            krsort($all);
            $ev = array_slice(array_values($all), 0, 60);
            if ($ev !== $old) {
                $set['events'] = json_encode($ev, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        if (array_key_exists('error', $u)) {
            $set['error'] = $u['error'];
        }
        if (!$set) {
            return $sh;
        }
        $set['updated_at'] = now();
        Db::update('shipments', $set, 'id = ?', [$sh['id']]);
        $new = array_merge($sh, $set);
        $this->settle($sh, $new);
        return $new;
    }

    /** What follows news about a shipment, for its order. */
    private function settle(array $old, array $new): void
    {
        $o = Orders::find((int) $new['order_id']);
        $store = $o ? Publisher::loadStore((int) $o['store_id']) : null;
        if (!$o || !$store) {
            return;
        }
        $by = ['by' => $new['courier'] ?: (self::SERVICES[$new['carrier']] ?? 'the courier')];
        $live = !in_array($new['status'], ['cancelled', 'failed'], true);
        if ($live && $new['awb'] !== '' && $old['awb'] !== $new['awb']) {
            if ($o['fulfillment'] !== 'fulfilled' && in_array($o['status'], ['awaiting', 'paid'], true)) {
                Orders::markSent($o, true, $new['awb'], $by);
            } elseif ((string) $o['tracking'] !== $new['awb']) {
                Db::update('orders', ['tracking' => $new['awb'], 'updated_at' => now()], 'id = ?', [$o['id']]);
            }
            $o = Orders::find((int) $o['id']) ?? $o;
        }
        $when = $this->setting('email', 'booked', $store);
        if ($live && empty($new['emailed_at']) && $new['awb'] !== '' && $when !== '' && $o['email'] !== ''
            && ($when === 'booked' ? !in_array($new['status'], ['returning', 'returned'], true) : in_array($new['status'], ['collected', 'transit', 'delivery', 'hold', 'delivered'], true))) {
            $this->emailBuyer($o, $store, $new);
        }
        if ($old['status'] === $new['status']) {
            return;
        }
        $n = $o['number'];
        $sid = (int) $store['id'];
        if ($new['status'] === 'delivered' && $o['status'] === 'awaiting' && $o['payment_method'] === 'cod' && $this->setting('cod_paid', '1', $store) === '1') {
            if (Orders::markPaidByHand($o)) {
                Core::activity('order.paid', 'order:' . $o['id'], $by);
                $this->remember('paid', 'ok', 'Order #' . $n . ': delivered, so marked paid (cash collected by ' . $by['by'] . ').', 'order:' . $o['id'], $sid);
            }
        } elseif ($new['status'] === 'returned' && $o['status'] === 'awaiting' && $this->setting('cod_returned', '1', $store) === '1') {
            if (Orders::markReturned($o, $by) === null) {
                $this->remember('returned', 'ok', 'Order #' . $n . ': the parcel came back, so it\'s marked returned and its items are back in stock.', 'order:' . $o['id'], $sid);
            }
        } elseif (!$live && $old['awb'] !== '' && $o['fulfillment'] === 'fulfilled' && (string) $o['tracking'] === $old['awb'] && in_array($o['status'], ['awaiting', 'fulfilled'], true)) {
            Orders::markSent($o, false);
            $this->remember('cancelled', 'skipped', 'Order #' . $n . ': its booking was cancelled, so it\'s marked not sent.', 'order:' . $o['id'], $sid);
        }
    }

    // ---- What buyers see -----------------------------------------------------------------------------

    public function trackUrl(array $o, array $store): string
    {
        return Publisher::origin($store, true) . site_path('_v/track/' . $o['token']);
    }

    private function receiptLink(array $links, array $o, array $store): array
    {
        if ($o && $store && $this->setting('link', '1', $store) === '1' && ($sh = $this->active((int) $o['id'])) && $sh['awb'] !== '') {
            $links[] = ['label' => Lang::t('Track your parcel', $store), 'url' => $this->trackUrl($o, $store)];
        }
        return $links;
    }

    /** "It's on its way": the tracking number and the button to the tracking page, in the store's words. */
    private function emailBuyer(array $o, array $store, array $sh): void
    {
        Db::update('shipments', ['emailed_at' => now()], 'id = ?', [$sh['id']]);
        $vars = ['name' => strtok((string) $o['name'], ' ') ?: (string) $o['name'], 'order' => $o['number'], 'store' => $store['name'], 'courier' => $sh['courier'], 'tracking' => $sh['awb']];
        $theme = Theme::merge(is_array($store['theme'] ?? null) ? $store['theme'] : json_col($store['theme'] ?? null));
        $font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
        $body = '<p style="margin:0 0 22px;">' . e(Words::get($store, 'email.shipped.text', $vars)) . '</p>'
            . '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 26px;"><tr><td class="vt-btn" style="border-radius:10px;background:' . e($theme['accent']) . ';">'
            . '<a href="' . e($this->trackUrl($o, $store)) . '" style="display:inline-block;padding:14px 24px;font:700 16px/1.2 ' . $font . ';color:' . e(Theme::readableOn($theme['accent'])) . ';text-decoration:none;border-radius:10px;">'
            . e(Words::get($store, 'email.shipped.button', $vars)) . '</a></td></tr></table>'
            . '<p style="margin:0;color:#55585f;">' . e(Words::get($store, 'email.receipt.outro', $vars)) . '</p>';
        Mailer::queue((string) $o['email'], Words::get($store, 'email.shipped.subject', $vars), Mailer::layout($store, Words::get($store, 'email.shipped.title', $vars), $body),
            ['name' => $store['name'], 'reply_to' => $store['email']]);
        $this->remember('email', 'ok', 'Order #' . $o['number'] . ': tracking emailed to ' . $o['email'] . '.', 'order:' . $o['id'], (int) $store['id']);
    }

    /** The buyer's tracking page, opened with the order's private link: where the parcel is, in the store's language. */
    private function trackPage(string $token): never
    {
        $o = preg_match('/^[A-Za-z0-9_-]{30,60}$/', $token) ? Db::one('SELECT * FROM orders WHERE token = ?', [$token]) : null;
        $sh = $o ? Db::one("SELECT * FROM shipments WHERE order_id = ? AND status <> 'failed' ORDER BY (status = 'cancelled'), id DESC LIMIT 1", [$o['id']]) : null;
        $store = $sh ? Publisher::loadStore((int) $o['store_id']) : null;
        if (!$sh || !$store) {
            abort(404);
        }
        $t = fn(string $s) => e(Lang::t($s, $store));
        $tz = new \DateTimeZone((string) ($store['timezone'] ?: 'UTC'));
        $when = fn(string $utc) => $utc !== '' ? (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone($tz)->format('j M, H:i') : '';
        $rank = ['booked' => 0, 'collected' => 1, 'transit' => 2, 'delivery' => 2, 'hold' => 2, 'returning' => 2, 'delivered' => 3, 'returned' => -1, 'cancelled' => -1];
        $at = $rank[$sh['status']] ?? 0;
        $steps = '';
        if ($at >= 0) {
            foreach (['Booked', 'Picked up', 'On the way', 'Delivered'] as $i => $label) {
                $steps .= '<li class="' . ($i < $at ? 'st-done' : ($i === $at ? 'st-now' : '')) . '"><i></i><span>' . $t($label) . '</span></li>';
            }
            $steps = '<ol class="steps">' . $steps . '</ol>';
        }
        $events = '';
        foreach (json_col($sh['events']) as $e) {
            $events .= '<li><time>' . e($when((string) $e['at'])) . '</time><span>' . e((string) $e['text']) . ($e['where'] !== '' ? ' <em>' . e((string) $e['where']) . '</em>' : '') . '</span></li>';
        }
        if ($events === '' && $sh['status'] !== 'booked') { // updates that came without scans (EasyParcel's status updates): the latest one, at its time
            $events = '<li><time>' . e($when((string) ($sh['status_at'] ?: $sh['updated_at']))) . '</time><span>'
                . ($sh['status_text'] !== '' ? e($sh['status_text']) : $t(self::HEADLINES[$sh['status']] ?? 'On the way')) . '</span></li>';
        }
        $tone = match ($sh['status']) { 'delivered' => 'ok', 'hold', 'returning' => 'warn', 'returned', 'cancelled' => 'bad', default => '' };
        $site = preg_match('#^https://#', (string) $sh['tracking_url']) ? '<a class="out" href="' . e($sh['tracking_url']) . '" rel="noopener noreferrer" target="_blank">' . $t('See it on the courier\'s site') . '</a>' : '';
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        echo '<!doctype html><html lang="' . e($store['locale'] ?: 'en') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . $t('Track your parcel') . ' · ' . e($store['name']) . '</title>' . render('page/_small', ['store' => $store])
            . '<style>main{max-width:620px}.card{border:1px solid var(--line);border-radius:var(--radius);padding:clamp(20px,4vw,32px);background:var(--bg)}'
            . 'h1{font-size:clamp(24px,5vw,30px);margin:0 0 4px}.sub{color:var(--muted);margin:0 0 22px}.now-is{font-size:20px;font-weight:700;margin:0 0 18px}'
            . '.now-is.ok{color:color-mix(in srgb,#15803d 72%,var(--text))}.now-is.warn{color:color-mix(in srgb,#b45309 75%,var(--text))}.now-is.bad{color:color-mix(in srgb,#b91c1c 72%,var(--text))}'
            . '.steps{list-style:none;display:grid;grid-template-columns:repeat(4,1fr);gap:6px;padding:0;margin:0 0 24px}.steps li{display:grid;gap:8px;font-size:13px;color:var(--muted)}'
            . '.steps i{display:block;height:6px;border-radius:9px;background:color-mix(in srgb,var(--text) 12%,transparent)}.steps .st-done i,.steps .st-now i{background:var(--accent)}.steps .st-now span{color:var(--text);font-weight:700}'
            . '.kv{display:grid;grid-template-columns:auto 1fr;gap:6px 18px;margin:0 0 20px;font-size:15px}.kv dt{color:var(--muted)}.kv dd{margin:0;font-weight:600;word-break:break-all}'
            . '.out{display:inline-flex;padding:10px 16px;border:1.5px solid var(--line);border-radius:var(--radius);color:var(--text);text-decoration:none;font-weight:600;font-size:15px;margin:0 0 22px}'
            . 'h2{font-size:15px;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin:6px 0 10px}.log{list-style:none;padding:0;margin:0}.log li{display:grid;grid-template-columns:110px 1fr;gap:12px;padding:10px 0;border-top:1px solid var(--line);font-size:15px}'
            . '.log time{color:var(--muted);font-variant-numeric:tabular-nums}.log em{font-style:normal;color:var(--muted)}.none{color:var(--muted);font-size:15px}'
            . '@media (max-width:480px){.log li{grid-template-columns:1fr;gap:2px}}</style></head><body><main>'
            . '<div class="card">' . ($store['logo'] ? '<img class="logo" src="' . e(\Venturi\Media::url((string) $store['logo'], 480)) . '" alt="">' : '')
            . '<h1>' . $t('Track your parcel') . '</h1><p class="sub">' . $t('Order') . ' #' . (int) $o['number'] . ' · ' . e($store['name']) . '</p>'
            . '<p class="now-is ' . $tone . '">' . $t(self::HEADLINES[$sh['status']] ?? 'On the way') . '</p>' . $steps
            . '<dl class="kv"><dt>' . $t('Courier') . '</dt><dd>' . e($sh['courier']) . '</dd>' . ($sh['awb'] !== '' ? '<dt>' . $t('Tracking number') . '</dt><dd>' . e($sh['awb']) . '</dd>' : '') . '</dl>'
            . $site . '<h2>' . $t('Latest updates') . '</h2>'
            . ($events !== '' ? '<ol class="log">' . $events . '</ol>' : '<p class="none">' . $t('No updates yet. They show here as soon as the courier scans your parcel.') . '</p>')
            . '</div></main></body></html>';
        exit;
    }

    // ---- Studio: the card on an order's page -----------------------------------------------------------

    private function orderCard(array $o, array $store): string
    {
        if (!$o || !$store || !$this->physical((int) $o['id'])) {
            return '';
        }
        $base = studio_url('modules/couriers');
        $ships = Db::all('SELECT * FROM shipments WHERE order_id = ? ORDER BY id DESC LIMIT 6', [$o['id']]);
        $problem = $this->problem($store);
        $admin = in_array(user()['role'] ?? '', ['owner', 'admin'], true);
        $h = '<section class="card" id="courier"><div class="card-head"><h2 class="h3">Courier</h2>'
            . ($admin ? '<a class="btn sm ghost" href="' . e($base) . '">Settings' . icon('chevron-right', 'sm') . '</a>' : '') . '</div><div class="card-body stack">';
        if ($problem !== null && !$ships) {
            return $h . '<p class="small muted">' . e($problem) . '</p></div></section>';
        }
        $wa = Countries::intl((string) $o['phone'], (string) ($o['address']['country'] ?? $store['country'] ?? 'MY'));
        $cr = $problem === null ? $this->carrier($store) : null;
        foreach ($ships as $s) {
            [$pl, $tone] = self::PILLS[$s['status']] ?? [$s['status'], 'plain'];
            $live = !in_array($s['status'], ['cancelled', 'failed'], true);
            $acts = '';
            if ($live && ($s['label_url'] !== '' || $s['carrier'] === 'delyva')) {
                $acts .= '<a class="btn sm" href="' . e($base . '/label/' . $s['id']) . '" target="_blank" rel="noopener">' . icon('download', 'sm') . 'Label</a>';
            }
            if ($live && $s['awb'] !== '') {
                $acts .= '<a class="btn sm" href="' . e($this->trackUrl($o, $store)) . '" target="_blank" rel="noopener">Tracking page</a>';
                if ($wa !== '') {
                    $text = Words::get($store, 'whatsapp.shipped', ['name' => strtok((string) $o['name'], ' ') ?: $o['name'], 'order' => $o['number'], 'store' => $store['name'],
                        'courier' => $s['courier'], 'tracking' => $s['awb'], 'link' => $this->trackUrl($o, $store)]);
                    $acts .= '<a class="btn sm wa" href="https://wa.me/' . e($wa) . '?text=' . e(rawurlencode($text)) . '" target="_blank" rel="noopener">' . icon('chat', 'sm') . 'Send on WhatsApp</a>';
                }
            }
            if (!in_array($s['status'], Carrier::FINAL, true)) {
                $acts .= '<form method="post" action="' . e($base . '/shipment/' . $s['id'] . '/check') . '">' . csrf_field() . '<button class="btn sm" type="submit">Check now</button></form>';
            }
            if ($s['status'] === 'booked') {
                // Ask the courier when the service can; else (or once it said no) the owner cancels on its site and marks it here.
                $asks = $cr && $this->setting('service', '', $store) === $s['carrier'] && $cr->cancels();
                if ($asks) {
                    $acts .= '<form method="post" action="' . e($base . '/shipment/' . $s['id'] . '/cancel') . '" data-confirm="Cancel this booking with ' . e($s['courier']) . '?" data-confirm-ok="Cancel the booking">'
                        . csrf_field() . '<button class="btn sm ghost" type="submit">Cancel booking</button></form>';
                }
                if (!$asks || !empty($_SESSION['vt_cancel_here'][(int) $s['id']])) {
                    $acts .= '<form method="post" action="' . e($base . '/shipment/' . $s['id'] . '/cancel') . '" data-confirm="Cancel it in your ' . e(self::SERVICES[$s['carrier']] ?? 'courier')
                        . ' account first: this only marks it cancelled here, so the order can be booked again." data-confirm-ok="Mark cancelled">'
                        . csrf_field() . '<input type="hidden" name="here" value="1"><button class="btn sm ghost" type="submit">Mark cancelled</button></form>';
                }
            }
            $h .= '<div class="stack tight"><div class="row between wraps"><b>' . e($s['courier']) . '</b><span class="pill ' . e($tone) . '">' . e($pl) . '</span></div>'
                . '<p class="small">' . e($s['service']) . ' · ' . e(money((int) $s['price_minor'], $s['currency'])) . ((int) $s['cod_minor'] ? ' · collects ' . e(money((int) $s['cod_minor'], $s['currency'])) : '') . '</p>'
                . '<p class="small">Tracking <span class="mono">' . ($s['awb'] !== '' ? e($s['awb']) : 'on its way from ' . e(self::SERVICES[$s['carrier']] ?? 'the courier')) . '</span></p>'
                . ($s['status_text'] !== '' && strcasecmp(trim($s['status_text']), $pl) !== 0 ? '<p class="small muted">' . e($s['status_text']) . '</p>' : '')
                . (!empty($s['error']) ? '<p class="small" style="color:var(--red-ink)">' . e($s['error']) . '</p>' : '')
                . '<p class="small muted">Booked ' . e(ago($s['created_at'])) . ($s['booked_by'] !== '' ? ($s['booked_by'] === 'automatically' ? ', automatically' : ' by ' . e($s['booked_by'])) : '') . '</p>'
                . ($acts !== '' ? '<div class="row wraps">' . $acts . '</div>' : '') . '</div>';
        }
        if ($this->active((int) $o['id']) || $problem !== null) {
            return $h . '</div></section>';
        }
        if (!$this->bookable($o)) {
            $why = $o['fulfillment'] === 'fulfilled' ? 'It\'s marked sent. To book a courier, mark it not sent first.'
                : (in_array($o['status'], ['awaiting'], true) ? 'It can be booked once it\'s paid.' : '');
            return $h . ($why !== '' ? '<p class="small muted">' . e($why) . '</p>' : '') . '</div></section>';
        }
        session_start_once();
        $q = $_SESSION['vt_courier'][(int) $o['id']] ?? null;
        $q = is_array($q) && time() - (int) $q['at'] < 900 ? $q : null;
        $p = $this->parcel($o, $store, (array) ($q['over'] ?? []));
        $h .= $this->mustConfirm($o) ? '<p class="small" style="color:var(--amber-ink)">Not confirmed by the buyer yet.</p>' : '';
        if ((int) $p['cod_minor'] > 0) {
            $h .= '<p class="small">Cash on delivery: the courier collects <b>' . e(money((int) $p['cod_minor'], $p['currency'])) . '</b>.</p>';
        }
        if ($q && $q['list']) {
            $rows = '';
            foreach ($q['list'] as $i => $s) {
                $how = implode(', ', array_filter([!empty($s['pickup']) ? 'Pick-up' : '', !empty($s['dropoff']) ? 'Drop-off' : '']));
                $rows .= '<label class="r" style="cursor:pointer"><input type="radio" name="service" value="' . e($s['id']) . '"' . ($i === 0 ? ' checked' : '') . '>'
                    . '<span class="grow"><span class="title">' . e($s['courier'] ?: $s['name']) . '</span><span class="sub">' . e(implode(' · ', array_filter([$s['name'] !== $s['courier'] ? $s['name'] : '', $s['days'], $how]))) . '</span></span>'
                    . '<span class="num">' . e(money((int) $s['price_minor'], $s['currency'])) . '</span></label>';
            }
            $h .= '<form method="post" action="' . e($base . '/order/' . $o['id'] . '/book') . '" class="stack tight">' . csrf_field()
                . '<p class="small muted">' . e(Carrier::kg((int) $p['weight_g'])) . ' kg · ' . (int) $p['l'] . ' x ' . (int) $p['w'] . ' x ' . (int) $p['h'] . ' cm · collected ' . e($p['date']) . '</p>'
                . '<div class="rows" style="margin:0 -22px">' . $rows . '</div><button class="btn primary block" type="submit">' . icon('truck') . 'Book</button></form>';
        }
        $h .= '<form method="post" action="' . e($base . '/order/' . $o['id'] . '/quote') . '" class="stack tight">' . csrf_field()
            . '<div class="row"><div class="field" style="flex:1"><label for="cw">Weight (kg)</label><input class="input" id="cw" name="weight" inputmode="decimal" value="' . e(Carrier::kg((int) $p['weight_g'])) . '"></div>'
            . '<div class="field" style="flex:1.4"><label for="cs">Box (cm)</label><input class="input" id="cs" name="size" value="' . e($p['l'] . ' x ' . $p['w'] . ' x ' . $p['h']) . '"></div></div>'
            . '<button class="btn' . ($q ? '' : ' primary') . ' block" type="submit">' . ($q ? 'Get the prices again' : 'Get prices') . '</button></form>';
        return $h . '</div></section>';
    }

    /** The order of the store being edited in Studio, or a 404. */
    private function studioOrder(int $id): array
    {
        $o = $id > 0 ? Orders::find($id) : null;
        if (!$o || (int) $o['store_id'] !== store_id()) {
            abort(404, 'Order not found', 'It may belong to another store: switch stores at the top left.');
        }
        return [$o, Publisher::loadStore((int) $o['store_id'])];
    }

    private function studioShipment(int $id): array
    {
        $s = $id > 0 ? Db::one('SELECT * FROM shipments WHERE id = ? AND store_id = ?', [$id, store_id()]) : null;
        if (!$s) {
            abort(404, 'Booking not found');
        }
        return [$s, Publisher::loadStore((int) $s['store_id'])];
    }

    private function backTo(int $orderId, string $type, string $message): never
    {
        flash($type, $message);
        redirect(studio_url('orders/' . $orderId) . '#courier');
    }

    /** This booking's weight and box, as typed on the order's card. */
    private static function overrides(): array
    {
        $out = [];
        $kg = (float) str_replace(',', '.', trim((string) input('weight')));
        if ($kg > 0 && $kg <= 1000) {
            $out['weight_g'] = (int) round($kg * 1000);
        }
        $size = trim((string) input('size'));
        if (preg_match_all('/\d/', $size) >= 3) {
            $out['size'] = mb_substr($size, 0, 40);
        }
        return $out;
    }

    private function quoteNow(int $id): never
    {
        [$o, $store] = $this->studioOrder($id);
        $c = $this->carrier($store);
        try {
            if (!$c || ($why = $this->problem($store)) !== null) {
                throw new Refused($why ?? 'Set up the Couriers module first.');
            }
            if (!$this->bookable($o)) {
                throw new Refused('Only orders that are paid, or to be paid on delivery, and not sent yet, can be booked.');
            }
            $over = self::overrides();
            $p = $this->parcel($o, $store, $over);
            if (($bad = $this->checkParcel($p, $c)) !== null) {
                throw new Refused($bad);
            }
            $list = $this->usable($c->quote($p), $p, $store, $c);
            if (!$list) {
                throw new Refused($this->noneWhy($p, $store));
            }
            session_start_once();
            $_SESSION['vt_courier'] = [$id => ['at' => time(), 'over' => $over, 'list' => array_slice($list, 0, 25)]];
        } catch (Refused | Busy $e) {
            $this->backTo($id, 'error', $e->getMessage());
        }
        redirect(studio_url('orders/' . $id) . '#courier');
    }

    private function bookNow(int $id): never
    {
        [$o, $store] = $this->studioOrder($id);
        session_start_once();
        $q = $_SESSION['vt_courier'][$id] ?? null;
        $service = trim((string) input('service'));
        if ($service === '') {
            $this->backTo($id, 'error', 'Choose a courier first.');
        }
        try {
            $s = $this->book($o, $store, $service, is_array($q) ? (array) ($q['over'] ?? []) : [], (string) (user()['name'] ?? 'Studio'));
        } catch (Refused | Busy $e) {
            $this->backTo($id, 'error', $e->getMessage());
        }
        unset($_SESSION['vt_courier'][$id]);
        $this->backTo($id, 'ok', 'Booked with ' . $s['courier'] . ' for ' . money((int) $s['price_minor'], $s['currency']) . '. '
            . ($s['awb'] !== '' ? 'Tracking ' . $s['awb'] . ': the order is marked sent.' : 'The tracking number comes from the courier in a few minutes; the order is marked sent then.'));
    }

    private function checkNow(int $id): never
    {
        [$s, $store] = $this->studioShipment($id);
        $c = $this->carrier($store);
        try {
            if (!$c || $this->setting('service', '', $store) !== $s['carrier']) {
                throw new Refused('This booking was made with another courier service than the one set up now. Check it on that service\'s site.');
            }
            $new = $this->apply($s, $c->check($s) + ['error' => null]);
        } catch (Refused | Busy $e) {
            $this->backTo((int) $s['order_id'], 'error', $e->getMessage());
        }
        $this->backTo((int) $s['order_id'], 'ok', $new === $s ? 'No news from the courier yet.' : 'Updated: ' . (self::PILLS[$new['status']][0] ?? $new['status']) . ($new['awb'] !== '' ? ', tracking ' . $new['awb'] : '') . '.');
    }

    private function cancelNow(int $id): never
    {
        [$s, $store] = $this->studioShipment($id);
        if ($s['status'] !== 'booked') {
            $this->backTo((int) $s['order_id'], 'error', 'Only a booking the courier hasn\'t picked up yet can be cancelled.');
        }
        $c = $this->carrier($store);
        try {
            $done = input_bool('here') || ($c && $this->setting('service', '', $store) === $s['carrier'] && $c->cancel($s));
        } catch (Busy $e) {
            $this->backTo((int) $s['order_id'], 'error', $e->getMessage());
        } catch (Refused $e) {
            $_SESSION['vt_cancel_here'][$id] = 1;
            $this->backTo((int) $s['order_id'], 'error', rtrim($e->getMessage(), '.') . '. If you cancel it in your ' . (self::SERVICES[$s['carrier']] ?? 'courier') . ' account, press Mark cancelled.');
        }
        if (!$done) {
            $_SESSION['vt_cancel_here'][$id] = 1;
            flash('error', 'Cancel it in your ' . (self::SERVICES[$s['carrier']] ?? 'courier') . ' account. Once it\'s cancelled there, press Mark cancelled.');
            redirect(studio_url('orders/' . $s['order_id']) . '#courier');
        }
        unset($_SESSION['vt_cancel_here'][$id]);
        $this->apply($s, ['status' => 'cancelled', 'text' => 'Cancelled by ' . (user()['name'] ?? 'Studio')]);
        $this->remember('cancelled', 'ok', 'Order #' . (int) Db::value('SELECT number FROM orders WHERE id = ?', [$s['order_id']]) . ': booking with ' . $s['courier'] . ' cancelled.', 'order:' . $s['order_id'], (int) $s['store_id']);
        $this->backTo((int) $s['order_id'], 'ok', 'Booking cancelled. You can book it again.');
    }

    private function labelOne(int $id): never
    {
        [$s, $store] = $this->studioShipment($id);
        $this->sendLabel($store, [$s]);
    }

    /** Several labels in one PDF (Delyva joins them); for EasyParcel each booking has its own. */
    private function labels(): never
    {
        $ids = array_slice(array_values(array_filter(array_map('intval', (array) input('ids', [])))), 0, 100);
        $rows = $ids ? Db::all('SELECT * FROM shipments WHERE store_id = ? AND id IN (' . implode(',', $ids) . ") AND status NOT IN ('cancelled', 'failed') ORDER BY id", [store_id()]) : [];
        if (!$rows) {
            flash('error', 'Choose the bookings whose labels you want.');
            redirect(studio_url('modules/couriers'));
        }
        $this->sendLabel(Publisher::loadStore(store_id()), $rows);
    }

    private function sendLabel(array $store, array $rows): never
    {
        $c = $this->carrier($store);
        try {
            if (count($rows) === 1 && $rows[0]['label_url'] !== '' && $rows[0]['carrier'] !== 'delyva') {
                redirect($rows[0]['label_url']);
            }
            if (!$c instanceof Delyva || array_filter($rows, fn($r) => $r['carrier'] !== 'delyva')) {
                throw new Refused(count($rows) > 1 ? 'Open each label from its order: EasyParcel makes one per booking.' : 'The label isn\'t ready yet: it comes with the tracking number.');
            }
            $l = $c->labels(array_column($rows, 'ref'));
        } catch (Refused | Busy $e) {
            flash('error', $e->getMessage());
            redirect(count($rows) === 1 ? studio_url('orders/' . $rows[0]['order_id']) . '#courier' : studio_url('modules/couriers'));
        }
        if (isset($l['url'])) {
            redirect($l['url']);
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="labels-' . gmdate('Ymd-His') . '.pdf"');
        header('Cache-Control: private, no-store');
        echo $l['pdf'];
        exit;
    }

    // ---- Booking several, and automatically --------------------------------------------------------------

    /** The order is ready to send: book it now when the store books automatically. */
    private function whenReady(int $orderId): void
    {
        $o = Orders::find($orderId);
        $store = $o ? Publisher::loadStore((int) $o['store_id']) : null;
        if (!$o || !$store || $this->setting('auto', '0', $store) !== '1' || $this->problem($store) !== null || !$this->bookable($o)
            || !$this->physical($orderId) || $this->active($orderId) || ($o['status'] === 'awaiting' && $this->mustConfirm($o))) {
            return;
        }
        $this->queue('book', ['id' => $orderId, 'by' => 'automatically'], 0, 4);
    }

    private function bookMany(): never
    {
        $store = Publisher::loadStore(store_id());
        $ids = array_slice(array_values(array_filter(array_map('intval', (array) input('orders', [])))), 0, 200);
        $n = 0;
        foreach ($ids as $id) {
            $o = Orders::find($id);
            if ($o && (int) $o['store_id'] === (int) $store['id'] && $this->bookable($o) && !$this->active($id)) {
                $this->queue('book', ['id' => $id, 'by' => (string) (user()['name'] ?? 'Studio')], 0, 4);
                $n++;
            }
        }
        flash($n ? 'ok' : 'error', $n ? 'Booking ' . $n . ' order' . ($n > 1 ? 's' : '') . ' in the background. Their tracking numbers show here in a minute or two.' : 'Choose orders that are ready to send.');
        redirect(studio_url('modules/couriers'));
    }

    public function bookJob(int $id, string $by): void
    {
        $o = $id ? Orders::find($id) : null;
        $store = $o ? Publisher::loadStore((int) $o['store_id']) : null;
        if (!$o || !$store || $this->active($id)) {
            return;
        }
        try {
            $this->book($o, $store, '', [], $by);
        } catch (Refused $e) {
            $this->remember('booking', 'failed', 'Order #' . $o['number'] . ' wasn\'t booked: ' . $e->getMessage(), 'order:' . $id, (int) $store['id']);
        }
    }

    /** Ask the service for news, every few hours until the parcel arrives (for updates that don't come on their own). */
    public function trackJob(int $id): void
    {
        $sh = $id ? Db::one('SELECT * FROM shipments WHERE id = ?', [$id]) : null;
        if (!$sh || in_array($sh['status'], Carrier::FINAL, true) || $sh['created_at'] < gmdate('Y-m-d H:i:s', time() - 45 * 86400)) {
            return;
        }
        if (!empty($sh['next_check']) && $sh['next_check'] > gmdate('Y-m-d H:i:s', time() + 120)) {
            return; // a later look is already planned
        }
        $store = Publisher::loadStore((int) $sh['store_id']);
        $c = $store && $this->setting('service', '', $store) === $sh['carrier'] ? $this->carrier($store) : null;
        if (!$c) {
            return;
        }
        try {
            $sh = $this->apply($sh, $c->check($sh) + ['error' => null]);
        } catch (Refused $e) {
            $sh = $this->apply($sh, ['error' => mb_substr($e->getMessage(), 0, 500)]);
        }
        if (!in_array($sh['status'], Carrier::FINAL, true)) {
            $delay = $sh['awb'] === '' ? 1800 : 4 * 3600;
            Db::update('shipments', ['next_check' => gmdate('Y-m-d H:i:s', time() + $delay)], 'id = ?', [$id]);
            $this->queue('track', ['id' => $id], $delay, 3);
        }
    }

    private function daily(): void
    {
        foreach (Db::all("SELECT id FROM shipments WHERE status NOT IN ('delivered', 'returned', 'cancelled', 'failed') AND created_at > ? AND (next_check IS NULL OR next_check < ?) LIMIT 500",
            [gmdate('Y-m-d H:i:s', time() - 45 * 86400), gmdate('Y-m-d H:i:s', time() - 7200)]) as $r) {
            $this->queue('track', ['id' => (int) $r['id']], random_int(0, 600), 3);
        }
    }

    // ---- The services' tracking updates -----------------------------------------------------------------

    private function hookEasyParcel(int $sid): never
    {
        $raw = (string) file_get_contents('php://input');
        $store = $sid > 0 ? Publisher::loadStore($sid) : null;
        $c = $store ? $this->carrier($store) : null;
        if (!$c instanceof EasyParcel || !EasyParcel::verify($raw, (string) ($_SERVER['HTTP_EASYPARCEL_SIGNATURE'] ?? ''), trim($this->setting('ep_client_secret', '', $store)))) {
            self::answer(401, 'signature not valid');
        }
        $j = json_decode($raw, true);
        if (is_array($j)) {
            $this->fromHook($sid, 'easyparcel', $c->parse($j));
        }
        self::answer(200, 'ok');
    }

    private function hookDelyva(int $sid): never
    {
        $raw = (string) file_get_contents('php://input');
        $store = $sid > 0 ? Publisher::loadStore($sid) : null;
        $c = $store ? $this->carrier($store) : null;
        if (!$c instanceof Delyva || !Delyva::verify($raw, (string) ($_SERVER['HTTP_X_DELYVAX_HMAC_SHA256'] ?? ''), $this->delyvaSecret($store))) {
            self::answer(401, 'signature not valid');
        }
        $j = json_decode($raw, true);
        if (is_array($j)) {
            $this->fromHook($sid, 'delyva', $c->parse($j));
        }
        self::answer(200, 'ok');
    }

    private function fromHook(int $sid, string $carrier, array $u): void
    {
        $sh = $u['ref'] !== '' ? Db::one('SELECT * FROM shipments WHERE store_id = ? AND carrier = ? AND ref = ? ORDER BY id DESC LIMIT 1', [$sid, $carrier, $u['ref']]) : null;
        if (!$sh && ($u['awb'] ?? '') !== '') {
            $sh = Db::one("SELECT * FROM shipments WHERE store_id = ? AND carrier LIKE ? AND awb = ? ORDER BY id DESC LIMIT 1", [$sid, $carrier . '%', $u['awb']]);
        }
        if ($sh) {
            try {
                $this->apply($sh, $u);
            } catch (\Throwable $e) {
                $this->log('update for shipment ' . $sh['id'] . ' failed: ' . $e->getMessage());
            }
        }
    }

    private static function answer(int $code, string $text): never
    {
        http_response_code($code);
        header('Content-Type: text/plain; charset=utf-8');
        echo $text;
        exit;
    }

    // ---- Studio: connecting, testing, the module's page ---------------------------------------------------

    private function callbackUrl(): string
    {
        return url('studio/modules/couriers/callback');
    }

    private function connect(): never
    {
        $store = Publisher::loadStore(store_id());
        $c = $this->carrier($store);
        if (!$c instanceof EasyParcel || trim($this->setting('ep_client_secret', '', $store)) === '') {
            flash('error', 'Choose EasyParcel, add its client ID and client secret, and save first.');
            redirect(studio_url('modules/couriers'));
        }
        session_start_once();
        $state = token(16);
        $_SESSION['vt_ep_connect'] = ['state' => $state, 'store' => (int) $store['id'], 'at' => time()];
        redirect($c->authorizeUrl($this->callbackUrl(), $state));
    }

    private function callback(): never
    {
        session_start_once();
        $want = $_SESSION['vt_ep_connect'] ?? null;
        unset($_SESSION['vt_ep_connect']);
        $back = studio_url('modules/couriers');
        if (!is_array($want) || !hash_equals((string) $want['state'], (string) input('state')) || time() - (int) $want['at'] > 900) {
            flash('error', 'That sign-in didn\'t come from here, or it took too long. Press Connect EasyParcel again.');
            redirect($back);
        }
        if ((string) input('code') === '') {
            flash('error', 'EasyParcel didn\'t connect' . (input('error') !== '' ? ' (' . mb_substr((string) input('error'), 0, 80) . ')' : '') . '. Press Connect EasyParcel to try again.');
            redirect($back);
        }
        $store = Publisher::loadStore((int) $want['store']);
        $c = $store ? $this->carrier($store) : null;
        try {
            if (!$c instanceof EasyParcel) {
                throw new Refused('Choose EasyParcel in the settings first.');
            }
            $c->exchange((string) input('code'), $this->callbackUrl());
        } catch (Refused | Busy $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }
        $this->remember('connected', 'ok', 'EasyParcel connected by ' . (user()['name'] ?? 'Studio') . '.', 'connect', (int) $store['id']);
        flash('ok', 'EasyParcel is connected. Orders can be booked from their page.');
        redirect($back);
    }

    private function disconnect(): never
    {
        $store = Publisher::loadStore(store_id());
        $this->saveTokens($store, null);
        flash('ok', 'EasyParcel is disconnected.');
        redirect(studio_url('modules/couriers'));
    }

    private function testNow(): never
    {
        $store = Publisher::loadStore(store_id());
        $c = $this->carrier($store);
        $back = studio_url('modules/couriers');
        if (!$c) {
            flash('error', 'Choose EasyParcel or Delyva, fill in its details and save first.');
            redirect($back);
        }
        try {
            if (($why = $c->test()) !== null) {
                throw new Refused($why);
            }
            $msg = $c->name() . ' works.';
            try {
                if (($b = $c->balance()) !== null) {
                    $msg .= ' Balance: ' . $b . '.';
                }
            } catch (Refused) {
            }
            if ($c instanceof Delyva) {
                try {
                    if (trim($this->setting('dv_secret', '', $store)) === '' && ($secret = $c->secret()) !== '') {
                        Settings::set('couriers_dv_' . (int) $store['id'], $secret, true);
                    }
                    $added = $c->subscribe($this->hookUrl('delyva', $store));
                    $msg .= ' Tracking updates are on' . ($added ? ' (' . $added . ' added)' : '') . '.';
                    if ($this->delyvaSecret($store) === '') {
                        $msg .= ' Add your API secret so they can be checked.';
                    }
                } catch (Refused $e) {
                    $msg .= ' Tracking updates aren\'t on (' . rtrim($e->getMessage(), '.') . '): the parcels are checked every few hours instead.';
                }
            }
        } catch (Refused | Busy $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }
        $this->remember('test', 'ok', $msg, 'test', (int) $store['id']);
        flash('ok', $msg);
        redirect($back);
    }

    public function panel(): string
    {
        $store = Publisher::loadStore(store_id());
        if (!$store) {
            return '';
        }
        $sid = (int) $store['id'];
        $svc = $this->setting('service', '', $store);
        $base = studio_url('modules/couriers');
        $test = '<form method="post" action="' . e($base . '/test') . '">' . csrf_field() . '<button class="btn sm" type="submit">Test connection</button></form>';
        $h = '<div class="card card-body stack"><h3>Connection</h3>';
        if ($svc === 'easyparcel') {
            $tok = $this->tokens($store);
            $h .= '<p class="small">' . ($tok ? '<span class="pill ok">Connected</span> since ' . e(substr((string) ($tok['since'] ?? ''), 0, 10)) : '<span class="pill warn">Not connected</span> Save your client ID and secret, then connect.') . '</p>'
                . '<div class="row wraps"><a class="btn sm' . ($tok ? '' : ' primary') . '" href="' . e($base . '/connect') . '">' . ($tok ? 'Connect again' : 'Connect EasyParcel') . '</a>'
                . ($tok ? $test . '<form method="post" action="' . e($base . '/disconnect') . '" data-confirm="Disconnect EasyParcel? Orders can\'t be booked until it\'s connected again.">' . csrf_field() . '<button class="btn sm ghost" type="submit">Disconnect</button></form>' : '') . '</div>'
                . '<p class="small muted">Redirect URI for your EasyParcel app: <span class="mono">' . e($this->callbackUrl()) . '</span></p>'
                . '<p class="small muted">Tracking updates: in the Developer Hub, open your app › Webhook › Add endpoint, paste <span class="mono">' . e($this->hookUrl('easyparcel', $store))
                . '</span> and tick shipment.status.update, shipment.awb.update and shipment.tracking.update. Without them, each parcel is checked every few hours.</p>'
                . '<p class="small muted">Sign in with an EasyParcel demo account to try it: its bookings aren\'t real.</p>';
        } elseif ($svc === 'delyva') {
            $h .= '<div class="row wraps">' . $test . '</div><p class="small muted">Testing also asks Delyva to send tracking updates to <span class="mono">' . e($this->hookUrl('delyva', $store))
                . '</span>. Without them, each parcel is checked every few hours.</p>';
        } elseif ($svc === 'easyparcel_key') {
            $h .= '<div class="row wraps">' . $test . '</div><p class="small muted">With an API key, EasyParcel doesn\'t send tracking updates: each parcel is checked every few hours.</p>';
        } else {
            $h .= '<p class="small muted">Choose EasyParcel or Delyva above, fill in its details and where parcels are sent from, then save.</p>';
        }
        $h .= '</div>';
        $ready = $this->problem($store) === null;
        if ($ready) {
            $where = "FROM orders o WHERE o.store_id = ? AND o.fulfillment = 'unfulfilled' AND (o.status = 'paid' OR (o.status = 'awaiting' AND o.payment_method = 'cod'))
                AND NOT EXISTS (SELECT 1 FROM shipments s WHERE s.order_id = o.id AND s.status NOT IN ('cancelled', 'failed'))
                AND EXISTS (SELECT 1 FROM order_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.order_id = o.id AND COALESCE(p.kind, 'physical') = 'physical')";
            $all = (int) Db::value('SELECT COUNT(*) ' . $where, [$sid]);
            // Those that can be booked first, oldest first (they've waited longest); then those waiting for the buyer's yes, newest first (the likeliest to be confirmed).
            $go = $hold = [];
            foreach (Db::all('SELECT o.* ' . $where . ' ORDER BY o.id DESC LIMIT 500', [$sid]) as $r) {
                $o = Orders::view($r);
                $o['_wait'] = $o['status'] === 'awaiting' && $this->mustConfirm($o);
                if ($o['_wait']) {
                    $hold[] = $o;
                } else {
                    $go[] = $o;
                }
            }
            $rows = array_slice(array_merge(array_reverse($go), $hold), 0, 100);
            $h .= '<div class="card card-body stack"><div><h3>Ready to send</h3><p class="muted small">Paid orders, and cash-on-delivery orders, not booked yet. Booking several uses '
                . ($this->setting('choose', 'cheapest', $store) === 'service' && trim($this->setting('prefer', '', $store)) !== '' ? 'your preferred courier (else the cheapest)' : 'the cheapest courier')
                . '; to choose one yourself, book from the order\'s page.'
                . ($all > count($rows) ? ' Showing ' . count($rows) . ' of ' . $all . ': the rest show as these are booked.' : '') . '</p></div>';
            if (!$rows) {
                $h .= '<p class="muted">Nothing waiting. New orders show here.</p>';
            } else {
                $h .= '<form method="post" action="' . e($base . '/book') . '" class="stack">' . csrf_field() . '<div class="table-wrap"><table class="t"><thead><tr><th></th><th>Order</th><th>Buyer</th><th class="r">Weight</th><th class="r">Cash to collect</th></tr></thead><tbody>';
                foreach ($rows as $o) {
                    $p = $this->parcel($o, $store);
                    $wait = $o['_wait'];
                    $h .= '<tr><td>' . ($wait ? '' : '<input type="checkbox" name="orders[]" value="' . (int) $o['id'] . '" aria-label="Book order ' . (int) $o['number'] . '">') . '</td>'
                        . '<td class="nowrap"><a href="' . e(studio_url('orders/' . $o['id'])) . '">#' . (int) $o['number'] . '</a>' . ($wait ? ' <span class="pill warn">To confirm</span>' : '') . '</td>'
                        . '<td>' . e($o['name']) . '<div class="small muted">' . e(trim($p['to']['city'] . ', ' . ($p['to']['state_name'] ?: $p['to']['postcode']), ', ')) . '</div></td>'
                        . '<td class="r nowrap">' . e(Carrier::kg((int) $p['weight_g'])) . ' kg</td><td class="r nowrap">' . ((int) $p['cod_minor'] ? e(money((int) $p['cod_minor'], $o['currency'])) : '') . '</td></tr>';
                }
                $h .= '</tbody></table></div><div><button class="btn primary" type="submit">' . icon('truck') . 'Book the ones ticked</button></div></form>';
            }
            $h .= '</div>';
        }
        $ships = Db::all('SELECT s.*, o.number FROM shipments s JOIN orders o ON o.id = s.order_id WHERE s.store_id = ? ORDER BY s.id DESC LIMIT 60', [$sid]);
        if ($ships) {
            $delyva = $svc === 'delyva';
            $h .= '<div class="card card-body stack"><h3>Bookings</h3>' . ($delyva ? '<form method="get" action="' . e($base . '/labels') . '" target="_blank" class="stack">' : '')
                . '<div class="table-wrap"><table class="t"><thead><tr>' . ($delyva ? '<th></th>' : '') . '<th>Order</th><th>Parcel</th><th>Status</th><th class="r">Price</th><th></th></tr></thead><tbody>';
            foreach ($ships as $s) {
                [$pl, $tone] = self::PILLS[$s['status']] ?? [$s['status'], 'plain'];
                $live = !in_array($s['status'], ['cancelled', 'failed'], true);
                $h .= '<tr>' . ($delyva ? '<td>' . ($live && $s['carrier'] === 'delyva' ? '<input type="checkbox" name="ids[]" value="' . (int) $s['id'] . '" aria-label="Label of order ' . (int) $s['number'] . '">' : '') . '</td>' : '')
                    . '<td><a href="' . e(studio_url('orders/' . $s['order_id'])) . '#courier">#' . (int) $s['number'] . '</a></td>'
                    . '<td>' . e($s['courier']) . '<div class="small muted">' . ($s['awb'] !== '' ? '<span class="mono">' . e($s['awb']) . '</span> · ' : '') . e(ago($s['created_at'])) . '</div></td>'
                    . '<td><span class="pill ' . e($tone) . ' nowrap">' . e($pl) . '</span></td>'
                    . '<td class="r nowrap">' . e(money((int) $s['price_minor'], $s['currency'])) . '</td>'
                    . '<td>' . ($live && ($s['label_url'] !== '' || $s['carrier'] === 'delyva') ? '<a href="' . e($base . '/label/' . $s['id']) . '" target="_blank" rel="noopener">Label</a>' : '') . '</td></tr>';
            }
            $h .= '</tbody></table></div>' . ($delyva ? '<div><button class="btn" type="submit">' . icon('download', 'sm') . 'Labels of the ones ticked, in one PDF</button></div></form>' : '') . '</div>';
        }
        $log = $this->recent(12, $sid);
        if ($log) {
            $h .= '<div class="card card-body stack tight"><h3>Lately</h3>';
            foreach ($log as $l) {
                $h .= '<div class="row between small"><span' . ($l['status'] === 'failed' ? ' style="color:var(--red-ink)"' : '') . '>' . e($l['detail']) . '</span><span class="muted">' . e(ago($l['created_at'])) . '</span></div>';
            }
            $h .= '</div>';
        }
        return $h;
    }
}
