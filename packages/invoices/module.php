<?php
// Invoices: a numbered invoice for every paid order, issued once it's paid (online payments once
// any upsells are in; cash on delivery and bank transfer when the order is marked paid). Each
// store numbers its own with no gaps (a prefix such as INV-{YYYY}- and the next number), and an
// invoice keeps a copy of the seller, the buyer, the lines and the money as they were, so it never
// changes afterwards: a refund marks it. Buyers open it from the thank-you page and the receipt
// email (the order's private link), print it, or download it as a PDF, in the store's language.
// In Malaysia, invoices can also go to LHDN's MyInvois (MyInvois.php): on their own for buyers who
// give their tax number, and once a month together for everyone else (the consolidated e-invoice).

declare(strict_types=1);

namespace Pkg\Invoices;

use Venturi\Countries;
use Venturi\Db;
use Venturi\Lang;
use Venturi\Money;
use Venturi\Orders;
use Venturi\Packages;
use Venturi\Publisher;
use Venturi\Tax;

require_once __DIR__ . '/Pdf.php';
require_once __DIR__ . '/MyInvois.php';

final class Module extends \Venturi\Module
{
    /** The words of an invoice, in the buyer's language (app/Lang.php, group "Invoices"). */
    public const WORDS = ['Invoice', 'Invoice number', 'Date', 'Order', 'Paid with', 'Status', 'Bill to', 'Description', 'Qty', 'Unit price', 'Amount',
        'Subtotal', 'Delivery', 'Discount', 'Total', 'Paid', 'Refunded', 'Refunded on %s', 'Cancelled', 'Page %s of %s', 'Registration no.', 'Tax no.', 'Tax ID',
        'Total before tax', 'Download PDF', 'Includes %s', 'Validated by LHDN MyInvois', 'e-Invoice code', 'Scan to check this e-invoice'];

    public function fields(): array
    {
        return array_merge([
            ['key' => 'seller', 'label' => 'Business name on invoices', 'type' => 'text', 'placeholder' => 'Your registered business name',
                'help' => 'Leave it empty to use the store\'s name.'],
            ['key' => 'reg', 'label' => 'Registration number', 'type' => 'text', 'placeholder' => '202401012345',
                'help' => 'Your company or business registration number (SSM in Malaysia), shown under the name.'],
            ['key' => 'address', 'label' => 'Business address', 'type' => 'textarea', 'placeholder' => "12 Jalan Contoh\n50450 Kuala Lumpur"],
            ['key' => 'contact', 'label' => 'Email or phone on invoices', 'type' => 'text', 'help' => 'Leave it empty to use the store\'s email.'],
            ['key' => 'prefix', 'label' => 'Numbers start with', 'type' => 'text', 'default' => 'INV-{YYYY}-',
                'help' => '{YYYY} is the year, {YY} its last two digits and {MM} the month. The number comes after it.'],
            ['key' => 'digits', 'label' => 'Digits in the number', 'type' => 'select', 'default' => '5',
                'options' => ['3' => '3, like 001', '4' => '4, like 0001', '5' => '5, like 00001', '6' => '6, like 000001']],
            ['key' => 'next', 'label' => 'Next number', 'type' => 'text', 'placeholder' => '1',
                'help' => 'To carry on from invoices you made elsewhere. Numbers never go back or repeat.'],
            ['key' => 'notes', 'label' => 'Note on every invoice', 'type' => 'textarea', 'placeholder' => 'Thank you for your order.'],
            ['key' => 'link', 'label' => 'Show buyers their invoice', 'type' => 'toggle', 'default' => '1',
                'help' => 'A link on the thank-you page and in the receipt email, once the order is paid.'],
        ], MyInvois::fields());
    }

    public function ready(): ?string
    {
        $store = current_store();
        return $store ? $this->einvoice($store)?->problem() : null;
    }

    public function boot(): void
    {
        $admin = ['auth', 'role:admin'];
        $this->get('/_v/invoice/{token}', fn(string $t) => $this->show($t, false));
        $this->get('/_v/invoice/{token}/pdf', fn(string $t) => $this->show($t, true));
        $this->post('/_v/invoice/{token}/tin', fn(string $t) => $this->buyerTin($t));
        $this->get('/studio/modules/invoices/export', fn() => $this->export(), $admin);
        $this->post('/studio/modules/invoices/issue', fn() => $this->issueMissing(), $admin);
        $this->post('/studio/modules/invoices/test', fn() => $this->testEinvoice(), $admin);
        $this->post('/studio/modules/invoices/batch', fn() => $this->sendBatchNow(), $admin);
        $this->post('/studio/modules/invoices/{id}/send', fn(string $id) => $this->sendOneNow((int) $id), $admin);

        // Online payments: once the order is complete (upsells in). Paid by hand: when it's marked paid.
        $this->on('order.paid', fn(array $o, $store = null) => $this->issueFor((int) $o['id']));
        $this->on('order.status', function (array $o, $from = '', $to = '') {
            if (in_array((string) $to, ['paid', 'fulfilled'], true) && Packages::gateway((string) $o['payment_method'])?->isOffline()) {
                $this->issueFor((int) $o['id']);
            }
            if (in_array((string) $to, ['refunded', 'cancelled', 'returned'], true)) {
                $this->refunded((int) $o['id'], (string) $to, 0);
            }
        });
        $this->on('order.refunded', fn(array $o, $amount = 0, $store = null) => $this->refunded((int) $o['id'], 'refunded', (int) $amount));
        $this->on('receipt.links', fn(array $links, array $o = [], array $store = []) => $this->receiptLink($links, $o, $store));
        $this->handle('einvoice', fn(array $p) => $this->sendOne((int) ($p['id'] ?? 0)));
        $this->handle('einvoice.check', fn(array $p) => $this->checkOne((int) ($p['id'] ?? 0)));
        $this->handle('einvoice.refund', fn(array $p) => $this->refundOne((int) ($p['id'] ?? 0)));
        $this->handle('batch', fn(array $p) => $this->sendBatch((int) ($p['store_id'] ?? 0), (string) ($p['month'] ?? '')));
        $this->on('daily', fn() => $this->daily());
    }

    // ---- Issuing ---------------------------------------------------------------------------------------

