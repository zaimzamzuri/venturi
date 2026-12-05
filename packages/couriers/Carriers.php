<?php
// The courier services the Couriers module books through, behind one shape: quote a parcel, book
// it, read where it is, cancel it, print its label. EasyParcel (its Open API with the "Connect"
// sign-in, or an older account's API key) and Delyva. module.php only sees these arrays:
//   quote($p)  [['id', 'name', 'courier', 'price_minor', 'currency', 'days', 'pickup', 'dropoff', 'to_point', 'cod', 'cod_min', 'cod_max', 'point'], ...]
//   book($p, $service, $key)  ['ref', 'ref2', 'awb', 'label', 'tracking_url', 'price_minor', 'currency']
//   check($shipment)  ['awb', 'label', 'tracking_url', 'status', 'text', 'at', 'events' => [['at', 'text', 'where'], ...]]
// $p, the parcel: 'from' and 'to' (name, company, phone, email, line1, line2, postcode, city,
// state = a Malaysian state's number '01'..'16' or '', state_name, country), weight_g, l, w, h (cm),
// value_minor, currency, content, cod_minor (cash the courier collects, or 0), date (Y-m-d), reference.
// Times are UTC 'Y-m-d H:i:s'. Each service's fields follow its own documentation (see README.md).

declare(strict_types=1);

namespace Pkg\Couriers;

use Venturi\Countries;
use Venturi\Http;

/** Try again later: no answer, too many requests, or the service is down. */
final class Busy extends \RuntimeException
{
}

/** The courier service said no: the message says why, for the owner. */
final class Refused extends \RuntimeException
{
}

abstract class Carrier
{
    /** Stand-ins for tests: a real base address => the one to call instead. */
    public static array $hosts = [];

    /**
     * A parcel's state, in the order it moves. booked: waiting for the courier; hold: a failed
     * attempt or held; returning: on its way back. The last four are final.
     */
    public const STATUSES = ['booked', 'collected', 'transit', 'delivery', 'hold', 'returning', 'delivered', 'returned', 'cancelled', 'failed'];
    public const FINAL = ['delivered', 'returned', 'cancelled', 'failed'];

    public function __construct(protected array $cfg)
    {
    }

    abstract public function name(): string;

    /** Null when the connection works, else why not (for the owner). */
    abstract public function test(): ?string;

    abstract public function quote(array $p): array;

    abstract public function book(array $p, array $service, string $key): array;

    abstract public function check(array $s): array;

    /** Cancel a booking: true when it's cancelled, false when it has to be done on the service's own site. */
    public function cancel(array $s): bool
    {
        return false;
    }

    /** True when cancel() can ask the service; false when bookings are only cancelled on its own site. */
    public function cancels(): bool
    {
        return false;
    }

    /** Money left in the account that pays for bookings, like "MYR 120.50", or null when it can't tell. */
    public function balance(): ?string
    {
        return null;
    }

    /** The label to print: ['url' => ...] to open, or ['pdf' => bytes]. */
    public function label(array $s): array
    {
        return ['url' => (string) ($s['label_url'] ?? '')];
    }

    /** A drop-off-only service needs the point where parcels are handed in. */
    public function needsPoint(): bool
    {
        return false;
    }

    protected function c(string $k): string
    {
        return trim((string) ($this->cfg[$k] ?? ''));
    }

    protected function at(string $base, string $path): string
    {
        return (self::$hosts[$base] ?? $base) . $path;
    }

    /** Call the service: no answer, 429 and 5xx become Busy (tried again later). */
    protected function call(string $method, string $url, array $headers = [], array|string|null $body = null, int $timeout = 40): array
    {
        try {
            $r = Http::request($method, $url, $headers, $body, $timeout);
        } catch (\Throwable $e) {
            throw new Busy($this->name() . ' didn\'t answer: ' . $e->getMessage());
        }
        if ($r['status'] === 429 || $r['status'] >= 500) {
            throw new Busy($this->name() . ' is busy right now (' . $r['status'] . ').');
        }
        return $r;
    }

    /** A phone's digits without the country code: "126760658" for 012-676 0658 in Malaysia. */
    public static function national(string $phone, string $country): string
    {
        $country = strtoupper($country ?: 'MY');
        $intl = Countries::intl($phone, $country);
        $code = Countries::DIAL[$country] ?? '';
        return $code !== '' && str_starts_with($intl, $code) ? substr($intl, strlen($code)) : ltrim((string) preg_replace('/\D+/', '', $phone), '0');
    }

    /** Money as a service writes it (12.31, "12.31", "MYR10.00") in cents. */
    public static function minor(mixed $v): int
    {
        return (int) round(((float) preg_replace('/[^0-9.\-]/', '', (string) $v)) * 100);
    }

    public static function major(int $minor): float
    {
        return round($minor / 100, 2);
    }

    public static function kg(int $grams): float
    {
        return max(0.01, round($grams / 1000, 3));
    }

    /** A service's time as UTC 'Y-m-d H:i:s'; $tz when it has none of its own (Malaysia's +08:00 for most). */
    public static function utc(string $when, string $tz = 'Asia/Kuala_Lumpur'): string
    {
        $when = trim($when);
        if ($when === '') {
            return '';
        }
        try {
            $d = preg_match('/(Z|[+-]\d\d:?\d\d)$/', $when) ? new \DateTimeImmutable($when) : new \DateTimeImmutable($when, new \DateTimeZone($tz));
        } catch (\Throwable) {
            return '';
        }
        return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}

/**
 * EasyParcel's Open API (version 2026-09): the owner signs in once ("Connect EasyParcel") and the
 * tokens refresh themselves. A booking is paid from the EasyParcel wallet as it's made. Tracking
 * updates come signed with the app's client secret.
 */
final class EasyParcel extends Carrier
{
    public const API = 'https://api.easyparcel.com';
    public const VERSION = '2026-09';
    /** EasyParcel's shipment status codes. */
    public const STATUS = [0 => 'cancelled', 2 => 'booked', 3 => 'collected', 4 => 'transit', 5 => 'delivered', 6 => 'returned', 7 => 'booked', 8 => 'hold', 11 => 'collected'];

