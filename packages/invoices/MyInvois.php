<?php
// LHDN MyInvois, Malaysia's e-invoices (sdk.myinvois.hasil.gov.my). Venturi signs in with the
// store's client ID and secret (a token kept for its hour), and sends invoices as UBL 2.1 JSON:
// on their own for buyers who give their tax details (or their MyKad number), and once a month
// together for everyone else (the consolidated e-invoice, "General Public", within 7 days of the
// month's end). With a digital certificate the documents are signed (version 1.1, the method LHDN
// documents: a SHA-256 RSA signature over the minified document); without one they go unsigned as
// version 1.0, which MyInvois still accepts. The amounts follow LHDN's sums: per line, price ×
// quantity − discount; tax by rate; and the payable amount is what the buyer paid.

declare(strict_types=1);

namespace Pkg\Invoices;

use Venturi\Countries;
use Venturi\Http;
use Venturi\Settings;
use Venturi\Tax;

/** MyInvois was busy or didn't answer: the job tries again later. */
final class Busy extends \RuntimeException
{
}

final class MyInvois
{
    /** The module settings this needs (MyInvois::fields), passed to the constructor. */
    public const KEYS = ['einvoice', 'einvoice_client_id', 'einvoice_client_secret', 'einvoice_tin', 'einvoice_id_type', 'einvoice_id_no', 'einvoice_sst', 'einvoice_msic',
        'einvoice_activity', 'einvoice_line1', 'einvoice_postcode', 'einvoice_city', 'einvoice_state', 'einvoice_phone', 'einvoice_class', 'einvoice_tax_type', 'einvoice_cert', 'einvoice_pass'];

    /** How a party is registered (LHDN's schemeID), with the words buyers see (app/Lang.php, group "Invoices"). */
    public const ID_TYPES = ['BRN' => 'Business registration number', 'NRIC' => 'MyKad, MyPR or MyKAS', 'PASSPORT' => 'Passport', 'ARMY' => 'Army ID'];

    /** LHDN's state codes (17, "not applicable", is only for the consolidated e-invoice). */
    public const STATES = Countries::MY_STATES;

    /** The classification codes a shop is likely to need (LHDN's list has 45). */
    public const CLASSES = ['022' => '022 · Others', '008' => '008 · e-Commerce: e-invoice to the buyer', '003' => '003 · Computers, smartphones or tablets',
        '010' => '010 · Education fees', '026' => '026 · Subscriptions to books, journals and the like', '038' => '038 · Sports equipment and fees', '044' => '044 · Vouchers, gift cards and loyalty points'];

    /** Where the calls go instead, for tests (a local stand-in): ['api' => 'http://127.0.0.1:PORT']. */
    public static array $hosts = [];