    /** The invoice for an order once it's paid (issued now if it has none yet), or null. Safe to call again. */
    public function issueFor(int $orderId): ?array
    {
        if ($have = Db::one('SELECT * FROM invoices WHERE order_id = ?', [$orderId])) {
            return $have;
        }
        $o = Db::one('SELECT * FROM orders WHERE id = ?', [$orderId]);
        if (!$o || $o['paid_at'] === null || !in_array($o['status'], ['paid', 'fulfilled'], true) || ((int) $o['total_minor'] <= 0 && $o['coupon'] === '')) {
            return null;
        }
        $store = Publisher::loadStore((int) $o['store_id']);
        if (!$store) {
            return null;
        }
        $sid = (int) $store['id'];
        $data = $this->snapshot($o, $store);
        try {
            $id = Db::tx(function () use ($o, $store, $sid, $data) {
                // The store's counter row is locked until the invoice is in: two at once never share a number.
                Db::run('INSERT IGNORE INTO invoice_counters (store_id, next) VALUES (?, 1)', [$sid]);
                $n = max(1, (int) Db::value('SELECT next FROM invoice_counters WHERE store_id = ? FOR UPDATE', [$sid]), (int) $this->setting('next', '1', $store));
                $number = $this->number($n, $store);
                for ($i = 0; $i < 10000 && Db::value('SELECT id FROM invoices WHERE store_id = ? AND number = ?', [$sid, $number]); $i++) {
                    $number = $this->number(++$n, $store);
                }
                $now = now();
                $id = Db::insert('invoices', ['store_id' => $sid, 'order_id' => $o['id'], 'number' => $number, 'status' => 'paid', 'currency' => $o['currency'],
                    'total_minor' => (int) $o['total_minor'], 'tax_minor' => (int) $o['tax_minor'], 'data' => $data,
                    'einvoice' => $this->einvoice($store) ? 'waiting' : '', 'issued_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
                Db::run('UPDATE invoice_counters SET next = ? WHERE store_id = ?', [$n + 1, $sid]);
                return $id;
            });
        } catch (\PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return Db::one('SELECT * FROM invoices WHERE order_id = ?', [$orderId]); // issued a moment ago by the other delivery
            }
            throw $e;
        }
        $inv = Db::one('SELECT * FROM invoices WHERE id = ?', [$id]);
        $this->remember('invoice', 'ok', 'Invoice ' . $inv['number'] . ' for order #' . $o['number'] . '.', (string) $o['number'], $sid);
        return $inv;
    }

    /** INV-2026-00042: the prefix (with the year and month in the store's time zone) and the number. */
    public function number(int $n, array $store): string
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone((string) ($store['timezone'] ?: 'UTC')));
        $prefix = strtr($this->setting('prefix', 'INV-{YYYY}-', $store), ['{YYYY}' => $now->format('Y'), '{YY}' => $now->format('y'), '{MM}' => $now->format('m')]);
        $prefix = mb_substr((string) preg_replace('/[^\p{L}\p{N}\/._ -]/u', '', $prefix), 0, 24);
        $digits = max(1, min(10, (int) $this->setting('digits', '5', $store)));
        return $prefix . str_pad((string) max(1, $n), $digits, '0', STR_PAD_LEFT);
    }

    /** What the invoice keeps: the seller and the buyer as they are now, the lines and the money. */
    private function snapshot(array $o, array $store): array
    {
        $v = Orders::view($o);
        $a = $v['address'];
        $place = array_values(array_filter([
            trim(($a['line1'] ?? '') . ', ' . ($a['line2'] ?? ''), ', '),
            trim(($a['postcode'] ?? '') . ' ' . ($a['city'] ?? '')),
            trim((string) ($a['state'] ?? '')),
            !empty($a['country']) ? Countries::name((string) $a['country']) : '',
        ], fn($l) => $l !== ''));
        $tax = json_col($o['tax'] ?? null) ?: null;
        return [
            'seller' => [
                'name' => trim($this->setting('seller', '', $store)) ?: (string) $store['name'],
                'reg' => trim($this->setting('reg', '', $store)),
                'tax_no' => (string) ($tax['number'] ?? '') ?: Tax::of($store)['number'],
                'address' => array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $this->setting('address', '', $store))), fn($l) => $l !== '')),
                'contact' => trim($this->setting('contact', '', $store)) ?: (string) $store['email'],
            ],
            'buyer' => ['name' => (string) $o['name'], 'email' => (string) $o['email'], 'phone' => (string) $o['phone'], 'address' => $place,
                'country' => (string) ($a['country'] ?? ''), 'state' => (string) ($a['state'] ?? ''), 'city' => (string) ($a['city'] ?? ''), 'postcode' => (string) ($a['postcode'] ?? ''),
                'line1' => trim(($a['line1'] ?? '') . ' ' . ($a['line2'] ?? '')), 'tin' => '', 'id_type' => '', 'id_no' => ''],
            'lines' => array_map(fn($i) => ['name' => (string) $i['name'], 'qty' => max(1, (int) $i['qty']), 'unit' => (int) $i['unit_minor'], 'amount' => (int) $i['total_minor'],
                'tax_bp' => (int) ($i['tax_bp'] ?? 0)], $v['items']),
            'money' => ['subtotal' => (int) $o['subtotal_minor'], 'shipping' => (int) $o['shipping_minor'], 'discount' => (int) $o['discount_minor'], 'coupon' => (string) $o['coupon'],
                'tax' => (int) $o['tax_minor'], 'total' => (int) $o['total_minor']],
            'tax' => $tax,
            'method' => (string) $v['method_name'],
            'method_id' => (string) $o['payment_method'],
            'order' => (int) $o['number'],
            'ordered_at' => (string) $o['created_at'],
            'paid_at' => (string) $o['paid_at'],
            'notes' => trim($this->setting('notes', '', $store)),
        ];
    }

    /** A refund (or a cancelled or returned order after it was paid) marks the invoice; it keeps its number. */
    private function refunded(int $orderId, string $how, int $amount): void
    {
        $inv = Db::one('SELECT * FROM invoices WHERE order_id = ?', [$orderId]);
        if (!$inv) {
            return;
        }
        $o = Db::one('SELECT status, paid_minor, total_minor FROM orders WHERE id = ?', [$orderId]);
        $refunded = $amount > 0 ? min((int) $inv['total_minor'], (int) $inv['refunded_minor'] + $amount) : (int) $inv['total_minor'];
        $status = $how === 'refunded' && $refunded < (int) $inv['total_minor'] && ($o['status'] ?? '') !== 'refunded' ? 'paid' : ($how === 'refunded' ? 'refunded' : 'cancelled');
        Db::update('invoices', ['status' => $status, 'refunded_minor' => $refunded, 'refunded_at' => $inv['refunded_at'] ?? now(), 'updated_at' => now()], 'id = ?', [$inv['id']]);
        if (in_array($inv['einvoice'], ['valid', 'submitted'], true) && $inv['einvoice_uuid']) {
            $this->queue('einvoice.refund', ['id' => (int) $inv['id']], 0, 4);
        }
    }

    /** Paid orders since the module was turned on that have no invoice (a job that failed): issue them now. */
    private function issueMissing(): never
    {
        $n = 0;
        foreach (Db::all("SELECT o.id FROM orders o LEFT JOIN invoices i ON i.order_id = o.id WHERE o.store_id = ? AND i.id IS NULL AND o.paid_at IS NOT NULL
                          AND o.status IN ('paid', 'fulfilled') AND o.paid_at >= ? ORDER BY o.paid_at, o.id LIMIT 500", [store_id(), $this->since()]) as $r) {
            $n += $this->issueFor((int) $r['id']) ? 1 : 0;
        }
        flash('ok', $n ? 'Issued ' . $n . ' invoice' . ($n === 1 ? '' : 's') . '.' : 'Every paid order has its invoice.');
        redirect('studio/modules/invoices');
    }

    /** When the module was first turned on (invoices start from there). */
    private function since(): string
    {
        $at = (string) \Venturi\Settings::get('invoices_since', '');
        if ($at === '') {
            $at = now();
            \Venturi\Settings::set('invoices_since', $at);
        }
        return $at;
    }

    public function enabled(): void
    {
        $this->since();
    }

    // ---- What buyers see ----------------------------------------------------------------------------

    /** The link in the receipt (thank-you page and email), once the order is paid. */
    private function receiptLink(array $links, array $o, array $store): array
    {
        if (!$o || !$store || $this->setting('link', '1', $store) !== '1' || empty($o['paid_at']) || !in_array($o['status'] ?? '', ['paid', 'fulfilled', 'refunded'], true)) {
            return $links;
        }
        $links[] = ['label' => Lang::t('Invoice', $store), 'url' => Publisher::origin($store, true) . site_path('_v/invoice/' . $o['token'])];
        return $links;
    }

    /** The invoice page (or its PDF), opened with the order's private link. */
    private function show(string $token, bool $pdf): never
    {
        $o = preg_match('/^[A-Za-z0-9_-]{30,60}$/', $token) ? Db::one('SELECT * FROM orders WHERE token = ?', [$token]) : null;
        $inv = $o ? $this->issueFor((int) $o['id']) : null;
        if (!$inv) {
            abort(404);
        }
        $store = Publisher::loadStore((int) $inv['store_id']);
        $doc = $this->document($inv, $store, $pdf);
        if ($pdf) {
            $bytes = Pdf::render($doc);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $inv['number']) . '.pdf"');
            header('Content-Length: ' . strlen($bytes));
            header('Cache-Control: private, no-store');
            header('X-Robots-Tag: noindex');
            echo $bytes;
            exit;
        }
        $this->page($store, $doc, $inv, $o);
    }

    /** What an invoice says, line by line, for the page and the PDF alike, in the store's language. */
    public function document(array $inv, array $store, bool $pdf = false): array
    {
        $d = json_col($inv['data']);
        $cur = (string) $inv['currency'];
        $w = [];
        foreach (self::WORDS as $k) {
            $w[$k] = Lang::t($k, $store);
        }
        $fmt = fn(int $m) => $pdf ? self::pdfMoney($m, $cur) : money($m, $cur);
        $seller = $d['seller'] ?? [];
        $buyer = $d['buyer'] ?? [];
        $m = $d['money'] ?? [];
        $sellerLines = [];
        if (($seller['reg'] ?? '') !== '') {
            $sellerLines[] = $w['Registration no.'] . ' ' . $seller['reg'];
        }
        if (($seller['tax_no'] ?? '') !== '') {
            $sellerLines[] = trim((string) ($d['tax']['name'] ?? '') . ' ' . $w['Tax no.']) . ' ' . $seller['tax_no'];
        }
        $sellerLines = array_merge($sellerLines, (array) ($seller['address'] ?? []));
        if (($seller['contact'] ?? '') !== '') {
            $sellerLines[] = $seller['contact'];
        }
        $buyerLines = array_values(array_filter(array_merge((array) ($buyer['address'] ?? []), [(string) ($buyer['email'] ?? ''), (string) ($buyer['phone'] ?? '')]), fn($l) => $l !== ''));
        if (($buyer['tin'] ?? '') !== '') {
            $buyerLines[] = $w['Tax ID'] . ' ' . $buyer['tin'];
        }
        $rows = array_map(fn($l) => [(string) $l['name'], (string) (int) $l['qty'], $fmt((int) $l['unit']), $fmt((int) $l['amount'])], (array) ($d['lines'] ?? []));
        $tax = (int) ($m['tax'] ?? 0);
        $label = Tax::label($d['tax'] ?? null, $store);
        $totals = [[$w['Subtotal'], $fmt((int) ($m['subtotal'] ?? 0)), false]];
        if ((int) ($m['shipping'] ?? 0) > 0) {
            $totals[] = [$w['Delivery'], $fmt((int) $m['shipping']), false];
        }
        if ((int) ($m['discount'] ?? 0) > 0) {
            $totals[] = [$w['Discount'] . (($m['coupon'] ?? '') !== '' ? ' (' . $m['coupon'] . ')' : ''), '−' . $fmt((int) $m['discount']), false];
        }
        if ($tax > 0 && empty($d['tax']['included'])) {
            $totals[] = [$label, $fmt($tax), false];
        }
        $totals[] = [$w['Total'], $fmt((int) ($m['total'] ?? 0)), true];
        if ($tax > 0 && !empty($d['tax']['included'])) {
            $totals[] = [$label, $fmt($tax), false];
            $totals[] = [$w['Total before tax'], $fmt((int) ($m['total'] ?? 0) - $tax), false];
        }
        if ((int) $inv['refunded_minor'] > 0) {
            $totals[] = [$w['Refunded'], '−' . $fmt((int) $inv['refunded_minor']), false];
        }
        $date = fn(?string $utc) => $utc ? self::date($utc, $store) : '';
        $status = match ($inv['status']) {
            'refunded' => $inv['refunded_at'] ? sprintf($w['Refunded on %s'], $date($inv['refunded_at'])) : $w['Refunded'],
            'cancelled' => $w['Cancelled'],
            default => $w['Paid'],
        };
        $qr = null;
        $qrLines = [];
        if ($inv['einvoice'] === 'valid' && $inv['einvoice_uuid'] && $inv['einvoice_long']) {
            $link = MyInvois::shareLink($this->einvoiceEnv($store), (string) $inv['einvoice_uuid'], (string) $inv['einvoice_long']);
            $qr = \Venturi\QrCode::matrix($link);
            $qrLines = [$w['Validated by LHDN MyInvois'], $w['e-Invoice code'] . ' ' . $inv['einvoice_uuid'], $w['Scan to check this e-invoice'], $link];
        } elseif ($inv['batch_id'] && ($b = Db::one("SELECT * FROM invoice_batches WHERE id = ? AND status = 'valid'", [$inv['batch_id']]))) {
            $link = MyInvois::shareLink($this->einvoiceEnv($store), (string) $b['uuid'], (string) $b['long_id']);
            $qr = \Venturi\QrCode::matrix($link);
            $qrLines = [$w['Validated by LHDN MyInvois'], $w['e-Invoice code'] . ' ' . $b['uuid'], $w['Scan to check this e-invoice'], $link];
        }
        return [
            'words' => $w,
            'number' => (string) $inv['number'],
            'date' => $date($inv['issued_at']),
            'status' => $status,
            'paid' => $inv['status'] === 'paid',
            'order' => '#' . (int) ($d['order'] ?? 0),
            'paid_with' => (string) ($d['method'] ?? ''),
            'seller_name' => (string) ($seller['name'] ?? ''),
            'seller_lines' => $sellerLines,
            'buyer_name' => (string) ($buyer['name'] ?? ''),
            'buyer_lines' => $buyerLines,
            'rows' => $rows,
            'totals' => $totals,
            'notes' => ($d['notes'] ?? '') !== '' ? [(string) $d['notes']] : [],
            'qr' => $qr,
            'qr_lines' => $qrLines,
            'qr_link' => $link ?? '',
            'currency' => $cur,
        ];
    }

    /** A date in the store's time zone, written the way its language writes dates. */
    public static function date(string $utc, array $store): string
    {
        $d = (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone((string) ($store['timezone'] ?: 'UTC')));
        return match ((string) ($store['locale'] ?: 'en')) {
            'en' => $d->format('j M Y'),
            'de' => $d->format('d.m.Y'),
            default => $d->format('d/m/Y'),
        };
    }

    /** An amount the PDF's fonts can write: the currency's symbol when they have it, else its code. */
    public static function pdfMoney(int $minor, string $cur): string
    {
        $s = money($minor, $cur);
        return Pdf::writable($s) ? $s : Money::major($minor, $cur) . ' ' . $cur;
    }

    private function page(array $store, array $d, array $inv, array $o): never
    {
        $w = $d['words'];
        $t = fn(string $k) => e($w[$k] ?? $k);
        $base = site_path('_v/invoice/' . $o['token']);
        $rows = '';
        foreach ($d['rows'] as [$desc, $qty, $unit, $amount]) {
            $rows .= '<tr><td>' . e($desc) . '</td><td class="n">' . e($qty) . '</td><td class="n">' . e($unit) . '</td><td class="n">' . e($amount) . '</td></tr>';
        }
        $totals = '';
        foreach ($d['totals'] as [$label, $value, $strong]) {
            $totals .= '<div class="r' . ($strong ? ' tot' : '') . '"><span>' . e($label) . '</span><span>' . e($value) . '</span></div>';
        }
        $meta = '';
        foreach ([['Invoice number', $d['number']], ['Date', $d['date']], ['Order', $d['order']], ['Paid with', $d['paid_with']], ['Status', $d['status']]] as [$k, $v]) {
            if ($v !== '') {
                $meta .= '<div><span>' . $t($k) . '</span><b' . ($k === 'Status' ? ' class="' . ($d['paid'] ? 'ok' : 'bad') . '"' : '') . '>' . e($v) . '</b></div>';
            }
        }
        $lines = fn(array $ls) => implode('', array_map(fn($l) => '<span>' . e($l) . '</span>', $ls));
        $qr = $d['qr_link'] !== '' ? '<div class="qr">' . \Venturi\QrCode::svg($d['qr_link'], ['size' => 120]) . '<p><b>' . e($d['qr_lines'][0]) . '</b><span>' . e($d['qr_lines'][1]) . '</span><span>' . e($d['qr_lines'][2]) . '</span><a href="' . e($d['qr_link']) . '" rel="noopener" target="_blank">' . e($d['qr_link']) . '</a></p></div>' : '';
        $tin = $this->tinForm($store, $inv, $o);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        echo '<!doctype html><html lang="' . e($store['locale'] ?: 'en') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . $t('Invoice') . ' ' . e($d['number']) . ' · ' . e($store['name']) . '</title>' . render('page/_small', ['store' => $store])
            . '<style>main{max-width:820px}.inv{border:1px solid var(--line);border-radius:var(--radius);padding:clamp(20px,4vw,40px);background:var(--bg)}'
            . '.top{display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap;margin:0 0 28px}.seller b{display:block;font-size:20px;margin:0 0 4px}'
            . '.seller span,.bill span{display:block;font-size:14px;color:var(--muted)}.title{font-size:28px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;text-align:right;margin:0 0 10px}'
            . '.meta div{display:flex;justify-content:flex-end;gap:12px;font-size:14px;padding:2px 0}.meta span{color:var(--muted)}.meta .ok{color:color-mix(in srgb,#15803d 72%,var(--text))}.meta .bad{color:color-mix(in srgb,#b91c1c 72%,var(--text))}'
            . '.bill{margin:0 0 22px}.bill small{display:block;font-size:12px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--muted);margin:0 0 4px}.bill b{display:block}'
            . 'table{width:100%;border-collapse:collapse;font-size:15px;margin:0 0 14px}th{text-align:left;font-size:13px;padding:9px 10px;background:color-mix(in srgb,var(--text) 6%,transparent)}'
            . 'td{padding:10px;border-bottom:1px solid var(--line);vertical-align:top}.n{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}'
            . '.sum{margin-left:auto;max-width:340px}.notes{font-size:14px;color:var(--muted);white-space:pre-line;margin:18px 0 0}'
            . '.qr{display:flex;gap:16px;align-items:center;margin:22px 0 0}.qr svg{width:120px;height:120px;flex:none;background:#fff;padding:6px;border-radius:6px}.qr p{margin:0;font-size:13px}.qr span{display:block;color:var(--muted);word-break:break-all}.qr a{display:block;color:var(--text);word-break:break-all;margin:4px 0 0}'
            . '.acts{display:flex;gap:10px;margin:0 0 16px;flex-wrap:wrap}.acts a{display:inline-flex;padding:10px 16px;border:1.5px solid var(--line);border-radius:var(--radius);color:var(--text);text-decoration:none;font-weight:600;font-size:15px}'
            . '.tin{margin:20px 0 0;border:1px solid var(--line);border-radius:var(--radius);padding:14px 16px}.tin summary{cursor:pointer;font-weight:600}.tin label{display:grid;gap:5px;margin:12px 0 0;font-size:14px;font-weight:600}'
            . '.tin input,.tin select{font:15px/1.4 var(--font);padding:10px 12px;border:1.5px solid var(--line);border-radius:var(--radius);background:var(--bg);color:var(--text)}'
            . '.tin button{margin:14px 0 0;font:600 15px var(--font);padding:11px 18px;border:0;border-radius:var(--radius);background:var(--accent);color:var(--accent-text);cursor:pointer}.tin p{font-size:14px;color:var(--muted);margin:8px 0 0}.tin-sent{font-size:14px;color:var(--muted);margin:18px 0 0}'
            . '@media (max-width:560px){.title,.meta div{text-align:left;justify-content:flex-start}th:nth-child(3),td:nth-child(3){display:none}}'
            . '@media print{body{padding:0;background:#fff;color:#111}.acts,.tin{display:none}.inv{border:0;padding:0}}</style></head><body><main>'
            . '<div class="acts"><a href="' . e($base . '/pdf') . '">' . $t('Download PDF') . '</a></div>'
            . '<div class="inv"><div class="top"><div class="seller">' . ($store['logo'] ? '<img class="logo" src="' . e(\Venturi\Media::url((string) $store['logo'], 480)) . '" alt="">' : '')
            . '<b>' . e($d['seller_name']) . '</b>' . $lines($d['seller_lines']) . '</div>'
            . '<div><p class="title">' . $t('Invoice') . '</p><div class="meta">' . $meta . '</div></div></div>'
            . '<div class="bill"><small>' . $t('Bill to') . '</small><b>' . e($d['buyer_name']) . '</b>' . $lines($d['buyer_lines']) . '</div>'
            . '<table><thead><tr><th>' . $t('Description') . '</th><th class="n">' . $t('Qty') . '</th><th class="n">' . $t('Unit price') . '</th><th class="n">' . $t('Amount') . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<div class="sum box">' . $totals . '</div>'
            . ($d['notes'] ? '<p class="notes">' . e(implode("\n", $d['notes'])) . '</p>' : '') . $qr . '</div>' . $tin
            . '</main></body></html>';
        exit;
    }

    // ---- MyInvois (Malaysia's e-invoices) -------------------------------------------------------------

    /** The store's MyInvois connection, or null while it's off. */
    public function einvoice(array $store): ?MyInvois
    {
        $c = [];
        foreach (MyInvois::KEYS as $k) {
            $c[$k] = $this->setting($k, '', $store);
        }
        return ($c['einvoice'] ?? '') !== '' ? new MyInvois($c, $store) : null;
    }

    private function einvoiceEnv(array $store): string
    {
        return $this->setting('einvoice', '', $store) === 'production' ? 'production' : 'sandbox';
    }

    /** Buyers who need an e-invoice in their business's name give their tax number on the invoice page. */
    private function tinForm(array $store, array $inv, array $o): string
    {
        $mi = $this->einvoice($store);
        $t = fn(string $k) => e(Lang::t($k, $store));
        $d = json_col($inv['data']);
        if ($mi && in_array($inv['einvoice'], ['queued', 'submitted'], true) && self::asked($d)) {
            return '<p class="tin-sent">' . $t('Your details are with LHDN MyInvois. Once your e-invoice is validated, its QR code shows on this invoice.') . '</p>';
        }
        if (!$mi || !in_array($inv['einvoice'], ['waiting', 'invalid'], true) || $inv['status'] !== 'paid' || !$this->tinOpen($inv, $store)) {
            return '';
        }
        $err = $inv['einvoice'] === 'invalid' && self::asked($d) ? '<p>' . $t('The tax office couldn\'t accept those details. Check them and send them again.') . '</p>' : '';
        return '<details class="tin"' . ($err ? ' open' : '') . '><summary>' . $t('Need an e-invoice in your name?') . '</summary>' . $err
            . '<form method="post" action="' . e(site_path('_v/invoice/' . $o['token'] . '/tin')) . '">'
            . '<p>' . $t('Give your tax details and we\'ll send this invoice to LHDN MyInvois in your name.') . '</p>'
            . '<label>' . $t('Business or full name') . '<input name="name" required maxlength="200" value="' . e((string) ($d['buyer']['name'] ?? '')) . '"></label>'
            . '<label>' . $t('Tax identification number (TIN)') . '<input name="tin" maxlength="20" placeholder="C1234567890" value="' . e((string) ($d['buyer']['tin'] ?? '')) . '"></label>'
            . '<p>' . $t('No TIN? Choose MyKad or passport below and give its number.') . '</p>'
            . '<label>' . $t('Registration or ID type') . '<select name="id_type">' . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . (($d['buyer']['id_type'] ?? 'BRN') === $k ? ' selected' : '') . '>' . $t($l) . '</option>',
                array_keys(MyInvois::ID_TYPES), MyInvois::ID_TYPES)) . '</select></label>'
            . '<label>' . $t('Registration or ID number') . '<input name="id_no" required maxlength="30" value="' . e((string) ($d['buyer']['id_no'] ?? '')) . '"></label>'
            . '<label>' . $t('SST registration number (if any)') . '<input name="sst" maxlength="35" value="' . e((string) ($d['buyer']['sst'] ?? '')) . '"></label>'
            . '<label>' . $t('Address') . '<input name="line1" required maxlength="190" value="' . e((string) ($d['buyer']['line1'] ?? '')) . '"></label>'
            . '<label>' . $t('Postcode') . '<input name="postcode" maxlength="10" value="' . e((string) ($d['buyer']['postcode'] ?? '')) . '"></label>'
            . '<label>' . $t('City') . '<input name="city" required maxlength="80" value="' . e((string) ($d['buyer']['city'] ?? '')) . '"></label>'
            . '<label>' . $t('State / region') . '<select name="state">' . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . (MyInvois::stateCode((string) ($d['buyer']['state'] ?? '')) === (string) $k ? ' selected' : '') . '>' . e($l) . '</option>',
                array_keys(MyInvois::STATES), MyInvois::STATES)) . '</select></label>'
            . '<label>' . $t('Email') . '<input name="email" type="email" maxlength="190" value="' . e((string) ($d['buyer']['email'] ?? '')) . '"></label>'
            . '<label>' . $t('Phone') . '<input name="phone" maxlength="30" value="' . e((string) ($d['buyer']['phone'] ?? '')) . '"></label>'
            . '<button type="submit">' . $t('Send my e-invoice') . '</button></form></details>';
    }

    /** True when the buyer gave their tax details for an e-invoice of their own. */
    private static function asked(array $d): bool
    {
        return ($d['buyer']['tin'] ?? '') !== '' || ($d['buyer']['id_no'] ?? '') !== '';
    }

    /** A buyer can ask for their own e-invoice until the month's consolidated one is sent. */
    private function tinOpen(array $inv, array $store): bool
    {
        return !$inv['batch_id'];
    }

    private function buyerTin(string $token): never
    {
        $o = preg_match('/^[A-Za-z0-9_-]{30,60}$/', $token) ? Db::one('SELECT * FROM orders WHERE token = ?', [$token]) : null;
        $inv = $o ? Db::one('SELECT * FROM invoices WHERE order_id = ?', [$o['id']]) : null;
        $store = $inv ? Publisher::loadStore((int) $inv['store_id']) : null;
        if (!$inv || !$store || !$this->einvoice($store) || !in_array($inv['einvoice'], ['waiting', 'invalid'], true) || !$this->tinOpen($inv, $store)) {
            abort(404);
        }
        if (\Venturi\Throttle::check('tin:' . client_ip(), 10, 3600)) {
            abort(429);
        }
        $d = json_col($inv['data']);
        $tin = strtoupper(preg_replace('/\s+/', '', (string) input('tin')));
        $type = array_key_exists((string) input('id_type'), MyInvois::ID_TYPES) ? (string) input('id_type') : 'BRN';
        $idNo = preg_replace('/[^A-Za-z0-9-]/', '', (string) input('id_no'));
        // A TIN, or none with a MyKad or passport number (LHDN's general TIN goes on the e-invoice then).
        if (preg_match('/^[A-Z0-9]{8,20}$/', $tin) || ($tin === '' && in_array($type, ['NRIC', 'PASSPORT', 'ARMY'], true) && strlen((string) $idNo) >= 6)) {
            $d['buyer'] = ['name' => mb_substr(trim((string) input('name')), 0, 200) ?: $d['buyer']['name'], 'tin' => $tin, 'id_type' => $type,
                'id_no' => mb_substr(preg_replace('/[^A-Za-z0-9-]/', '', (string) input('id_no')), 0, 30), 'sst' => mb_substr(trim((string) input('sst')), 0, 35),
                'line1' => mb_substr(trim((string) input('line1')), 0, 190), 'postcode' => mb_substr(trim((string) input('postcode')), 0, 10),
                'city' => mb_substr(trim((string) input('city')), 0, 80), 'state' => isset(MyInvois::STATES[(string) input('state')]) ? (string) input('state') : (string) ($d['buyer']['state'] ?? ''), 'country' => 'MY',
                'email' => filter_var(trim((string) input('email')), FILTER_VALIDATE_EMAIL) ?: (string) ($d['buyer']['email'] ?? ''),
                'phone' => mb_substr(trim((string) input('phone')), 0, 30) ?: (string) ($d['buyer']['phone'] ?? '')] + $d['buyer'];
            $d['buyer']['address'] = array_values(array_filter([$d['buyer']['line1'], trim($d['buyer']['postcode'] . ' ' . $d['buyer']['city']), MyInvois::STATES[$d['buyer']['state']] ?? '', 'Malaysia']));
            Db::update('invoices', ['data' => $d, 'einvoice' => 'queued', 'einvoice_error' => null, 'updated_at' => now()], 'id = ?', [$inv['id']]);
            $this->queue('einvoice', ['id' => (int) $inv['id']], 0, 5);
        }
        header('Location: ' . site_path('_v/invoice/' . $o['token']), true, 303);
        exit;
    }

    /** Send one invoice on its own (the buyer gave their tax number). */
    public function sendOne(int $id): void
    {
        $inv = Db::one('SELECT * FROM invoices WHERE id = ?', [$id]);
        $store = $inv ? Publisher::loadStore((int) $inv['store_id']) : null;
        $mi = $store ? $this->einvoice($store) : null;
        if (!$inv || !$mi || !in_array($inv['einvoice'], ['queued', 'invalid', 'waiting'], true) || $inv['batch_id']) {
            return;
        }
        try {
            $r = $mi->submit([$mi->invoiceDocument($inv)]);
        } catch (Busy $e) {
            throw $e; // MyInvois was busy or didn't answer: the job tries again later
        } catch (\Throwable $e) {
            Db::update('invoices', ['einvoice' => 'invalid', 'einvoice_error' => mb_substr($e->getMessage(), 0, 2000), 'updated_at' => now()], 'id = ?', [$id]);
            $this->remember('einvoice', 'failed', 'Invoice ' . $inv['number'] . ': ' . $e->getMessage(), (string) $inv['number'], (int) $inv['store_id']);
            return;
        }
        $doc = $r['accepted'][$inv['number']] ?? null;
        if ($doc) {
            Db::update('invoices', ['einvoice' => 'submitted', 'einvoice_uuid' => $doc, 'einvoice_submission' => $r['submission'], 'einvoice_error' => null, 'einvoice_at' => now(), 'updated_at' => now()], 'id = ?', [$id]);
            $this->queue('einvoice.check', ['id' => $id], 20, 8);
        } else {
            $why = $r['rejected'][$inv['number']] ?? 'The tax office didn\'t accept it.';
            Db::update('invoices', ['einvoice' => 'invalid', 'einvoice_error' => mb_substr($why, 0, 2000), 'updated_at' => now()], 'id = ?', [$id]);
            $this->remember('einvoice', 'failed', 'Invoice ' . $inv['number'] . ': ' . $why, (string) $inv['number'], (int) $inv['store_id']);
        }
    }

    /** Ask the tax office whether a sent invoice was validated (its long id makes the QR code). */
    public function checkOne(int $id): void
    {
        $inv = Db::one('SELECT * FROM invoices WHERE id = ?', [$id]);
        $store = $inv ? Publisher::loadStore((int) $inv['store_id']) : null;
        $mi = $store ? $this->einvoice($store) : null;
        if (!$inv || !$mi || $inv['einvoice'] !== 'submitted' || !$inv['einvoice_uuid']) {
            return;
        }
        $s = $mi->status((string) $inv['einvoice_uuid'], (string) $inv['einvoice_submission']);
        if ($s['status'] === 'valid') {
            Db::update('invoices', ['einvoice' => 'valid', 'einvoice_long' => $s['long_id'], 'einvoice_error' => null, 'updated_at' => now()], 'id = ?', [$id]);
            $this->remember('einvoice', 'ok', 'Invoice ' . $inv['number'] . ' was validated.', (string) $inv['number'], (int) $inv['store_id']);
        } elseif ($s['status'] === 'invalid') {
            Db::update('invoices', ['einvoice' => 'invalid', 'einvoice_error' => mb_substr($s['error'], 0, 2000), 'updated_at' => now()], 'id = ?', [$id]);
            $this->remember('einvoice', 'failed', 'Invoice ' . $inv['number'] . ': ' . $s['error'], (string) $inv['number'], (int) $inv['store_id']);
        } elseif ($s['status'] === 'cancelled') {
            Db::update('invoices', ['einvoice' => 'cancelled', 'updated_at' => now()], 'id = ?', [$id]);
        } else {
            throw new \RuntimeException('Still being checked by the tax office.'); // the job tries again later
        }
    }

    /** A refunded invoice that went to MyInvois: cancelled there within 72 hours, else a refund note. */
    public function refundOne(int $id): void
    {
        $inv = Db::one('SELECT * FROM invoices WHERE id = ?', [$id]);
        $store = $inv ? Publisher::loadStore((int) $inv['store_id']) : null;
        $mi = $store ? $this->einvoice($store) : null;
        if (!$inv || !$mi || !$inv['einvoice_uuid'] || $inv['refund_uuid']) {
            return;
        }
        // Cancelled outright within LHDN's 72 hours (when all of it was refunded); after that, a refund note.
        $within = $inv['einvoice_at'] && strtotime($inv['einvoice_at'] . ' UTC') > time() - 71 * 3600;
        if ($within && (int) $inv['refunded_minor'] >= (int) $inv['total_minor']
            && $mi->cancel((string) $inv['einvoice_uuid'], $inv['status'] === 'refunded' ? 'Order refunded' : 'Order cancelled')) {
            Db::update('invoices', ['einvoice' => 'cancelled', 'updated_at' => now()], 'id = ?', [$id]);
            $this->remember('einvoice', 'ok', 'Invoice ' . $inv['number'] . ' was cancelled at the tax office.', (string) $inv['number'], (int) $inv['store_id']);
            return;
        }
        $r = $mi->submit([$mi->refundDocument($inv)]);
        $uuid = reset($r['accepted']) ?: null;
        if (!$uuid) {
            throw new \RuntimeException('The refund note was refused: ' . (reset($r['rejected']) ?: 'no reason given'));
        }
        Db::update('invoices', ['refund_uuid' => $uuid, 'updated_at' => now()], 'id = ?', [$id]);
        $this->remember('einvoice', 'ok', 'Refund note for invoice ' . $inv['number'] . ' sent.', (string) $inv['number'], (int) $inv['store_id']);
    }

    /**
     * The month's consolidated e-invoice: every invoice of $month (Y-m, store time) not sent on its own,
     * in parts of up to 100 lines. Sent from the 1st, and the tax office wants it within 7 days.
     */
    public function sendBatch(int $storeId, string $month): void
    {
        $store = Publisher::loadStore($storeId);
        $mi = $store ? $this->einvoice($store) : null;
        if (!$mi || !preg_match('/^\d{4}-\d{2}$/', $month)) {
            return;
        }
        $tz = new \DateTimeZone((string) ($store['timezone'] ?: 'UTC'));
        $from = (new \DateTimeImmutable($month . '-01 00:00:00', $tz))->setTimezone(new \DateTimeZone('UTC'));
        $to = $from->setTimezone($tz)->modify('first day of next month')->setTimezone(new \DateTimeZone('UTC'));
        $rows = Db::all("SELECT * FROM invoices WHERE store_id = ? AND issued_at >= ? AND issued_at < ? AND batch_id IS NULL AND einvoice IN ('waiting', 'invalid') AND status = 'paid' ORDER BY id",
            [$storeId, $from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')]);
        $rows = array_values(array_filter($rows, fn($r) => !self::asked(json_col($r['data']))));
        foreach (array_chunk($rows, 100) as $i => $chunk) {
            $part = (int) Db::value('SELECT COALESCE(MAX(part), 0) FROM invoice_batches WHERE store_id = ? AND month = ?', [$storeId, $month]) + 1;
            $bid = Db::insert('invoice_batches', ['store_id' => $storeId, 'month' => $month, 'part' => $part, 'invoices' => count($chunk),
                'total_minor' => array_sum(array_column($chunk, 'total_minor')), 'tax_minor' => array_sum(array_column($chunk, 'tax_minor')), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
            Db::run('UPDATE invoices SET batch_id = ?, einvoice = \'batch\', updated_at = ? WHERE id IN (' . implode(',', array_map(fn($r) => (int) $r['id'], $chunk)) . ')', [$bid, now()]);
            $batch = Db::one('SELECT * FROM invoice_batches WHERE id = ?', [$bid]);
            try {
                $r = $mi->submit([$mi->batchDocument($batch, $chunk)]);
                $uuid = reset($r['accepted']) ?: null;
                Db::update('invoice_batches', $uuid
                    ? ['status' => 'submitted', 'uuid' => $uuid, 'submission' => $r['submission'], 'sent_at' => now(), 'error' => null, 'updated_at' => now()]
                    : ['status' => 'invalid', 'error' => mb_substr((string) (reset($r['rejected']) ?: 'Refused'), 0, 2000), 'updated_at' => now()], 'id = ?', [$bid]);
            } catch (\Throwable $e) {
                Db::update('invoice_batches', ['status' => 'invalid', 'error' => mb_substr($e->getMessage(), 0, 2000), 'updated_at' => now()], 'id = ?', [$bid]);
            }
            $b = Db::one('SELECT * FROM invoice_batches WHERE id = ?', [$bid]);
            if ($b['status'] === 'invalid') {
                // Free its invoices again, so the next try (or a buyer's own request) can take them.
                Db::run("UPDATE invoices SET batch_id = NULL, einvoice = 'waiting', updated_at = ? WHERE batch_id = ?", [now(), $bid]);
                $this->remember('einvoice', 'failed', 'Consolidated e-invoice ' . $month . ' part ' . $part . ': ' . $b['error'], $month, $storeId);
            } else {
                $this->remember('einvoice', 'ok', 'Consolidated e-invoice ' . $month . ' part ' . $part . ' sent (' . count($chunk) . ' invoices).', $month, $storeId);
            }
        }
    }

    /** Batches sent but not yet validated: ask again. */
    private function checkBatches(int $storeId): void
    {
        $store = Publisher::loadStore($storeId);
        $mi = $store ? $this->einvoice($store) : null;
        foreach ($mi ? Db::all("SELECT * FROM invoice_batches WHERE store_id = ? AND status = 'submitted'", [$storeId]) : [] as $b) {
            try {
                $s = $mi->status((string) $b['uuid'], (string) $b['submission']);
            } catch (\Throwable $e) {
                continue;
            }
            if ($s['status'] === 'valid') {
                Db::update('invoice_batches', ['status' => 'valid', 'long_id' => $s['long_id'], 'updated_at' => now()], 'id = ?', [$b['id']]);
            } elseif ($s['status'] === 'invalid') {
                Db::update('invoice_batches', ['status' => 'invalid', 'error' => mb_substr($s['error'], 0, 2000), 'updated_at' => now()], 'id = ?', [$b['id']]);
                Db::run("UPDATE invoices SET batch_id = NULL, einvoice = 'waiting', updated_at = ? WHERE batch_id = ?", [now(), $b['id']]);
            }
        }
    }

    /** Once a day: last month's consolidated e-invoice from the 1st (when the store sends it), and checks. */
    private function daily(): void
    {
        foreach (Db::all('SELECT id FROM stores WHERE deleted_at IS NULL') as $s) {
            $store = Publisher::loadStore((int) $s['id']);
            if (!$store || !$this->einvoice($store)) {
                continue;
            }
            $this->checkBatches((int) $store['id']);
            if ($this->setting('einvoice_batch', '1', $store) !== '1') {
                continue;
            }
            $now = new \DateTimeImmutable('now', new \DateTimeZone((string) ($store['timezone'] ?: 'UTC')));
            $last = $now->modify('first day of last month')->format('Y-m');
            if ((int) $now->format('j') <= 7) {
                $this->queue('batch', ['store_id' => (int) $store['id'], 'month' => $last], 0, 3);
            }
        }
    }

    private function testEinvoice(): never
    {
        $mi = $this->einvoice(current_store());
        if (!$mi) {
            flash('error', 'Turn on MyInvois and save its details first.');
            redirect('studio/modules/invoices');
        }
        $why = $mi->test();
        flash($why ? 'error' : 'ok', $why ?? 'It works: MyInvois accepted your client ID and secret (' . ($this->einvoiceEnv(current_store()) === 'production' ? 'production' : 'sandbox') . ').');
        redirect('studio/modules/invoices');
    }

    private function sendBatchNow(): never
    {
        $store = current_store();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) input('month')) ? (string) input('month') : '';
        if (!$this->einvoice($store) || $month === '') {
            flash('error', 'Turn on MyInvois and pick a month first.');
        } else {
            $this->sendBatch((int) $store['id'], $month);
            flash('ok', 'Sent what was left of ' . $month . '. The list shows how it went.');
        }
        redirect('studio/modules/invoices');
    }

    private function sendOneNow(int $id): never
    {
        $inv = Db::one('SELECT * FROM invoices WHERE id = ? AND store_id = ?', [$id, store_id()]);
        if ($inv && in_array($inv['einvoice'], ['invalid', 'queued'], true)) {
            $this->sendOne($id);
            $inv = Db::one('SELECT * FROM invoices WHERE id = ?', [$id]);
            flash($inv['einvoice'] === 'invalid' ? 'error' : 'ok', $inv['einvoice'] === 'invalid' ? 'Not accepted: ' . $inv['einvoice_error'] : 'Sent to MyInvois.');
        }
        redirect('studio/modules/invoices');
    }

    // ---- Studio -----------------------------------------------------------------------------------------

    public function panel(): string
    {
        $store = current_store();
        $sid = (int) $store['id'];
        $tz = new \DateTimeZone((string) ($store['timezone'] ?: 'UTC'));
        $rows = Db::all('SELECT i.*, o.token FROM invoices i JOIN orders o ON o.id = i.order_id WHERE i.store_id = ? ORDER BY i.id DESC LIMIT 60', [$sid]);
        $missing = (int) Db::value("SELECT COUNT(*) FROM orders o LEFT JOIN invoices i ON i.order_id = o.id WHERE o.store_id = ? AND i.id IS NULL AND o.paid_at IS NOT NULL
                                    AND o.status IN ('paid', 'fulfilled') AND o.paid_at >= ?", [$sid, $this->since()]);
        $mi = $this->einvoice($store);
        $h = '<div class="card card-body stack"><div class="row between wraps"><div><h3>Invoices</h3><p class="muted small">The next one will be <b class="mono">' . e($this->number(max(1,
            (int) Db::value('SELECT next FROM invoice_counters WHERE store_id = ?', [$sid]), (int) $this->setting('next', '1', $store)), $store)) . '</b>. Buyers open theirs from the thank-you page and the receipt email.</p></div>'
            . '<div class="row wraps"><a class="btn sm" href="' . e(studio_url('modules/invoices/export')) . '">' . icon('download', 'sm') . 'This year (CSV)</a>'
            . ($missing ? '<form method="post" action="' . e(studio_url('modules/invoices/issue')) . '">' . csrf_field() . '<button class="btn sm primary" type="submit">Issue ' . $missing . ' missing</button></form>' : '')
            . '</div></div>';
        if (!$rows) {
            $h .= '<p class="muted">No invoices yet. The first one is issued when an order is paid.</p></div>';
        } else {
            $h .= '<div class="table-wrap"><table class="t"><thead><tr><th>Number</th><th>Date</th><th>Order</th><th>Buyer</th><th class="r">Total</th><th class="r">Tax</th><th>Status</th>' . ($mi ? '<th>MyInvois</th>' : '') . '</tr></thead><tbody>';
            foreach ($rows as $r) {
                $d = json_col($r['data']);
                $ei = $mi ? '<td>' . $this->einvoiceBadge($r) . '</td>' : '';
                $h .= '<tr><td><a class="mono" href="' . e(site_path('_v/invoice/' . $r['token'])) . '" target="_blank" rel="noopener">' . e($r['number']) . '</a></td>'
                    . '<td>' . e((new \DateTimeImmutable($r['issued_at'], new \DateTimeZone('UTC')))->setTimezone($tz)->format('j M Y')) . '</td>'
                    . '<td><a href="' . e(studio_url('orders/' . (int) $r['order_id'])) . '">#' . (int) ($d['order'] ?? 0) . '</a></td><td>' . e((string) ($d['buyer']['name'] ?? '')) . '</td>'
                    . '<td class="r">' . e(money((int) $r['total_minor'], $r['currency'])) . '</td><td class="r">' . ((int) $r['tax_minor'] ? e(money((int) $r['tax_minor'], $r['currency'])) : '') . '</td>'
                    . '<td>' . match ($r['status']) { 'refunded' => '<span class="badge">Refunded</span>', 'cancelled' => '<span class="badge bad">Cancelled</span>',
                        default => (int) $r['refunded_minor'] ? '<span class="badge">Part refunded</span>' : '<span class="badge ok">Paid</span>' } . '</td>' . $ei . '</tr>';
            }
            $h .= '</tbody></table></div></div>';
        }
        if ($mi) {
            $h .= $this->einvoicePanel($store, $mi);
        }
        $log = $this->recent(12, $sid);
        if ($log) {
            $h .= '<div class="card card-body stack tight"><h3>Lately</h3>';
            foreach ($log as $l) {
                $h .= '<div class="row between small"><span>' . e($l['detail']) . '</span><span class="muted">' . e(ago($l['created_at'])) . '</span></div>';
            }
            $h .= '</div>';
        }
        return $h;
    }

    private function einvoiceBadge(array $r): string
    {
        return match ($r['einvoice']) {
            'valid' => '<span class="badge ok">Validated</span>',
            'submitted', 'queued' => '<span class="badge">Being checked</span>',
            'batch' => '<span class="badge info" title="In the month\'s consolidated e-invoice">Consolidated</span>',
            'invalid' => '<span class="badge bad" title="' . e((string) $r['einvoice_error']) . '">Not accepted</span>'
                . '<form method="post" action="' . e(studio_url('modules/invoices/' . (int) $r['id'] . '/send')) . '" class="inline">' . csrf_field() . '<button class="btn xs ghost" type="submit">Send again</button></form>',
            'cancelled' => '<span class="badge">Cancelled there</span>',
            'waiting' => '<span class="badge plain" title="Goes in the month\'s consolidated e-invoice, unless the buyer asks for their own">This month\'s</span>',
            default => '',
        };
    }

    private function einvoicePanel(array $store, MyInvois $mi): string
    {
        $sid = (int) $store['id'];
        $now = new \DateTimeImmutable('now', new \DateTimeZone((string) ($store['timezone'] ?: 'UTC')));
        $batches = Db::all('SELECT * FROM invoice_batches WHERE store_id = ? ORDER BY id DESC LIMIT 12', [$sid]);
        $h = '<div class="card card-body stack"><div class="row between wraps"><div><h3>MyInvois</h3><p class="muted small">'
            . ($this->einvoiceEnv($store) === 'production' ? 'Sending to <b>production</b>: these are real e-invoices.' : 'Sending to the <b>sandbox</b>: nothing here counts with the tax office.')
            . ' Buyers who give their tax number get their own e-invoice; the rest go in the month\'s consolidated one, sent from the 1st (the tax office wants it within 7 days).</p></div>'
            . '<form method="post" action="' . e(studio_url('modules/invoices/test')) . '">' . csrf_field() . '<button class="btn sm" type="submit">' . icon('check', 'sm') . 'Test the connection</button></form></div>';
        if ($p = $mi->problem()) {
            $h .= '<div class="notice warn">' . icon('alert', 'sm') . '<div>' . e($p) . '</div></div>';
        }
        $h .= '<form method="post" action="' . e(studio_url('modules/invoices/batch')) . '" class="row wraps">' . csrf_field()
            . '<label class="sr" for="inv-m">Month</label><input class="input" id="inv-m" type="month" name="month" value="' . e($now->modify('first day of last month')->format('Y-m')) . '" max="' . e($now->format('Y-m')) . '">'
            . '<button class="btn sm" type="submit">Send that month\'s consolidated e-invoice now</button></form>';
        if ($batches) {
            $h .= '<div class="table-wrap"><table class="t"><thead><tr><th>Month</th><th class="r">Invoices</th><th class="r">Total</th><th>Status</th></tr></thead><tbody>';
            foreach ($batches as $b) {
                $h .= '<tr><td>' . e($b['month']) . ($b['part'] > 1 ? ' · part ' . (int) $b['part'] : '') . '</td><td class="r">' . (int) $b['invoices'] . '</td><td class="r">' . e(money((int) $b['total_minor'], (string) $store['currency'])) . '</td><td>'
                    . match ($b['status']) { 'valid' => '<span class="badge ok">Validated</span>', 'submitted' => '<span class="badge">Being checked</span>',
                        'invalid' => '<span class="badge bad" title="' . e((string) $b['error']) . '">Not accepted</span> <span class="small muted">' . e(str_limit((string) $b['error'], 140)) . '</span>', default => e($b['status']) } . '</td></tr>';
            }
            $h .= '</tbody></table></div>';
        }
        return $h . '</div>';
    }

    /** This year's invoices (or ?year=) as a spreadsheet: for your accountant. */
    private function export(): never
    {
        $store = current_store();
        $year = preg_match('/^\d{4}$/', (string) input('year')) ? (string) input('year') : gmdate('Y');
        $tz = new \DateTimeZone((string) ($store['timezone'] ?: 'UTC'));
        $from = (new \DateTimeImmutable($year . '-01-01', $tz))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $to = (new \DateTimeImmutable(($year + 1) . '-01-01', $tz))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="invoices-' . $year . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Number', 'Date', 'Order', 'Buyer', 'Email', 'Buyer tax ID', 'Subtotal', 'Delivery', 'Discount', 'Tax', 'Tax included', 'Total', 'Refunded', 'Currency', 'Status', 'MyInvois', 'e-Invoice code'], ',', '"', '');
        $cell = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
        foreach (Db::all('SELECT * FROM invoices WHERE store_id = ? AND issued_at >= ? AND issued_at < ? ORDER BY id', [$store['id'], $from, $to]) as $r) {
            $d = json_col($r['data']);
            $m = $d['money'] ?? [];
            $mj = fn($v) => Money::major((int) $v, $r['currency']);
            fputcsv($out, array_map($cell, [$r['number'], (new \DateTimeImmutable($r['issued_at'], new \DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d'), $d['order'] ?? '',
                $d['buyer']['name'] ?? '', $d['buyer']['email'] ?? '', $d['buyer']['tin'] ?? '', $mj($m['subtotal'] ?? 0), $mj($m['shipping'] ?? 0), $mj($m['discount'] ?? 0),
                $mj($r['tax_minor']), (int) $r['tax_minor'] > 0 ? (!empty($d['tax']['included']) ? 'Yes' : 'No') : '', $mj($r['total_minor']), $mj($r['refunded_minor']), $r['currency'],
                $r['status'], $r['einvoice'], $r['einvoice_uuid'] ?? '']), ',', '"', '');
        }
        exit;
    }
}