    /** @var ?callable(array): void saves refreshed tokens */
    private $save;

    public function __construct(array $cfg, ?callable $save = null)
    {
        parent::__construct($cfg);
        $this->save = $save;
    }

    public function name(): string
    {
        return 'EasyParcel';
    }

    public function needsPoint(): bool
    {
        return true;
    }

    /** Where the owner signs in to EasyParcel and allows this store to book. */
    public function authorizeUrl(string $redirect, string $state): string
    {
        return $this->at(self::API, '/oauth/login') . '?' . http_build_query(['client_id' => $this->c('client_id'), 'redirect_uri' => $redirect, 'state' => $state]);
    }

    /** The sign-in came back with a code: trade it for tokens. */
    public function exchange(string $code, string $redirect): array
    {
        return $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect]);
    }

    public function connected(): bool
    {
        return !empty($this->cfg['tokens']['access_token']);
    }

    private function token(array $form): array
    {
        $r = $this->call('POST', $this->at(self::API, '/oauth/token'), ['Authorization: Basic ' . base64_encode($this->c('client_id') . ':' . $this->c('client_secret')),
            'Content-Type: application/x-www-form-urlencoded'], $form);
        $j = is_array($r['json'] ?? null) ? $r['json'] : [];
        if ($r['status'] !== 200 || empty($j['access_token'])) {
            throw new Refused('EasyParcel didn\'t allow the connection' . (($e = self::errors($j)) !== '' ? ': ' . $e : ' (' . $r['status'] . ').') . ' Connect it again.');
        }
        $t = ['access_token' => (string) $j['access_token'], 'refresh_token' => (string) ($j['refresh_token'] ?? ($this->cfg['tokens']['refresh_token'] ?? '')),
            'expires_at' => time() + max(120, (int) ($j['expires_in'] ?? 3600)) - 60];
        $this->cfg['tokens'] = $t;
        if ($this->save) {
            ($this->save)($t);
        }
        return $t;
    }

    private function bearer(): string
    {
        $t = (array) ($this->cfg['tokens'] ?? []);
        if (empty($t['access_token'])) {
            throw new Refused('Connect your EasyParcel account first: Studio › Modules › Couriers.');
        }
        if ((int) ($t['expires_at'] ?? 0) <= time()) {
            if (empty($t['refresh_token'])) {
                throw new Refused('The EasyParcel connection expired. Connect it again: Studio › Modules › Couriers.');
            }
            $t = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token']]);
        }
        return (string) $t['access_token'];
    }

    private function api(string $method, string $path, ?array $body = null, array $headers = [], bool $again = false): array
    {
        $r = $this->call($method, $this->at(self::API, '/open_api/' . self::VERSION . $path), array_merge(['Authorization: Bearer ' . $this->bearer()], $headers), $body);
        $j = is_array($r['json'] ?? null) ? $r['json'] : [];
        $code = (int) ($j['status_code'] ?? $r['status']);
        if (($r['status'] === 401 || $code === 401) && !$again && !empty($this->cfg['tokens']['refresh_token'])) {
            $this->cfg['tokens']['expires_at'] = 0; // refreshed on the next call
            return $this->api($method, $path, $body, $headers, true);
        }
        if ($r['status'] === 401 || $code === 401) {
            throw new Refused('EasyParcel refused the connection. Connect it again: Studio › Modules › Couriers.');
        }
        if ($code === 429) {
            throw new Busy('EasyParcel asks to slow down: ' . ($j['message'] ?? 'too many requests') . '.');
        }
        if ($code === 409) {
            throw new Busy('EasyParcel is still working on this booking.');
        }
        if ($r['status'] >= 400 || $code >= 400) {
            throw new Refused('EasyParcel said: ' . (self::errors($j) ?: 'error ' . $code) . '.');
        }
        return $j;
    }

    /** The errors in an answer, joined: "The receiver postcode field is required". */
    public static function errors(array $j): string
    {
        $list = [];
        foreach ([$j['errors'] ?? null, $j['data']['errors'] ?? null] as $e) {
            foreach ((array) $e as $x) {
                $list[] = is_array($x) ? (string) ($x['message'] ?? json_encode($x)) : (string) $x;
            }
        }
        if (!$list && isset($j['error'])) {
            $list[] = is_array($j['error']) ? (string) ($j['error']['message'] ?? $j['error']['name'] ?? 'error') : (string) ($j['error_description'] ?? $j['error']);
        }
        if (!$list && isset($j['message']) && !preg_match('/\d+ requests? success/', (string) $j['message'])) {
            $list[] = (string) $j['message'];
        }
        return trim(implode('; ', array_map('trim', array_filter($list, fn($x) => trim($x) !== ''))), " .;");
    }

    private function place(array $a): array
    {
        $out = ['postcode' => (string) $a['postcode'], 'country' => (string) ($a['country'] ?: 'MY')];
        if ($out['country'] === 'MY' && ($a['state'] ?? '') !== '') {
            $out['subdivision_code'] = 'MY-' . $a['state'];
        }
        return $out;
    }

    private function person(array $a): array
    {
        $country = (string) ($a['country'] ?: 'MY');
        $out = ['name' => mb_substr((string) $a['name'], 0, 60), 'phone_number_country_code' => $country, 'phone_number' => self::national((string) $a['phone'], $country),
            'address_1' => (string) $a['line1'], 'postcode' => (string) $a['postcode'], 'city' => (string) $a['city'], 'country_code' => $country];
        foreach (['company' => 'company', 'email' => 'email', 'address_2' => 'line2'] as $k => $f) {
            if (trim((string) ($a[$f] ?? '')) !== '') {
                $out[$k] = (string) $a[$f];
            }
        }
        if ($country === 'MY' && ($a['state'] ?? '') !== '') {
            $out['subdivision_code'] = 'MY-' . $a['state'];
        }
        return $out;
    }

    public function test(): ?string
    {
        if ($this->c('client_id') === '' || $this->c('client_secret') === '') {
            return 'Add your EasyParcel client ID and client secret.';
        }
        if (!$this->connected()) {
            return 'Connect your EasyParcel account.';
        }
        try {
            $this->api('GET', '/wallet');
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        return null;
    }

    public function balance(): ?string
    {
        $j = $this->api('GET', '/wallet');
        $w = $j['data']['wallet'][0] ?? null;
        return is_array($w) && isset($w['balance']) ? trim(($w['currency'] ?? '') . ' ' . number_format((float) $w['balance'], 2)) : null;
    }

    public function quote(array $p): array
    {
        $j = $this->api('POST', '/shipment/quotations', ['shipment' => [[
            'sender' => $this->place($p['from']), 'receiver' => $this->place($p['to']),
            'parcel_value' => self::major((int) $p['value_minor']), 'parcel_value_currency_code' => $p['currency'],
            'weight' => self::kg((int) $p['weight_g']), 'width' => $p['w'], 'length' => $p['l'], 'height' => $p['h'],
        ]]]);
        $d = (array) ($j['data'][0] ?? []);
        if (($d['status'] ?? '') !== 'success') {
            throw new Refused('EasyParcel said: ' . (self::errors($d) ?: 'no prices for this parcel') . '.');
        }
        $out = [];
        foreach ((array) ($d['quotations'] ?? []) as $q) {
            $c = (array) ($q['courier'] ?? []);
            $pr = (array) ($q['pricing'] ?? []);
            $cod = [];
            foreach ((array) ($q['features'] ?? []) as $f) {
                if (is_array($f) && isset($f['cod'])) {
                    $cod = (array) $f['cod'];
                }
            }
            if (($c['service_id'] ?? '') === '') {
                continue;
            }
            $out[] = ['id' => (string) $c['service_id'], 'name' => (string) ($c['service_name'] ?? ''), 'courier' => (string) ($c['courier_name'] ?? ''),
                'price_minor' => self::minor($pr['total_amount'] ?? 0), 'currency' => (string) ($pr['currency'] ?? $p['currency']), 'days' => trim((string) ($c['delivery_duration'] ?? '')),
                'pickup' => !empty($c['is_pickup']), 'dropoff' => !empty($c['is_dropoff']), 'to_point' => !empty($c['is_deliver_to_point']),
                'cod' => !empty($cod['available']), 'cod_min' => self::minor($cod['min_cod_amount'] ?? 0), 'cod_max' => self::minor($cod['max_cod_amount'] ?? 0), 'point' => ''];
        }
        return $out;
    }

    public function book(array $p, array $s, string $key): array
    {
        $kg = self::kg((int) $p['weight_g']);
        $sender = $this->person($p['from']);
        if (empty($s['pickup']) && !empty($s['dropoff'])) {
            if ($this->c('point') === '') {
                throw new Refused('This is a drop-off service: add your drop-off point code in the Couriers settings, or choose a pick-up service.');
            }
            $sender['point_code'] = $this->c('point');
        }
        $feature = [];
        if ((int) $p['cod_minor'] > 0) {
            $feature['cod'] = ['cod_amount' => self::major((int) $p['cod_minor']), 'cod_currency' => $p['currency']];
        }
        $ship = ['reference' => mb_substr((string) $p['reference'], 0, 60), 'service_id' => $s['id'], 'collection_date' => $p['date'],
            'weight' => $kg, 'height' => $p['h'], 'length' => $p['l'], 'width' => $p['w'],
            'item' => [['content' => mb_substr((string) $p['content'], 0, 35), 'weight' => $kg, 'height' => $p['h'], 'length' => $p['l'], 'width' => $p['w'],
                'currency_code' => $p['currency'], 'value' => self::major((int) $p['value_minor']), 'quantity' => 1]],
            'sender' => $sender, 'receiver' => $this->person($p['to']), 'feature' => $feature ?: new \stdClass()];
        $j = $this->api('POST', '/shipment/submit_orders', ['shipment' => [$ship]], ['Idempotency-Key: ' . $key]);
        $d = (array) ($j['data'][0] ?? []);
        $sh = (array) ($d['shipments'][0] ?? []);
        if (($sh['status'] ?? '') !== 'success' || ($sh['shipment_number'] ?? '') === '') {
            throw new Refused('EasyParcel said: ' . (self::errors($sh) ?: self::errors($d) ?: 'it wasn\'t booked') . '.');
        }
        return ['ref' => (string) $sh['shipment_number'], 'ref2' => (string) ($d['order_details']['order_number'] ?? ''), 'awb' => trim((string) ($sh['awb_number'] ?? '')),
            'label' => $this->labelOf($sh), 'tracking_url' => (string) ($sh['tracking_url'] ?? ''),
            'price_minor' => isset($sh['pricing_breakdown']['total_paid_amount']) ? self::minor($sh['pricing_breakdown']['total_paid_amount']) : (int) $s['price_minor'],
            'currency' => (string) ($sh['pricing_breakdown']['currency_code'] ?? $s['currency'])];
    }

    /** The label in the size the owner prints (A6 for label printers, A4 paper). */
    private function labelOf(array $x): string
    {
        $size = $this->c('label') ?: 'A6';
        foreach ([$x['awb_urls_by_format'][$size] ?? '', $x['awb_url_' . strtolower($size)] ?? '', $x['awb_url'] ?? ''] as $u) {
            if (is_string($u) && preg_match('#^https://#', $u)) {
                return $u;
            }
        }
        return '';
    }

    public function check(array $s): array
    {
        $out = ['awb' => (string) $s['awb'], 'label' => (string) $s['label_url'], 'tracking_url' => (string) $s['tracking_url']];
        if ($out['awb'] === '' || $out['label'] === '') {
            $j = $this->api('POST', '/shipment/details', ['shipment_number' => $s['ref']]);
            $d = (array) ($j['data'][0]['shipment_details'] ?? $j['data'][0] ?? []);
            $out['awb'] = trim((string) ($d['awb_number'] ?? '')) ?: $out['awb'];
            $out['label'] = $this->labelOf($d) ?: $out['label'];
            $out['tracking_url'] = (string) ($d['tracking_url'] ?? '') ?: $out['tracking_url'];
            if (isset($d['shipment_status_code'], self::STATUS[(int) $d['shipment_status_code']])) {
                $out['status'] = self::STATUS[(int) $d['shipment_status_code']];
            }
            if ($out['awb'] === '') {
                return $out;
            }
        }
        $j = $this->api('POST', '/shipment/tracking_status', ['awb_numbers' => [$out['awb']]]);
        $r = (array) ($j['data']['results'][0] ?? []);
        if (($r['status'] ?? '') === 'success') {
            $code = (int) ($r['latest_shipment_status_code'] ?? -1);
            if (isset(self::STATUS[$code])) {
                $out['status'] = self::STATUS[$code];
            }
            $out['text'] = (string) ($r['latest_tracking_status'] ?? '');
            $out['at'] = self::utc((string) ($r['latest_event_date'] ?? ''), 'UTC');
            $out['events'] = self::events((array) ($r['status_log'] ?? []), 'UTC');
        }
        return $out;
    }

    private static function events(array $log, string $tz): array
    {
        $out = [];
        foreach ($log as $e) {
            if (is_array($e)) {
                $out[] = ['at' => self::utc((string) ($e['event_date'] ?? ''), $tz), 'text' => (string) ($e['tracking_status'] ?? $e['shipment_status'] ?? $e['status'] ?? ''),
                    'where' => (string) ($e['location'] ?? '')];
            }
        }
        return $out;
    }

    public function cancels(): bool
    {
        return true;
    }

    public function cancel(array $s): bool
    {
        $j = $this->api('POST', '/shipment/cancel', ['cancel_list' => [['shipment_number' => $s['ref'], 'remark' => 'Cancelled from the store']]]);
        $d = (array) ($j['data'][0] ?? []);
        if (($d['status'] ?? '') !== 'success') {
            throw new Refused('EasyParcel said: ' . (self::errors($d) ?: (string) ($d['message'] ?? 'it can\'t be cancelled')) . '.');
        }
        return true;
    }

    /** A tracking update is EasyParcel's own: t=<unix>,v1=<hex HMAC-SHA256 of "t.body"> with the client secret, within 5 minutes. */
    public static function verify(string $raw, string $header, string $secret, ?int $now = null): bool
    {
        $parts = [];
        foreach (explode(',', $header) as $p) {
            [$k, $v] = array_pad(explode('=', trim($p), 2), 2, '');
            $parts[$k] = $v;
        }
        $t = (string) ($parts['t'] ?? '');
        return $secret !== '' && ctype_digit($t) && abs(($now ?? time()) - (int) $t) <= 300
            && hash_equals(hash_hmac('sha256', $t . '.' . $raw, $secret), (string) ($parts['v1'] ?? ''));
    }

    /** What a tracking update says, in check()'s shape plus 'ref' (the shipment number). */
    public function parse(array $j): array
    {
        $out = ['ref' => (string) ($j['shipment_number'] ?? ''), 'awb' => trim((string) ($j['awb_number'] ?? ''))];
        switch ((string) ($j['topic'] ?? '')) {
            case 'shipment.awb.update':
                $out['label'] = $this->labelOf($j);
                $out['tracking_url'] = (string) ($j['tracking_url'] ?? '');
                break;
            case 'shipment.status.update':
                $code = (int) ($j['shipment_status_code'] ?? -1);
                if (isset(self::STATUS[$code])) {
                    $out['status'] = self::STATUS[$code];
                }
                $out['text'] = (string) ($j['shipment_status'] ?? '');
                $out['at'] = self::utc((string) ($j['event_date'] ?? ''));
                break;
            case 'shipment.tracking.update':
                $code = (int) ($j['latest_shipment_status_code'] ?? -1);
                if (isset(self::STATUS[$code])) {
                    $out['status'] = self::STATUS[$code];
                }
                $out['text'] = (string) ($j['latest_tracking_status'] ?? '');
                $out['at'] = self::utc((string) ($j['event_date'] ?? ''));
                $out['events'] = self::events(array_values((array) ($j['status_log'] ?? [])), 'Asia/Kuala_Lumpur');
                break;
        }
        return $out;
    }
}