    private const NS = ['_D' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2', '_A' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
        '_B' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2'];
    private const SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';

    private ?array $signer = null;
    private bool $signerRead = false;

    public function __construct(private array $c, private array $store)
    {
    }

    public static function fields(): array
    {
        $w = ['when' => 'einvoice'];
        return [
            ['key' => 'einvoice', 'label' => 'Send e-invoices to LHDN MyInvois', 'type' => 'select', 'default' => '',
                'options' => ['' => 'No', 'sandbox' => 'Yes, to the sandbox (to try it out)', 'production' => 'Yes, for real (production)'],
                'help' => 'For Malaysian businesses that must issue e-invoices. Sales under RM3 million a year are usually exempt: check with LHDN or your accountant.'],
            ['key' => 'einvoice_client_id', 'label' => 'MyInvois client ID', 'type' => 'text',
                'help' => 'MyInvois portal › your company › Representatives › View and register ERP. The sandbox and production each have their own.'] + $w,
            ['key' => 'einvoice_client_secret', 'label' => 'MyInvois client secret', 'type' => 'secret'] + $w,
            ['key' => 'einvoice_tin', 'label' => 'Your tax identification number (TIN)', 'type' => 'text', 'placeholder' => 'C1234567890'] + $w,
            ['key' => 'einvoice_id_type', 'label' => 'Registered with', 'type' => 'select', 'default' => 'BRN', 'options' => self::ID_TYPES] + $w,
            ['key' => 'einvoice_id_no', 'label' => 'Registration or ID number', 'type' => 'text', 'placeholder' => '202401012345',
                'help' => 'The SSM number of a company or business; a sole trader\'s MyKad number.'] + $w,
            ['key' => 'einvoice_sst', 'label' => 'SST registration number', 'type' => 'text',
                'help' => 'Leave it empty when you aren\'t registered, or to use the tax number in Settings › Store › Tax.'] + $w,
            ['key' => 'einvoice_msic', 'label' => 'MSIC code', 'type' => 'text', 'default' => '47912', 'help' => 'The 5 digits of your business activity. 47912 is retail over the Internet.'] + $w,
            ['key' => 'einvoice_activity', 'label' => 'Business activity', 'type' => 'text', 'default' => 'Retail sale of any kind of product over the Internet'] + $w,
            ['key' => 'einvoice_line1', 'label' => 'Business street address', 'type' => 'text', 'placeholder' => '12 Jalan Contoh'] + $w,
            ['key' => 'einvoice_postcode', 'label' => 'Postcode', 'type' => 'text', 'placeholder' => '50450'] + $w,
            ['key' => 'einvoice_city', 'label' => 'City', 'type' => 'text', 'placeholder' => 'Kuala Lumpur'] + $w,
            ['key' => 'einvoice_state', 'label' => 'State', 'type' => 'select', 'default' => '14', 'options' => self::STATES] + $w,
            ['key' => 'einvoice_phone', 'label' => 'Business phone', 'type' => 'text', 'placeholder' => '+60123456789'] + $w,
            ['key' => 'einvoice_class', 'label' => 'What you sell (LHDN classification)', 'type' => 'select', 'default' => '022', 'options' => self::CLASSES] + $w,
            ['key' => 'einvoice_tax_type', 'label' => 'The tax your store charges is', 'type' => 'select', 'default' => '01', 'options' => ['01' => 'Sales tax', '02' => 'Service tax'],
                'help' => 'Used only when the store charges tax (Settings › Store › Tax).'] + $w,
            ['key' => 'einvoice_cert', 'label' => 'Digital certificate (optional)', 'type' => 'secret', 'multiline' => true,
                'help' => 'To sign your e-invoices (version 1.1): your certificate and its private key as PEM, or a .p12 file in base64. Without one, e-invoices go unsigned (version 1.0), which MyInvois still accepts.'] + $w,
            ['key' => 'einvoice_pass', 'label' => 'Certificate password', 'type' => 'secret'] + $w,
            ['key' => 'einvoice_batch', 'label' => 'Send each month\'s consolidated e-invoice by itself', 'type' => 'toggle', 'default' => '1',
                'help' => 'From the 1st: every sale of the month before that had no e-invoice of its own, as LHDN wants within 7 days.'] + $w,
        ];
    }

    private function c(string $k): string
    {
        return trim((string) ($this->c[$k] ?? ''));
    }

    public function env(): string
    {
        return $this->c('einvoice') === 'production' ? 'production' : 'sandbox';
    }

    private function api(): string
    {
        return rtrim(self::$hosts['api'] ?? ($this->env() === 'production' ? 'https://api.myinvois.hasil.gov.my' : 'https://preprod-api.myinvois.hasil.gov.my'), '/');
    }

    /** The page anyone can open to check a validated e-invoice (what its QR code holds). */
    public static function shareLink(string $env, string $uuid, string $longId): string
    {
        return ($env === 'production' ? 'https://myinvois.hasil.gov.my' : 'https://preprod.myinvois.hasil.gov.my') . '/' . rawurlencode($uuid) . '/share/' . rawurlencode($longId);
    }

    /** LHDN's code for a state written by a buyer ("W.P. Kuala Lumpur", "Penang", "10"), or ''. */
    public static function stateCode(string $name): string
    {
        return Countries::myState($name);
    }

    /** What stops sending, in a sentence for the owner, or null. */
    public function problem(): ?string
    {
        if ($this->c('einvoice_client_id') === '' || $this->c('einvoice_client_secret') === '') {
            return 'MyInvois needs your client ID and client secret.';
        }
        if (!preg_match('/^[A-Z]{1,2}\d{6,14}$/', strtoupper($this->c('einvoice_tin')))) {
            return 'Add your tax identification number (TIN), like C1234567890 or IG1234567890.';
        }
        if ($this->c('einvoice_id_no') === '') {
            return 'Add your registration or ID number (SSM, or MyKad for a sole trader).';
        }
        if (!preg_match('/^\d{5}$/', $this->c('einvoice_msic'))) {
            return 'The MSIC code is 5 digits, like 47912.';
        }
        if ($this->c('einvoice_line1') === '' || $this->c('einvoice_city') === '' || !preg_match('/^\d{5}$/', $this->c('einvoice_postcode'))) {
            return 'Add your business address: the street, the 5-digit postcode and the city.';
        }
        if (self::phone($this->c('einvoice_phone')) === 'NA') {
            return 'Add your business phone, like +60123456789.';
        }
        if (strtoupper((string) ($this->store['currency'] ?? '')) !== 'MYR') {
            return 'MyInvois e-invoices are in ringgit, and this store sells in ' . $this->store['currency'] . '.';
        }
        try {
            $this->signer();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        return null;
    }

    /** Sign in, and check the store's own TIN with its registration number. Null when both work. */
    public function test(): ?string
    {
        if ($p = $this->problem()) {
            return $p;
        }
        try {
            $this->token(true);
            $tin = strtoupper($this->c('einvoice_tin'));
            $r = $this->call('GET', '/api/v1.0/taxpayer/validate/' . rawurlencode($tin) . '?' . http_build_query(['idType' => $this->idType(), 'idValue' => $this->c('einvoice_id_no')]));
            if ($r['status'] === 404) {
                return 'Signed in, but MyInvois doesn\'t know TIN ' . $tin . ' with that registration or ID number.';
            }
            return $r['status'] === 200 ? null : 'Signed in, but checking your TIN failed: ' . self::why($r);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
    }

    // ---- Calls -------------------------------------------------------------------------------------------

    private function token(bool $fresh = false): string
    {
        $key = 'myinvois_token_' . substr(sha1($this->api() . '|' . $this->c('einvoice_client_id')), 0, 16);
        $t = json_decode((string) Settings::get($key, ''), true);
        if (!$fresh && is_array($t) && ($t['exp'] ?? 0) > time() + 120 && ($t['token'] ?? '') !== '') {
            return (string) $t['token'];
        }
        $r = $this->send('POST', $this->api() . '/connect/token', ['Content-Type: application/x-www-form-urlencoded'],
            ['client_id' => $this->c('einvoice_client_id'), 'client_secret' => $this->c('einvoice_client_secret'), 'grant_type' => 'client_credentials', 'scope' => 'InvoicingAPI']);
        if ($r['status'] === 429 || $r['status'] >= 500) {
            throw new Busy('MyInvois is busy (' . $r['status'] . '). It tries again shortly.');
        }
        $token = (string) ($r['json']['access_token'] ?? '');
        if ($r['status'] !== 200 || $token === '') {
            $why = (string) ($r['json']['error'] ?? '');
            throw new \RuntimeException(in_array($why, ['invalid_client', 'unauthorized_client', 'unauthorised_client'], true)
                ? 'MyInvois didn\'t accept the client ID and secret (the ' . ($this->env() === 'production' ? 'production keys aren\'t the sandbox\'s' : 'sandbox keys aren\'t the production ones') . ').'
                : 'MyInvois refused the sign-in: ' . ((string) ($r['json']['error_description'] ?? '') ?: ($why ?: 'HTTP ' . $r['status'])));
        }
        Settings::set($key, (string) json_encode(['token' => $token, 'exp' => time() + max(300, (int) ($r['json']['expires_in'] ?? 3600))]), true);
        return $token;
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        for ($try = 0; ; $try++) {
            $headers = ['Authorization: Bearer ' . $this->token($try > 0), 'Accept: application/json', 'Accept-Language: en'];
            if ($body !== null) {
                $headers[] = 'Content-Type: application/json';
            }
            $r = $this->send($method, $this->api() . $path, $headers, $body);
            if ($r['status'] === 401 && $try === 0) {
                continue; // the token ran out: a new one, once
            }
            if ($r['status'] === 429 || $r['status'] >= 500) {
                throw new Busy('MyInvois is busy (' . $r['status'] . '). It tries again shortly.');
            }
            if ($r['status'] === 422 && str_contains($r['body'], 'DuplicateSubmission')) {
                throw new Busy('MyInvois saw the same submission a moment ago. It tries again shortly.');
            }
            return $r;
        }
    }

    private function send(string $method, string $url, array $headers, array|string|null $body): array
    {
        try {
            return Http::request($method, $url, $headers, $body, 40);
        } catch (\RuntimeException $e) {
            throw new Busy('MyInvois didn\'t answer: ' . $e->getMessage());
        }
    }

    /**
     * Send documents (each ['code' => its number, 'json' => the document]). Returns ['submission' => id,
     * 'accepted' => [code => uuid], 'rejected' => [code => why]]. Accepted means received: MyInvois
     * then checks each one (status()).
     */
    public function submit(array $docs): array
    {
        $r = $this->call('POST', '/api/v1.0/documentsubmissions/', ['documents' => array_map(fn(array $d) => ['format' => 'JSON', 'document' => base64_encode($d['json']),
            'documentHash' => hash('sha256', $d['json']), 'codeNumber' => (string) $d['code']], array_values($docs))]);
        if ($r['status'] !== 202 && $r['status'] !== 200) {
            throw new \RuntimeException('MyInvois refused the submission: ' . self::why($r));
        }
        $j = array_change_key_case((array) $r['json']);
        $out = ['submission' => (string) ($j['submissionuid'] ?? ''), 'accepted' => [], 'rejected' => []];
        foreach ((array) ($j['accepteddocuments'] ?? []) as $a) {
            $a = array_change_key_case((array) $a);
            $out['accepted'][(string) ($a['invoicecodenumber'] ?? '')] = (string) ($a['uuid'] ?? '');
        }
        foreach ((array) ($j['rejecteddocuments'] ?? []) as $x) {
            $x = array_change_key_case((array) $x);
            $out['rejected'][(string) ($x['invoicecodenumber'] ?? '')] = self::errorText((array) ($x['error'] ?? [])) ?: 'Rejected, with no reason given.';
        }
        return $out;
    }

    /** Where a sent document stands: ['status' => valid|invalid|cancelled|pending, 'long_id', 'error']. */
    public function status(string $uuid, string $submission = ''): array
    {
        $doc = [];
        if ($submission !== '') {
            $r = $this->call('GET', '/api/v1.0/documentsubmissions/' . rawurlencode($submission) . '?pageNo=1&pageSize=100');
            if ($r['status'] !== 200) {
                throw new Busy('Couldn\'t read the submission: ' . self::why($r));
            }
            foreach ((array) (array_change_key_case((array) $r['json'])['documentsummary'] ?? []) as $s) {
                $s = array_change_key_case((array) $s);
                if (strcasecmp((string) ($s['uuid'] ?? ''), $uuid) === 0) {
                    $doc = $s;
                    break;
                }
            }
        } else {
            $r = $this->call('GET', '/api/v1.0/documents/' . rawurlencode($uuid) . '/details');
            $doc = $r['status'] === 200 ? array_change_key_case((array) $r['json']) : [];
        }
        $long = (string) ($doc['longid'] ?? '');
        return match (strtolower((string) ($doc['status'] ?? ''))) {
            'valid' => $long !== '' ? ['status' => 'valid', 'long_id' => $long, 'error' => ''] : ['status' => 'pending', 'long_id' => '', 'error' => ''],
            'invalid' => ['status' => 'invalid', 'long_id' => '', 'error' => $this->errors($uuid)],
            'cancelled' => ['status' => 'cancelled', 'long_id' => $long, 'error' => ''],
            default => ['status' => 'pending', 'long_id' => '', 'error' => ''],
        };
    }

    /** Why the tax office found a document invalid, from its validation steps. */
    private function errors(string $uuid): string
    {
        try {
            $r = $this->call('GET', '/api/v1.0/documents/' . rawurlencode($uuid) . '/details');
        } catch (\RuntimeException) {
            return 'The tax office found it invalid (the reasons couldn\'t be read).';
        }
        $v = array_change_key_case((array) (array_change_key_case((array) $r['json'])['validationresults'] ?? []));
        $why = [];
        foreach ((array) ($v['validationsteps'] ?? []) as $s) {
            $s = array_change_key_case((array) $s);
            if (strtolower((string) ($s['status'] ?? '')) === 'invalid') {
                $why[] = trim(($s['name'] ?? '') . ': ' . (is_array($s['error'] ?? null) ? self::errorText($s['error']) : (string) ($s['error'] ?? '')), ': ');
            }
        }
        return mb_substr(implode(' · ', $why) ?: 'The tax office found it invalid.', 0, 2000);
    }

    /** Cancel a validated e-invoice (allowed within 72 hours). False once that time is over: send a refund note. */
    public function cancel(string $uuid, string $reason): bool
    {
        $r = $this->call('PUT', '/api/v1.0/documents/state/' . rawurlencode($uuid) . '/state', ['status' => 'cancelled', 'reason' => mb_substr($reason, 0, 300)]);
        if ($r['status'] === 200) {
            return true;
        }
        if (str_contains($r['body'], 'OperationPeriodOver')) {
            return false;
        }
        throw new \RuntimeException('MyInvois didn\'t cancel it: ' . self::why($r));
    }

    // ---- Documents ---------------------------------------------------------------------------------------

    /** An invoice on its own, for the buyer who gave their tax details (or their MyKad or passport number). */
    public function invoiceDocument(array $inv): array
    {
        $d = json_col($inv['data']);
        return $this->finish((string) $inv['number'], $this->build((string) $inv['number'], '01', $d, $this->buyer($d), $this->itemLines($d), ['means' => self::means((string) ($d['method_id'] ?? ''))]));
    }

    /** A refund note for an invoice sent on its own: what was refunded, pointing at the e-invoice. */
    public function refundDocument(array $inv): array
    {
        $d = json_col($inv['data']);
        $total = (int) $inv['total_minor'];
        $amount = min($total, (int) $inv['refunded_minor'] ?: $total);
        $parts = $this->parts($inv, $amount);
        $n = array_sum(array_column($parts, 'base'));
        $code = mb_substr((string) $inv['number'], 0, 46) . '-R';
        $line = ['desc' => 'Refund for invoice ' . $inv['number'], 'qty' => 1, 'price' => $n, 'sub' => $n, 'off' => 0, 'n' => $n, 'class' => $this->classCode(), 'taxes' => $parts];
        return $this->finish($code, $this->build($code, '04', $d, $this->buyer($d), [$line],
            ['billing' => [['InvoiceDocumentReference' => [['ID' => [['_' => (string) $inv['number']]], 'UUID' => [['_' => (string) $inv['einvoice_uuid']]]]]]]]));
    }

    /** The month's consolidated e-invoice: one line per receipt (invoice), to "General Public". */
    public function batchDocument(array $batch, array $invoices): array
    {
        $lines = [];
        foreach ($invoices as $inv) {
            $paid = (int) $inv['total_minor'] - (int) $inv['refunded_minor'];
            if ($paid <= 0) {
                continue;
            }
            $parts = $this->parts($inv, $paid);
            $n = array_sum(array_column($parts, 'base'));
            $lines[] = ['desc' => 'Receipt ' . $inv['number'], 'qty' => 1, 'price' => $n, 'sub' => $n, 'off' => 0, 'n' => $n, 'class' => '004', 'taxes' => $parts];
        }
        if (!$lines) {
            throw new \RuntimeException('Nothing to send for ' . $batch['month'] . ': every sale was refunded.');
        }
        $from = $batch['month'] . '-01';
        $code = 'CON-' . str_replace('-', '', (string) $batch['month']) . '-' . (int) $batch['part'];
        $first = $invoices ? json_col($invoices[0]['data']) : [];
        $public = ['PartyIdentification' => self::ids('EI00000000010', 'BRN', 'NA', 'NA'),
            'PostalAddress' => [self::address('NA', '', '', '17')],
            'PartyLegalEntity' => [['RegistrationName' => [['_' => 'General Public']]]],
            'Contact' => [['Telephone' => [['_' => 'NA']], 'ElectronicMail' => [['_' => 'NA']]]]];
        return $this->finish($code, $this->build($code, '01', $first, $public, $lines,
            ['period' => [['StartDate' => [['_' => $from]], 'EndDate' => [['_' => date('Y-m-t', (int) strtotime($from))]], 'Description' => [['_' => 'Monthly']]]]]));
    }

    /**
     * An invoice's lines as LHDN sums them, from what the invoice kept: each item, delivery as a line,
     * the discount code's share on each (spread by price, as the tax was), and the tax per line, adding
     * up to the tax of each rate. With prices that include the tax, the amounts are without it.
     */
    private function itemLines(array $d): array
    {
        $tax = is_array($d['tax'] ?? null) ? $d['tax'] : null;
        $incl = !empty($tax['included']);
        $m = (array) ($d['money'] ?? []);
        $rows = [];
        foreach ((array) ($d['lines'] ?? []) as $l) {
            $rows[] = ['desc' => (string) $l['name'], 'qty' => max(1, (int) $l['qty']), 'g' => max(0, (int) $l['amount']), 'rate' => $tax ? max(0, (int) ($l['tax_bp'] ?? 0)) : 0, 'ship' => false, 'off' => 0];
        }
        $ship = max(0, (int) ($m['shipping'] ?? 0));
        if ($ship > 0) {
            $rows[] = ['desc' => 'Delivery', 'qty' => 1, 'g' => $ship, 'rate' => $tax && !empty($tax['ship']) ? max(0, (int) ($tax['rate'] ?? 0)) : 0, 'ship' => true, 'off' => 0];
        }
        $shipOff = $tax ? min($ship, max(0, (int) ($tax['ship_off'] ?? 0))) : 0;
        $pool = array_keys(array_filter($rows, fn($r) => !$tax || !$r['ship']));
        $offs = self::spread(array_map(fn($k) => $rows[$k]['g'], $pool), max(0, (int) ($m['discount'] ?? 0)) - $shipOff, true);
        foreach ($pool as $j => $k) {
            $rows[$k]['off'] = $offs[$j];
        }
        foreach ($rows as $k => $r) {
            if ($r['ship'] && $tax) {
                $rows[$k]['off'] = $shipOff;
            }
        }
        // The tax of each rate (as the order kept it), shared over that rate's lines.
        $kept = [];
        foreach ((array) ($tax['lines'] ?? []) as $tl) {
            $kept[(int) $tl['rate']] = ($kept[(int) $tl['rate']] ?? 0) + (int) $tl['tax'];
        }
        $byRate = [];
        foreach ($rows as $k => $r) {
            $byRate[$r['rate']][] = $k;
        }
        foreach ($byRate as $rate => $keys) {
            $after = array_map(fn($k) => $rows[$k]['g'] - $rows[$k]['off'], $keys);
            $t = $rate > 0 ? ($kept[$rate] ?? Tax::amount(array_sum($after), $rate, $incl)) : 0;
            foreach (self::spread($after, $t, false) as $j => $part) {
                $rows[$keys[$j]]['t'] = $part;
            }
        }
        $out = [];
        foreach ($rows as $r) {
            $after = $r['g'] - $r['off'];
            $n = $incl ? $after - $r['t'] : $after;
            $off = $incl && $r['rate'] > 0 ? (int) round($r['off'] * 10000 / (10000 + $r['rate'])) : $r['off'];
            $sub = $n + $off;
            // Price × quantity has to come out exact; when it can't (tax taken out of a price), it's one line of the lot.
            [$qty, $price, $desc] = $sub % $r['qty'] === 0 ? [$r['qty'], intdiv($sub, $r['qty']), $r['desc']] : [1, $sub, $r['desc'] . ' × ' . $r['qty']];
            $out[] = ['desc' => $desc, 'qty' => $qty, 'price' => $price, 'sub' => $sub, 'off' => $off, 'n' => $n, 'class' => $this->classCode(),
                'taxes' => [['rate' => $r['rate'], 'type' => $this->taxType($r['rate']), 'base' => $n, 'tax' => $r['t']]]];
        }
        return $out;
    }

    /** An invoice's money by tax rate, for $amount of its total: [['rate', 'type', 'base' (without tax), 'tax']]. */
    private function parts(array $inv, int $amount): array
    {
        $d = json_col($inv['data']);
        $tax = is_array($d['tax'] ?? null) ? $d['tax'] : null;
        $incl = !empty($tax['included']);
        $total = (int) $inv['total_minor'];
        $out = [];
        foreach ((array) ($tax['lines'] ?? []) as $l) {
            $out[] = ['rate' => (int) $l['rate'], 'gross' => $incl ? (int) $l['base'] : (int) $l['base'] + (int) $l['tax'], 'tax' => (int) $l['tax']];
        }
        $rest = $total - array_sum(array_column($out, 'gross'));
        if ($rest > 0 || !$out) {
            $out[] = ['rate' => 0, 'gross' => max(0, $rest), 'tax' => 0];
        }
        if ($amount !== $total && $total > 0) {
            $gross = self::spread(array_column($out, 'gross'), $amount, false);
            foreach ($out as $k => $o) {
                $out[$k] = ['rate' => $o['rate'], 'gross' => $gross[$k], 'tax' => $o['gross'] > 0 ? min($gross[$k], (int) round($o['tax'] * $gross[$k] / $o['gross'])) : 0];
            }
        }
        return array_map(fn($o) => ['rate' => $o['rate'], 'type' => $this->taxType($o['rate']), 'base' => $o['gross'] - $o['tax'], 'tax' => $o['tax']], $out);
    }

    /** $total shared over $amounts by size (the last cents to the biggest). $cap: never more than they add up to. */
    private static function spread(array $amounts, int $total, bool $cap): array
    {
        $amounts = array_values($amounts);
        $sum = array_sum($amounts);
        $total = max(0, $cap ? min($total, $sum) : $total);
        if (!$amounts) {
            return [];
        }
        $out = array_map(fn($a) => $sum > 0 ? intdiv(max(0, $a) * $total, $sum) : 0, $amounts);
        $biggest = 0;
        foreach ($amounts as $k => $a) {
            if ($a > $amounts[$biggest]) {
                $biggest = $k;
            }
        }
        $out[$biggest] += $total - array_sum($out);
        return $out;
    }

    private function build(string $id, string $type, array $d, array $buyer, array $lines, array $extra = []): array
    {
        $groups = [];
        $ubl = [];
        $net = 0;
        foreach (array_values($lines) as $i => $l) {
            $lineTax = 0;
            $subs = [];
            foreach ($l['taxes'] as $t) {
                $lineTax += $t['tax'];
                $subs[] = ['TaxableAmount' => self::amt($t['base']), 'TaxAmount' => self::amt($t['tax']), 'Percent' => [['_' => $t['rate'] / 100]], 'TaxCategory' => self::category($t['type'])];
                $g = $t['type'] . ':' . $t['rate'];
                $groups[$g] = ['type' => $t['type'], 'base' => ($groups[$g]['base'] ?? 0) + $t['base'], 'tax' => ($groups[$g]['tax'] ?? 0) + $t['tax']];
            }
            $net += $l['n'];
            $line = ['ID' => [['_' => (string) ($i + 1)]], 'InvoicedQuantity' => [['_' => $l['qty'], 'unitCode' => 'C62']], 'LineExtensionAmount' => self::amt($l['n'])];
            if ($l['off'] > 0) {
                $line['AllowanceCharge'] = [['ChargeIndicator' => [['_' => false]], 'AllowanceChargeReason' => [['_' => 'Discount']], 'Amount' => self::amt($l['off'])]];
            }
            $ubl[] = $line + [
                'TaxTotal' => [['TaxAmount' => self::amt($lineTax), 'TaxSubtotal' => $subs]],
                'Item' => [['CommodityClassification' => [['ItemClassificationCode' => [['_' => $l['class'], 'listID' => 'CLASS']]]], 'Description' => [['_' => mb_substr($l['desc'], 0, 300)]]]],
                'Price' => [['PriceAmount' => self::amt($l['price'])]],
                'ItemPriceExtension' => [['Amount' => self::amt($l['sub'])]],
            ];
        }
        $taxSum = array_sum(array_column($groups, 'tax'));
        $doc = ['ID' => [['_' => mb_substr($id, 0, 50)]], 'IssueDate' => [['_' => gmdate('Y-m-d')]], 'IssueTime' => [['_' => gmdate('H:i:s') . 'Z']],
            'InvoiceTypeCode' => [['_' => $type, 'listVersionID' => $this->signer() ? '1.1' : '1.0']], 'DocumentCurrencyCode' => [['_' => 'MYR']], 'TaxCurrencyCode' => [['_' => 'MYR']]];
        if (isset($extra['period'])) {
            $doc['InvoicePeriod'] = $extra['period'];
        }
        if (isset($extra['billing'])) {
            $doc['BillingReference'] = $extra['billing'];
        }
        $doc['AccountingSupplierParty'] = [['Party' => [$this->supplier((string) ($d['seller']['name'] ?? '') ?: (string) $this->store['name'])]]];
        $doc['AccountingCustomerParty'] = [['Party' => [$buyer]]];
        if (!empty($extra['means'])) {
            $doc['PaymentMeans'] = [['PaymentMeansCode' => [['_' => $extra['means']]]]];
        }
        $doc['TaxTotal'] = [['TaxAmount' => self::amt($taxSum), 'TaxSubtotal' => array_values(array_map(fn($g) => ['TaxableAmount' => self::amt($g['base']), 'TaxAmount' => self::amt($g['tax']),
            'TaxCategory' => self::category($g['type'])], $groups))]];
        $doc['LegalMonetaryTotal'] = [['LineExtensionAmount' => self::amt($net), 'TaxExclusiveAmount' => self::amt($net), 'TaxInclusiveAmount' => self::amt($net + $taxSum),
            'PayableAmount' => self::amt($net + $taxSum)]];
        $doc['InvoiceLine'] = $ubl;
        return $doc;
    }

    private function finish(string $code, array $invoice): array
    {
        $doc = self::NS + ['Invoice' => [$invoice]];
        if ($s = $this->signer()) {
            $doc = self::sign($doc, $s['cert'], $s['key']);
        }
        return ['code' => $code, 'json' => self::minify($doc)];
    }

    private function supplier(string $name): array
    {
        $contact = ['Telephone' => [['_' => self::phone($this->c('einvoice_phone'))]]];
        if (filter_var((string) ($this->store['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            $contact['ElectronicMail'] = [['_' => (string) $this->store['email']]];
        }
        return [
            'IndustryClassificationCode' => [['_' => $this->c('einvoice_msic'), 'name' => mb_substr($this->c('einvoice_activity') ?: 'NOT APPLICABLE', 0, 300)]],
            'PartyIdentification' => self::ids(strtoupper($this->c('einvoice_tin')), $this->idType(), $this->c('einvoice_id_no'), $this->sst()),
            'PostalAddress' => [self::address($this->c('einvoice_line1'), $this->c('einvoice_city'), $this->c('einvoice_postcode'), $this->c('einvoice_state') ?: '14', 'MYS')],
            'PartyLegalEntity' => [['RegistrationName' => [['_' => mb_substr($name, 0, 300)]]]],
            'Contact' => [$contact],
        ];
    }

    /** The buyer as they gave their details: their TIN, or LHDN's general one with their MyKad or passport. */
    private function buyer(array $d): array
    {
        $b = (array) ($d['buyer'] ?? []);
        $type = array_key_exists((string) ($b['id_type'] ?? ''), self::ID_TYPES) ? (string) $b['id_type'] : 'NRIC';
        $tin = strtoupper((string) ($b['tin'] ?? ''));
        if ($tin === '') {
            $tin = $type === 'PASSPORT' ? 'EI00000000020' : 'EI00000000010';
        }
        $email = (string) ($b['email'] ?? '');
        return [
            'PartyIdentification' => self::ids($tin, $type, (string) ($b['id_no'] ?? '') ?: '000000000000', (string) ($b['sst'] ?? '') ?: 'NA'),
            'PostalAddress' => [self::address((string) ($b['line1'] ?? '') ?: 'NA', (string) ($b['city'] ?? ''), (string) ($b['postcode'] ?? ''), self::stateCode((string) ($b['state'] ?? '')) ?: '17')],
            'PartyLegalEntity' => [['RegistrationName' => [['_' => mb_substr((string) ($b['name'] ?? '') ?: 'NA', 0, 300)]]]],
            'Contact' => [['Telephone' => [['_' => self::phone((string) ($b['phone'] ?? ''))]], 'ElectronicMail' => [['_' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : 'NA']]]],
        ];
    }

    private static function ids(string $tin, string $type, string $no, string $sst): array
    {
        return [['ID' => [['_' => $tin, 'schemeID' => 'TIN']]], ['ID' => [['_' => mb_substr($no, 0, 30), 'schemeID' => $type]]],
            ['ID' => [['_' => mb_substr($sst, 0, 35) ?: 'NA', 'schemeID' => 'SST']]], ['ID' => [['_' => 'NA', 'schemeID' => 'TTX']]]];
    }

    private static function address(string $line, string $city, string $postcode, string $state, string $country = 'MYS'): array
    {
        $parts = array_slice(mb_str_split(trim($line) ?: 'NA', 150), 0, 3);
        return ['CityName' => [['_' => mb_substr(trim($city), 0, 50)]], 'PostalZone' => [['_' => mb_substr(trim($postcode), 0, 10)]], 'CountrySubentityCode' => [['_' => $state]],
            'AddressLine' => array_map(fn($p) => ['Line' => [['_' => $p]]], $parts),
            'Country' => [['IdentificationCode' => [['_' => $country, 'listID' => 'ISO3166-1', 'listAgencyID' => '6']]]]];
    }

    private static function category(string $type): array
    {
        return [['ID' => [['_' => $type]], 'TaxScheme' => [['ID' => [['_' => 'OTH', 'schemeID' => 'UN/ECE 5153', 'schemeAgencyID' => '6']]]]]];
    }

    /** An amount in ringgit: a JSON number, whole when it is (12, 12.5, 12.34). */
    private static function amt(int $minor): array
    {
        return [['_' => $minor % 100 === 0 ? intdiv($minor, 100) : $minor / 100, 'currencyID' => 'MYR']];
    }

    /** A phone number as LHDN wants it (+60123456789), or NA. */
    public static function phone(string $phone): string
    {
        $digits = Countries::intl($phone, 'MY');
        return $digits !== '' && strlen($digits) >= 7 && strlen($digits) <= 19 ? '+' . $digits : 'NA';
    }

    /** LHDN's payment mode for a payment method: cash on delivery, bank transfer, card, or others (FPX and wallets mixed). */
    private static function means(string $method): string
    {
        return match (true) {
            $method === 'cod' => '01',
            str_contains($method, 'bank') => '03',
            $method === 'stripe' => '04',
            default => '08',
        };
    }

    private function idType(): string
    {
        return array_key_exists($this->c('einvoice_id_type'), self::ID_TYPES) ? $this->c('einvoice_id_type') : 'BRN';
    }

    private function sst(): string
    {
        return $this->c('einvoice_sst') ?: (Tax::of($this->store)['number'] ?: 'NA');
    }

    private function classCode(): string
    {
        return array_key_exists($this->c('einvoice_class'), self::CLASSES) ? $this->c('einvoice_class') : '022';
    }

    private function taxType(int $rate): string
    {
        return $rate > 0 ? ($this->c('einvoice_tax_type') === '02' ? '02' : '01') : '06';
    }

    /** A readable reason from a MyInvois error (its error object, or an OAuth or plain one). */
    private static function why(array $r): string
    {
        $j = (array) ($r['json'] ?? []);
        if (is_array($j['error'] ?? null)) {
            return self::errorText($j['error']) ?: 'HTTP ' . $r['status'];
        }
        $msg = trim((string) ($j['error_description'] ?? $j['message'] ?? $j['title'] ?? (is_string($j['error'] ?? null) ? $j['error'] : '')));
        return $msg !== '' ? $msg : 'HTTP ' . $r['status'] . ($r['body'] !== '' ? ': ' . mb_substr(strip_tags($r['body']), 0, 200) : '');
    }

    private static function errorText(array $e, int $depth = 0): string
    {
        $e = array_change_key_case($e);
        $text = trim((string) ($e['error'] ?? $e['message'] ?? ''));
        $code = (string) ($e['errorcode'] ?? $e['code'] ?? '');
        $where = (string) ($e['propertypath'] ?? $e['propertyname'] ?? $e['target'] ?? '');
        $out = trim(($code !== '' ? $code . ' ' : '') . $text . ($where !== '' ? ' (' . $where . ')' : ''));
        if ($depth < 3) {
            foreach (array_slice((array) ($e['innererror'] ?? $e['details'] ?? []), 0, 8) as $inner) {
                if (is_array($inner) && ($t = self::errorText($inner, $depth + 1)) !== '') {
                    $out .= ($out !== '' ? ' · ' : '') . $t;
                }
            }
        }
        return mb_substr($out, 0, 2000);
    }

    // ---- Signing (version 1.1) -----------------------------------------------------------------------------

    /** The certificate and key, or null without one. Throws, in words for the owner, when they can't be used. */
    public function signer(): ?array
    {
        if ($this->signerRead) {
            return $this->signer;
        }
        $raw = trim((string) ($this->c['einvoice_cert'] ?? ''));
        $pass = (string) ($this->c['einvoice_pass'] ?? '');
        if ($raw === '') {
            $this->signerRead = true;
            return null;
        }
        $cert = $key = null;
        if (str_contains($raw, '-----BEGIN')) {
            if (preg_match('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $raw, $cm)) {
                $cert = openssl_x509_read($cm[0]) ?: null;
            }
            if (preg_match('/-----BEGIN (?:RSA |ENCRYPTED )?PRIVATE KEY-----.+?-----END (?:RSA |ENCRYPTED )?PRIVATE KEY-----/s', $raw, $km)) {
                $key = openssl_pkey_get_private($km[0], $pass) ?: null;
            }
        } elseif (($bin = base64_decode((string) preg_replace('/\s+/', '', $raw), true)) !== false && openssl_pkcs12_read($bin, $p12, $pass)) {
            $cert = openssl_x509_read($p12['cert']) ?: null;
            $key = openssl_pkey_get_private($p12['pkey']) ?: null;
        } else {
            throw new \RuntimeException('The certificate couldn\'t be opened: paste it as PEM, or check the .p12 password. (An old .p12 may need: openssl pkcs12 -in file.p12 -nodes)');
        }
        if (!$cert) {
            throw new \RuntimeException('No certificate found in what was pasted (it starts with -----BEGIN CERTIFICATE-----).');
        }
        if (!$key) {
            throw new \RuntimeException('The private key is missing, or its password is wrong.');
        }
        if (!openssl_x509_check_private_key($cert, $key)) {
            throw new \RuntimeException('That private key doesn\'t belong to that certificate.');
        }
        $info = (array) openssl_x509_parse($cert);
        if ((int) ($info['validTo_time_t'] ?? 0) < time()) {
            throw new \RuntimeException('Your digital certificate expired on ' . gmdate('j M Y', (int) ($info['validTo_time_t'] ?? 0)) . '.');
        }
        $this->signerRead = true;
        return $this->signer = ['cert' => $cert, 'key' => $key];
    }

    /** JSON the way LHDN hashes it: minified, slashes and Unicode as they are, numbers in their shortest form. */
    public static function minify(array $doc): string
    {
        $was = (string) ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        try {
            return json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } finally {
            ini_set('serialize_precision', $was);
        }
    }

    /** The parts of a signature that tests check against LHDN's own signed samples. */
    public static function digests(array $doc): array
    {
        $ext = $doc['Invoice'][0]['UBLExtensions'] ?? [];
        unset($doc['Invoice'][0]['UBLExtensions'], $doc['Invoice'][0]['Signature']);
        $sig = $ext[0]['UBLExtension'][0]['ExtensionContent'][0]['UBLDocumentSignatures'][0]['SignatureInformation'][0]['Signature'][0] ?? [];
        $props = $sig['Object'][0]['QualifyingProperties'][0] ?? [];
        $der = base64_decode((string) ($sig['KeyInfo'][0]['X509Data'][0]['X509Certificate'][0]['_'] ?? ''));
        return ['doc' => base64_encode(hash('sha256', self::minify($doc), true)), 'props' => $props ? base64_encode(hash('sha256', self::minify($props), true)) : '',
            'cert' => base64_encode(hash('sha256', $der, true))];
    }

    /**
     * Sign a document (version 1.1): the minified document without its signature parts is signed with
     * RSA SHA-256, and its digest, the certificate's and the signed properties' go in UBLExtensions.
     */
    public static function sign(array $doc, \OpenSSLCertificate $cert, \OpenSSLAsymmetricKey $key, ?string $at = null): array
    {
        unset($doc['Invoice'][0]['UBLExtensions'], $doc['Invoice'][0]['Signature']);
        $plain = self::minify($doc);
        if (!openssl_sign($plain, $raw, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Signing failed: ' . openssl_error_string());
        }
        openssl_x509_export($cert, $pem);
        $b64 = (string) preg_replace('/-----[^-]+-----|\s+/', '', $pem);
        $info = (array) openssl_x509_parse($cert);
        $issuer = self::dn((array) ($info['issuer'] ?? []));
        $serial = self::decimal((string) ($info['serialNumberHex'] ?? '0'));
        $digest = fn(string $v) => [['DigestMethod' => [['_' => '', 'Algorithm' => self::SHA256]], 'DigestValue' => [['_' => $v]]]];
        $props = ['Target' => 'signature', 'SignedProperties' => [['Id' => 'id-xades-signed-props', 'SignedSignatureProperties' => [[
            'SigningTime' => [['_' => $at ?? gmdate('Y-m-d\TH:i:s\Z')]],
            'SigningCertificate' => [['Cert' => [['CertDigest' => $digest(base64_encode(hash('sha256', base64_decode($b64), true))),
                'IssuerSerial' => [['X509IssuerName' => [['_' => $issuer]], 'X509SerialNumber' => [['_' => $serial]]]]]]]],
        ]]]]];
        $signature = [
            'Id' => 'signature',
            'Object' => [['QualifyingProperties' => [$props]]],
            'KeyInfo' => [['X509Data' => [['X509Certificate' => [['_' => $b64]], 'X509SubjectName' => [['_' => self::dn((array) ($info['subject'] ?? []))]],
                'X509IssuerSerial' => [['X509IssuerName' => [['_' => $issuer]], 'X509SerialNumber' => [['_' => $serial]]]]]]]],
            'SignatureValue' => [['_' => base64_encode($raw)]],
            'SignedInfo' => [['SignatureMethod' => [['_' => '', 'Algorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256']],
                'Reference' => [
                    ['Type' => 'http://uri.etsi.org/01903/v1.3.2#SignedProperties', 'URI' => '#id-xades-signed-props'] + $digest(base64_encode(hash('sha256', self::minify($props), true)))[0],
                    ['Type' => '', 'URI' => ''] + $digest(base64_encode(hash('sha256', $plain, true)))[0],
                ]]],
        ];
        $doc['Invoice'][0]['UBLExtensions'] = [['UBLExtension' => [['ExtensionURI' => [['_' => 'urn:oasis:names:specification:ubl:dsig:enveloped:xades']],
            'ExtensionContent' => [['UBLDocumentSignatures' => [['SignatureInformation' => [['ID' => [['_' => 'urn:oasis:names:specification:ubl:signature:1']],
                'ReferencedSignatureID' => [['_' => 'urn:oasis:names:specification:ubl:signature:Invoice']], 'Signature' => [$signature]]]]]]]]]]];
        $doc['Invoice'][0]['Signature'] = [['ID' => [['_' => 'urn:oasis:names:specification:ubl:signature:Invoice']], 'SignatureMethod' => [['_' => 'urn:oasis:names:specification:ubl:dsig:enveloped:xades']]]];
        return $doc;
    }

    /** A distinguished name as LHDN's samples write it: the parts last to first, "CN=..., O=..., C=MY". */
    public static function dn(array $parts): string
    {
        $names = ['emailAddress' => 'E', 'serialNumber' => 'SERIALNUMBER', 'organizationIdentifier' => 'OID.2.5.4.97', 'ST' => 'S', 'street' => 'STREET', 'GN' => 'G', 'title' => 'T'];
        $out = [];
        foreach ($parts as $k => $vals) {
            foreach ((array) $vals as $v) {
                $k2 = $names[$k] ?? (preg_match('/^\d+(\.\d+)+$/', (string) $k) ? 'OID.' . $k : (string) $k);
                $v = (string) $v;
                $out[] = $k2 . '=' . (preg_match('/[,+="\n<>#;]|^\s|\s$/', $v) ? '"' . str_replace('"', '""', $v) . '"' : $v);
            }
        }
        return implode(', ', array_reverse($out));
    }

    /** A hexadecimal serial number in decimal (no bcmath needed). */
    public static function decimal(string $hex): string
    {
        $digits = [0];
        foreach (str_split(strtolower(ltrim($hex, '0x')) ?: '0') as $h) {
            $carry = hexdec($h);
            foreach ($digits as $i => $d) {
                $v = $d * 16 + $carry;
                $digits[$i] = $v % 10;
                $carry = intdiv($v, 10);
            }
            while ($carry > 0) {
                $digits[] = $carry % 10;
                $carry = intdiv($carry, 10);
            }
        }
        return ltrim(implode('', array_reverse($digits)), '0') ?: '0';
    }
}