/**
 * EasyParcel for older accounts, with the API key from EasyParcel › Integrations › API: form posts to
 * ?ac=<action>. A booking is made, then paid from the account's credit. No signed tracking
 * updates: the module asks for news every few hours.
 */
final class EasyParcelKey extends Carrier
{
    public const LIVE = 'https://connect.easyparcel.my';
    public const DEMO = 'https://demo.connect.easyparcel.my';
    /** EasyParcel's own state codes for this API. */
    public const STATES = ['01' => 'jhr', '02' => 'kdh', '03' => 'ktn', '04' => 'mlk', '05' => 'nsn', '06' => 'phg', '07' => 'png', '08' => 'prk', '09' => 'pls', '10' => 'sgr',
        '11' => 'trg', '12' => 'sbh', '13' => 'srw', '14' => 'kul', '15' => 'lbn', '16' => 'pjy'];

    public function name(): string
    {
        return 'EasyParcel';
    }

    private function ac(string $action, array $form): array
    {
        $base = $this->c('demo') === '1' ? self::DEMO : self::LIVE;
        $r = $this->call('POST', $this->at($base, '/?ac=' . $action), ['Content-Type: application/x-www-form-urlencoded'], ['api' => $this->c('api_key')] + $form);
        $j = is_array($r['json'] ?? null) ? $r['json'] : [];
        if (($j['api_status'] ?? '') !== 'Success') {
            $why = trim((string) ($j['error_remark'] ?? ''));
            throw new Refused('EasyParcel said: ' . ($why !== '' ? rtrim($why, '.') : 'error ' . ($j['error_code'] ?? $r['status'])) . '.');
        }
        return $j;
    }

    private function state(array $a): string
    {
        return self::STATES[(string) ($a['state'] ?? '')] ?? '';
    }

    public function test(): ?string
    {
        if ($this->c('api_key') === '') {
            return 'Add your EasyParcel API key.';
        }
        try {
            $this->ac('EPCheckCreditBalance', []);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        return null;
    }

    public function balance(): ?string
    {
        $j = $this->ac('EPCheckCreditBalance', []);
        $v = $j['result'] ?? null;
        return is_scalar($v) && is_numeric($v) ? 'MYR ' . number_format((float) $v, 2) : null;
    }

    public function quote(array $p): array
    {
        $j = $this->ac('EPRateCheckingBulk', ['bulk' => [[
            'pick_code' => $p['from']['postcode'], 'pick_state' => $this->state($p['from']), 'pick_country' => $p['from']['country'] ?: 'MY',
            'send_code' => $p['to']['postcode'], 'send_state' => $this->state($p['to']), 'send_country' => $p['to']['country'] ?: 'MY',
            'weight' => self::kg((int) $p['weight_g']), 'width' => $p['w'], 'length' => $p['l'], 'height' => $p['h'], 'date_coll' => $p['date'],
        ]]]);
        $res = (array) ($j['result'][0] ?? []);
        if (isset($res['status']) && strcasecmp((string) $res['status'], 'Success') !== 0) {
            throw new Refused('EasyParcel said: ' . rtrim((string) ($res['remarks'] ?? 'no prices for this parcel'), '.') . '.');
        }
        $out = [];
        foreach ((array) ($res['rates'] ?? []) as $r) {
            $how = strtolower((string) ($r['service_detail'] ?? 'pickup'));
            $points = (array) ($r['dropoff_point'] ?? []);
            $point = '';
            foreach ($points as $pt) {
                if ($this->c('point') !== '' && (string) ($pt['point_id'] ?? '') === $this->c('point')) {
                    $point = $this->c('point');
                }
            }
            $point = $point ?: (string) ($points[0]['point_id'] ?? '');
            $out[] = ['id' => (string) ($r['service_id'] ?? ''), 'name' => (string) ($r['service_name'] ?? ''), 'courier' => (string) ($r['courier_name'] ?? ''),
                'price_minor' => self::minor($r['price'] ?? 0), 'currency' => 'MYR', 'days' => (string) ($r['delivery'] ?? ''),
                'pickup' => str_contains($how, 'pickup'), 'dropoff' => str_contains($how, 'dropoff'), 'to_point' => false,
                'cod' => !empty($r['cod_service_available']), 'cod_min' => self::minor($r['cod_service_min_cod_amount'] ?? 0), 'cod_max' => self::minor($r['cod_service_max_cod_amount'] ?? 0),
                'point' => $point];
        }
        return array_values(array_filter($out, fn($s) => $s['id'] !== ''));
    }

    private function person(string $who, array $a): array
    {
        $local = '0' . self::national((string) $a['phone'], (string) ($a['country'] ?: 'MY'));
        return [$who . '_name' => mb_substr((string) $a['name'], 0, 60), $who . '_company' => (string) ($a['company'] ?? ''), $who . '_contact' => mb_substr($local, 0, 16), $who . '_mobile' => mb_substr($local, 0, 16),
            $who . '_addr1' => (string) $a['line1'], $who . '_addr2' => (string) ($a['line2'] ?? ''), $who . '_city' => (string) $a['city'],
            $who . '_state' => $this->state($a), $who . '_code' => (string) $a['postcode'], $who . '_country' => (string) ($a['country'] ?: 'MY')];
    }

    public function book(array $p, array $s, string $key): array
    {
        $b = ['weight' => self::kg((int) $p['weight_g']), 'width' => $p['w'], 'length' => $p['l'], 'height' => $p['h'], 'content' => mb_substr((string) $p['content'], 0, 35),
            'value' => self::major((int) $p['value_minor']), 'service_id' => $s['id'], 'collect_date' => $p['date'], 'sms' => 0, 'reference' => mb_substr((string) $p['reference'], 0, 60),
            'send_email' => (string) ($p['to']['email'] ?? '')] + $this->person('pick', $p['from']) + $this->person('send', $p['to']);
        if (empty($s['pickup']) && !empty($s['dropoff'])) {
            if (($s['point'] ?? '') === '') {
                throw new Refused('This drop-off service has no drop-off point near you. Choose a pick-up service.');
            }
            $b['pick_point'] = $s['point'];
        }
        if ((int) $p['cod_minor'] > 0) {
            $b['cod_enabled'] = 1;
            $b['cod_amount'] = self::major((int) $p['cod_minor']);
        }
        $j = $this->ac('EPSubmitOrderBulk', ['bulk' => [$b], 'idempotency_key' => $key]);
        $res = (array) ($j['result'][0] ?? []);
        if (strcasecmp((string) ($res['status'] ?? ''), 'Success') !== 0 || ($res['order_number'] ?? '') === '') {
            throw new Refused('EasyParcel said: ' . rtrim((string) ($res['remarks'] ?? 'it wasn\'t booked'), '.') . '.');
        }
        $order = (string) $res['order_number'];
        $pay = $this->ac('EPPayOrderBulk', ['bulk' => [['order_no' => $order]]]);
        $pr = (array) ($pay['result'][0] ?? []);
        $parcel = (array) ($pr['parcel'][0] ?? []);
        if (stripos((string) ($pr['messagenow'] ?? ''), 'paid') === false || stripos((string) ($pr['messagenow'] ?? ''), 'insufficient') !== false || !$parcel) {
            throw new Refused('EasyParcel made order ' . $order . ' but couldn\'t pay for it: ' . rtrim((string) ($pr['messagenow'] ?? 'no answer'), '.')
                . '. Top up your EasyParcel credit and book again (delete ' . $order . ' in EasyParcel).');
        }
        return ['ref' => (string) ($parcel['parcelno'] ?? $res['parcel_number'] ?? $order), 'ref2' => $order, 'awb' => trim((string) ($parcel['awb'] ?? '')),
            'label' => (string) ($parcel['awb_id_link'] ?? ''), 'tracking_url' => (string) ($parcel['tracking_url'] ?? ''),
            'price_minor' => isset($res['price']) ? self::minor($res['price']) : (int) $s['price_minor'], 'currency' => 'MYR'];
    }

    /** Our state for EasyParcel's words ("Successfully Delivered", "Pending For Collection"...). */
    public static function status(string $text): ?string
    {
        $t = strtolower($text);
        return match (true) {
            $t === '' => null,
            str_contains($t, 'cancel') => 'cancelled',
            str_contains($t, 'return') => str_contains($t, 'returned') ? 'returned' : 'returning',
            str_contains($t, 'deliver') && (str_contains($t, 'success') || str_contains($t, 'delivered')) => 'delivered',
            str_contains($t, 'out for') => 'delivery',
            str_contains($t, 'hold') || str_contains($t, 'fail') || str_contains($t, 'unsuccess') => 'hold',
            str_contains($t, 'transit') || str_contains($t, 'delivering') => 'transit',
            str_contains($t, 'collected') && !str_contains($t, 'for collection') => 'collected',
            str_contains($t, 'pending') || str_contains($t, 'schedule') || str_contains($t, 'collection') => 'booked',
            default => null,
        };
    }

    public function check(array $s): array
    {
        $out = ['awb' => (string) $s['awb'], 'label' => (string) $s['label_url'], 'tracking_url' => (string) $s['tracking_url']];
        if ($out['awb'] === '' && ($s['ref2'] ?? '') !== '') {
            $j = $this->ac('EPParcelStatusBulk', ['bulk' => [['order_no' => $s['ref2']]]]);
            foreach ((array) ($j['result'][0]['parcel'] ?? []) as $pc) {
                $out['awb'] = trim((string) ($pc['awb'] ?? '')) ?: $out['awb'];
                $out['label'] = (string) ($pc['awb_id_link'] ?? '') ?: $out['label'];
                if (($st = self::status((string) ($pc['ship_status'] ?? ''))) !== null) {
                    $out['status'] = $st;
                }
            }
            if ($out['awb'] === '') {
                return $out;
            }
        }
        $j = $this->ac('EPTrackingBulk', ['bulk' => [['awb_no' => $out['awb']]]]);
        $r = (array) ($j['result'][0] ?? []);
        $events = [];
        foreach ((array) ($r['status_list'] ?? []) as $e) {
            if (is_array($e)) {
                $events[] = ['at' => self::utc(trim(($e['event_date'] ?? '') . ' ' . ($e['event_time'] ?? ''))), 'text' => (string) ($e['status'] ?? ''), 'where' => (string) ($e['location'] ?? '')];
            }
        }
        if (($st = self::status((string) ($r['latest_status'] ?? ''))) !== null) {
            $out['status'] = $st;
        }
        $out['text'] = (string) ($r['latest_status'] ?? '');
        $out['at'] = self::utc((string) ($r['latest_update'] ?? ''));
        $out['events'] = $events;
        return $out;
    }
}

/**
 * Delyva (api.delyva.app): an API key, the customer ID, and optionally the company ID. A test
 * account at demo.delyva.app uses the same address. Bookings are charged to the Delyva account.
 * Tracking updates come signed with the account's API secret.
 */
final class Delyva extends Carrier
{
    public const API = 'https://api.delyva.app';
    public const EVENTS = ['order.created', 'order.failed', 'order_tracking.update'];

    public function name(): string
    {
        return 'Delyva';
    }

    private function api(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $r = $this->call($method, $this->at(self::API, '/v1.0' . $path), array_merge(['X-Delyvax-Access-Token: ' . $this->c('key')], $headers), $body);
        if ($r['status'] === 401 || $r['status'] === 403) {
            throw new Refused('Delyva refused the API key. Check it in Studio › Modules › Couriers.');
        }
        $j = is_array($r['json'] ?? null) ? $r['json'] : [];
        if ($r['status'] >= 400 || (isset($j['error']) && $j['error'])) {
            throw new Refused('Delyva said: ' . (self::message($j) ?: 'error ' . $r['status']) . '.');
        }
        return $j;
    }

    public static function message(array $j): string
    {
        $m = [];
        if (is_array($j['error'] ?? null)) {
            $m[] = (string) ($j['error']['message'] ?? '');
        }
        $m[] = (string) ($j['message'] ?? '');
        foreach ((array) ($j['errors'] ?? []) as $e) {
            $m[] = is_array($e) ? (string) ($e['message'] ?? '') : (string) $e;
        }
        return trim(implode('; ', array_filter(array_map('trim', $m))), ' .;');
    }

    /** Our state for Delyva's status codes. */
    public static function status(int $c): ?string
    {
        return match (true) {
            $c === 900 => 'cancelled',
            $c === 99 => 'failed',
            $c === 701 => 'returned',
            $c === 700 || $c === 1000 => 'delivered',
            $c === 661 => 'returning',
            in_array($c, [475, 501, 650, 651, 654, 655, 663], true) => 'hold',
            in_array($c, [600, 625], true) => 'delivery',
            $c === 500 => 'collected',
            in_array($c, [555, 556], true) => 'transit',
            in_array($c, [0, 10, 11, 100, 110, 200, 400, 450], true) => 'booked',
            default => null,
        };
    }

    private function place(array $a, bool $full): array
    {
        $country = (string) ($a['country'] ?: 'MY');
        $state = $country === 'MY' ? (Countries::MY_STATES[(string) ($a['state'] ?? '')] ?? (string) ($a['state_name'] ?? '')) : (string) ($a['state_name'] ?? '');
        if ($state === 'Kuala Lumpur' || $state === 'Labuan' || $state === 'Putrajaya') {
            $state = 'Wilayah Persekutuan ' . $state;
        }
        $out = ['address1' => (string) $a['line1'], 'address2' => (string) ($a['line2'] ?? ''), 'city' => (string) $a['city'], 'state' => $state,
            'postcode' => (string) $a['postcode'], 'country' => $country];
        if ($full) {
            $out = ['name' => mb_substr((string) $a['name'], 0, 60), 'email' => (string) ($a['email'] ?? ''), 'phone' => Countries::intl((string) $a['phone'], $country),
                'mobile' => Countries::intl((string) $a['phone'], $country)] + $out;
            if (trim((string) ($a['company'] ?? '')) !== '') {
                $out['name'] = mb_substr((string) $a['name'] . ' (' . $a['company'] . ')', 0, 80);
            }
        }
        return $out;
    }

    private function base(): array
    {
        $b = ['customerId' => (int) $this->c('customer_id')];
        if ($this->c('company_id') !== '') {
            $b['companyId'] = $this->c('company_id');
        }
        return $b;
    }

    public function test(): ?string
    {
        if ($this->c('key') === '' || $this->c('customer_id') === '') {
            return 'Add your Delyva API key and customer ID.';
        }
        try {
            $this->api('GET', '/customer');
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        return null;
    }

    /** The API secret that signs tracking updates, read from the account ('' when Delyva doesn't say). */
    public function secret(): string
    {
        $j = $this->api('GET', '/user');
        foreach ([$j['data']['apiSecret'] ?? null, $j['data']['user']['apiSecret'] ?? null, $j['user']['apiSecret'] ?? null] as $s) {
            if (is_string($s) && $s !== '') {
                return $s;
            }
        }
        return '';
    }

    /** Ask Delyva to send tracking updates to $url: returns how many it added (0 when they were all there). */
    public function subscribe(string $url): int
    {
        $have = [];
        foreach ((array) ($this->api('GET', '/webhook')['data'] ?? []) as $w) {
            if (is_array($w) && ($w['url'] ?? '') === $url) {
                $have[(string) ($w['event'] ?? '')] = true;
            }
        }
        $added = 0;
        foreach (self::EVENTS as $ev) {
            if (!isset($have[$ev])) {
                $this->api('POST', '/webhook', ['event' => $ev, 'url' => $url]);
                $added++;
            }
        }
        return $added;
    }

    public function quote(array $p): array
    {
        $body = $this->base() + ['origin' => $this->place($p['from'], false), 'destination' => $this->place($p['to'], false),
            'weight' => ['unit' => 'kg', 'value' => self::kg((int) $p['weight_g'])], 'dimension' => ['unit' => 'cm', 'width' => $p['w'], 'length' => $p['l'], 'height' => $p['h']],
            'itemType' => 'PARCEL'];
        if ((int) $p['cod_minor'] > 0) {
            $body['serviceAddon'] = [['id' => -1, 'value' => (string) self::major((int) $p['cod_minor'])]];
        }
        $j = $this->api('POST', '/service/instantQuote', $body);
        $out = [];
        foreach ((array) ($j['data']['services'] ?? $j['services'] ?? []) as $x) {
            $sv = (array) ($x['service'] ?? []);
            $code = (string) ($sv['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $secs = (int) ($x['duration'] ?? 0);
            $drop = str_contains(strtoupper($code), 'DROP');
            $out[] = ['id' => $code, 'name' => (string) ($sv['name'] ?? $code), 'courier' => (string) ($sv['serviceCompany']['name'] ?? ''),
                'price_minor' => self::minor($x['price']['amount'] ?? 0), 'currency' => (string) ($x['price']['currency'] ?? $p['currency']),
                'days' => $secs > 0 ? (string) max(1, (int) ceil($secs / 86400)) . ' day' . ($secs > 86400 ? 's' : '') : '',
                'pickup' => !$drop, 'dropoff' => $drop, 'to_point' => false, 'cod' => !empty($sv['collectCash']), 'cod_min' => 0, 'cod_max' => 0, 'point' => ''];
        }
        return $out;
    }

    public function book(array $p, array $s, string $key): array
    {
        $kg = self::kg((int) $p['weight_g']);
        $inventory = [['name' => mb_substr((string) $p['content'], 0, 60), 'type' => 'PARCEL', 'price' => ['amount' => number_format(self::major((int) $p['value_minor']), 2, '.', ''), 'currency' => $p['currency']],
            'weight' => ['unit' => 'kg', 'value' => $kg], 'dimension' => ['unit' => 'cm', 'width' => $p['w'], 'length' => $p['l'], 'height' => $p['h']], 'quantity' => 1]];
        $body = $this->base() + ['process' => true, 'poll' => true, 'serviceCode' => $s['id'], 'referenceNo' => mb_substr((string) $p['reference'], 0, 60), 'source' => 'venturi',
            'origin' => ['scheduledAt' => $p['date'] . 'T10:00:00+0800', 'inventory' => $inventory, 'contact' => $this->place($p['from'], true)],
            'destination' => ['inventory' => $inventory, 'contact' => $this->place($p['to'], true)]];
        if ((int) $p['cod_minor'] > 0) {
            $body['cod'] = ['currency' => $p['currency'], 'amount' => self::major((int) $p['cod_minor'])];
            $body['serviceAddon'] = [['id' => -1, 'value' => (string) self::major((int) $p['cod_minor'])]];
        }
        $j = $this->api('POST', '/order', $body, ['idempotency-key: ' . $key]);
        $d = (array) ($j['data'] ?? $j);
        $ref = (string) ($d['id'] ?? $d['orderId'] ?? '');
        if ($ref === '') {
            throw new Refused('Delyva didn\'t say the booking went through. Check your Delyva account before booking again.');
        }
        if ((int) ($d['statusCode'] ?? 0) === 99) {
            throw new Refused('Delyva couldn\'t make this booking (nothing was charged). Try another service.');
        }
        return ['ref' => $ref, 'ref2' => '', 'awb' => trim((string) ($d['consignmentNo'] ?? '')), 'label' => '', 'tracking_url' => '',
            'price_minor' => isset($d['price']['amount']) ? self::minor($d['price']['amount']) : (int) $s['price_minor'], 'currency' => (string) ($d['price']['currency'] ?? $s['currency'])];
    }

    public function check(array $s): array
    {
        $j = $this->api('GET', '/order/' . rawurlencode((string) $s['ref']));
        $d = (array) ($j['data'] ?? []);
        $out = ['awb' => trim((string) ($d['consignmentNo'] ?? '')) ?: (string) $s['awb'], 'label' => (string) $s['label_url'], 'tracking_url' => (string) $s['tracking_url']];
        if (isset($d['statusCode']) && ($st = self::status((int) $d['statusCode'])) !== null) {
            $out['status'] = $st;
            $out['text'] = (string) ($d['status'] ?? '');
        }
        if ($out['awb'] !== '' && $this->c('company_id') !== '') {
            try {
                $t = $this->api('GET', '/order/track/' . rawurlencode($out['awb']) . '?companyId=' . rawurlencode($this->c('company_id')));
                $out['events'] = [];
                foreach ((array) ($t['data'] ?? []) as $e) {
                    if (is_array($e)) {
                        $out['events'][] = ['at' => self::utc((string) ($e['createdAt'] ?? ''), 'UTC'), 'text' => (string) ($e['description'] ?? $e['statusText'] ?? ''), 'where' => (string) ($e['location'] ?? '')];
                    }
                }
            } catch (Refused) {
                // tracking history is a bonus: the order's own status is enough
            }
        }
        return $out;
    }

    public function cancels(): bool
    {
        return true;
    }

    public function cancel(array $s): bool
    {
        $j = $this->api('POST', '/order/' . rawurlencode((string) $s['ref']) . '/cancel', []);
        $d = (array) ($j['data'] ?? []);
        if ((int) ($d['statusCode'] ?? 900) !== 900 && strtolower((string) ($d['status'] ?? 'cancelled')) !== 'cancelled') {
            throw new Refused('Delyva didn\'t cancel it: ' . ($d['status'] ?? 'no answer') . '.');
        }
        return true;
    }

    /** One label, or several in one PDF (Delyva joins orders given as "a,b,c"). */
    public function label(array $s): array
    {
        return $this->labels([(string) $s['ref']]);
    }

    public function labels(array $refs): array
    {
        $r = $this->call('GET', $this->at(self::API, '/v1.0/order/' . implode(',', array_map('rawurlencode', $refs)) . '/label'), ['X-Delyvax-Access-Token: ' . $this->c('key'), 'Accept: application/pdf, application/json']);
        $type = strtolower((string) ($r['headers']['content-type'] ?? ''));
        if ($r['status'] === 200 && (str_contains($type, 'pdf') || str_starts_with((string) $r['body'], '%PDF'))) {
            return ['pdf' => (string) $r['body']];
        }
        $j = is_array($r['json'] ?? null) ? $r['json'] : [];
        foreach ([$j['data']['url'] ?? null, $j['data']['label'] ?? null, $j['url'] ?? null] as $u) {
            if (is_string($u) && preg_match('#^https://#', $u)) {
                return ['url' => $u];
            }
        }
        throw new Refused('Delyva didn\'t send the label' . (($m = self::message($j)) !== '' ? ': ' . $m : ' (' . $r['status'] . ')') . '.');
    }

    /** A tracking update is Delyva's own: base64 HMAC-SHA256 of the body with the API secret (over the body as sent, or as compact JSON). */
    public static function verify(string $raw, string $header, string $secret): bool
    {
        if ($secret === '' || $header === '') {
            return false;
        }
        if (hash_equals(base64_encode(hash_hmac('sha256', $raw, $secret, true)), $header)) {
            return true;
        }
        $j = json_decode($raw);
        return $j !== null && hash_equals(base64_encode(hash_hmac('sha256', (string) json_encode($j, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $secret, true)), $header);
    }

    /** What a tracking update says, in check()'s shape plus 'ref' (Delyva's order id). */
    public function parse(array $j): array
    {
        $d = is_array($j['data'] ?? null) ? $j['data'] : $j;
        $out = ['ref' => (string) ($d['orderId'] ?? $d['id'] ?? ''), 'awb' => trim((string) ($d['consignmentNo'] ?? $d['trackingNo'] ?? ''))];
        if (isset($d['statusCode']) && ($st = self::status((int) $d['statusCode'])) !== null) {
            $out['status'] = $st;
        }
        $out['text'] = (string) ($d['statusText'] ?? $d['description'] ?? $d['status'] ?? '');
        $out['at'] = self::utc((string) ($d['timestamp'] ?? $d['createdAt'] ?? $d['updatedAt'] ?? ''), 'Asia/Kuala_Lumpur');
        if ($out['text'] !== '' && $out['at'] !== '') {
            $out['events'] = [['at' => $out['at'], 'text' => $out['text'], 'where' => (string) ($d['location'] ?? '')]];
        }
        return $out;
    }
}
