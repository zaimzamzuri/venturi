<?php
// Discount codes. Each store makes its own (SAVE20, FREESHIP...), and buyers type one in the "Have a
// discount code?" box of order forms that ask for it (a Checkout step's settings > Discount codes).
// The checkout already does the selling side: Checkout::quote() checks a code and works out the
// discount, and Orders::countSale() counts a use once the order counts. This module is the Studio
// side: make codes, change them, switch them off, and see what each one brought in.

declare(strict_types=1);

namespace Pkg\Coupons;

use Venturi\Core;
use Venturi\Db;
use Venturi\Money;

final class Module extends \Venturi\Module
{
    private const KINDS = ['percent' => 'Percent off', 'fixed' => 'Amount off', 'shipping' => 'Free delivery'];

    /** A code: letters, digits, - and _, up to 40 (the coupons.code column). */
    private const CODE_RULE = '/^[A-Z0-9][A-Z0-9_-]{0,39}$/';

    /** Words for made-up codes, and letters that can't be mistaken for each other (no 0/O, 1/I/L). */
    private const WORDS = ['SAVE', 'HELLO', 'THANKS', 'BONUS', 'TREAT', 'LUCKY', 'WELCOME', 'EXTRA', 'GIFT', 'VIP', 'HAPPY', 'SUNNY', 'JOY', 'FRIEND', 'SMILE', 'YAY'];
    private const CHARS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** "Make one up" (Studio pages only run scripts from this site, so it's served by a route). */
    private const SCRIPT = <<<'JS'
// Discount codes: "Make one up" fills the code box with a random code that's easy to read out.
(() => {
  'use strict';
  const words = %WORDS%, chars = %CHARS%;
  document.querySelectorAll('[data-make-code]').forEach(b => { b.hidden = false; });
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-make-code]');
    const box = b && document.getElementById(b.dataset.makeCode);
    if (!box) return;
    const form = box.form, r = new Uint32Array(5);
    crypto.getRandomValues(r);
    const kind = form && form.querySelector('[name=kind]:checked'), value = form && form.querySelector('[name=value]');
    const pct = parseInt(value ? value.value : '', 10);
    let word = words[r[0] % words.length];
    if (kind && kind.value === 'shipping') word = 'FREESHIP';
    else if (kind && kind.value === 'percent' && pct > 0 && pct <= 100) word = 'SAVE' + pct;
    let tail = '';
    for (let i = 1; i < 5; i++) tail += chars[r[i] % chars.length];
    box.value = word + '-' + tail;
    box.dispatchEvent(new Event('input', { bubbles: true }));
    box.focus();
  });
})();
JS;

    private const STYLE = '<style>'
        . '.cp-row{align-items:flex-start}.cp-row>form{margin-top:2px}'
        . '.cp-top{display:flex;align-items:center;flex-wrap:wrap;gap:6px 10px}'
        . '.cp-code{font:700 14px/1.5 var(--mono);letter-spacing:.04em;padding:2px 9px;border-radius:7px;border:1px dashed var(--line-2);background:var(--sunk);color:var(--ink);cursor:pointer}'
        . '.cp-code:hover{border-color:var(--faint)}.cp-code:focus-visible{outline:2px solid var(--blue);outline-offset:2px}'
        . '.cp-meta{margin-top:4px;overflow-wrap:anywhere}'
        . '.cp-row:has(.cp-on input:not(:checked)) .cp-main{opacity:.6}'
        . '.cp-kind:has([name=kind][value=percent]:checked) .cp-cur,.cp-kind:has([name=kind][value=fixed]:checked) .cp-pct{display:none}'
        . '.cp-kind:has([name=kind][value=shipping]:checked) .cp-value{display:none}'
        . '.cp-codebox{display:flex;gap:8px}.cp-codebox .input{text-transform:uppercase;flex:1;min-width:0}'
        . '</style>';

    public function boot(): void
    {
        $admin = ['auth', 'role:admin'];
        $this->post('/studio/modules/coupons/add', fn() => $this->add(), $admin);
        $this->post('/studio/modules/coupons/{id}', fn(string $id) => $this->change((int) $id), $admin);
        $this->post('/studio/modules/coupons/{id}/active', fn(string $id) => $this->switchOn((int) $id), $admin);
        $this->post('/studio/modules/coupons/{id}/delete', fn(string $id) => $this->delete((int) $id), $admin);
        $this->get('/studio/modules/coupons/script', fn() => $this->script(), ['auth']);
    }

    /** Codes only work on order forms that ask for one: say so while none of this store's does. */
    public function ready(): ?string
    {
        $store = PHP_SAPI === 'cli' ? null : current_store();
        if (!$store) {
            return null;
        }
        foreach (self::forms((int) $store['id']) as $f) {
            if ($f['asks']) {
                return null;
            }
        }
        return 'No order form asks for a code yet. In Flows, open your flow, press the settings button of its Checkout step and turn on "Discount codes".';
    }

    // ---- The panel in Studio ---------------------------------------------------------------------

    public function panel(): string
    {
        $store = current_store();
        $sid = (int) $store['id'];
        $cur = (string) $store['currency'];
        $sym = Money::symbol($cur);
        $tz = self::tz($store);
        $today = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
        $codes = Db::all('SELECT * FROM coupons WHERE store_id = ? ORDER BY id DESC', [$sid]);
        $sales = [];
        foreach (Db::all("SELECT coupon, COUNT(*) n, SUM(total_minor) total FROM orders WHERE store_id = ? AND coupon <> '' AND status IN ('paid', 'fulfilled') GROUP BY coupon", [$sid]) as $r) {
            $sales[strtoupper((string) $r['coupon'])] = $r;
        }
        $on = count(array_filter($codes, fn($c) => (int) $c['active'] === 1));

        $h = self::STYLE . '<script src="' . e(studio_url('modules/coupons/script') . '?v=' . substr(md5(self::scriptText()), 0, 8)) . '" defer></script>';

        // The codes.
        $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Discount codes for ' . e($store['name']) . '</h2><div class="sub">'
            . ($codes ? count($codes) . ' code' . (count($codes) === 1 ? '' : 's') . ', ' . $on . ' on. Click a code to change it.' : 'Each store has its own codes: switch stores at the top left for another.')
            . '</div></div></div>';
        $h .= '<div class="card-body">' . self::where($sid) . '</div>';
        if (!$codes) {
            $h .= '<div class="card-body" style="padding-top:0"><p class="small muted">No codes yet. Make one below, then share it in an ad, an email or a WhatsApp message.</p></div>';
        } else {
            $h .= '<div class="rows">';
            foreach ($codes as $c) {
                $h .= self::row($c, $sales[$c['code']] ?? null, $cur, $tz);
            }
            $h .= '</div>';
        }
        $h .= '</section>';
        foreach ($codes as $c) {
            $h .= self::editDialog($c, $cur, $sym, $tz);
        }

        // Make a code.
        $kind = (string) old('kind', 'percent');
        $kind = isset(self::KINDS[$kind]) ? $kind : 'percent';
        $h .= '<form class="card cp-kind" method="post" action="' . e(studio_url('modules/coupons/add')) . '" autocomplete="off">' . csrf_field()
            . '<div class="card-head"><div><h2 class="h3">Make a code</h2><div class="sub">Only the code and what it gives are needed. It works as soon as it\'s made.</div></div></div>'
            . '<div class="card-body form-grid">'
            . '<div class="field full"><label for="cp-code">Code</label><div class="cp-codebox">'
            . '<input class="input mono" id="cp-code" name="code" value="' . e((string) old('code')) . '" maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9_\-]*" title="Letters, digits, - and _ (no spaces)" placeholder="SAVE20" spellcheck="false" autocapitalize="characters">'
            . '<button type="button" class="btn" data-make-code="cp-code" hidden>' . icon('sparkle') . 'Make one up</button></div>'
            . '<span class="help">Letters, digits, - and _ (no spaces), up to 40. Buyers can type it in small or capital letters. Leave it empty and one is made up for you.</span></div>'
            . '<div class="field full"><span class="flabel">What it gives</span><div class="seg">';
        foreach (self::KINDS as $k => $label) {
            $h .= '<label class="segopt"><input type="radio" name="kind" value="' . $k . '"' . ($k === $kind ? ' checked' : '') . '><span>' . e($label) . '</span></label>';
        }
        $h .= '</div><span class="help">Free delivery takes off the delivery fee (Settings › Store) on orders with something to ship.</span></div>'
            . self::valueField('cp-value', (string) old('value'), $sym, null)
            . self::limitFields('cp', (string) old('min'), (string) old('max_uses'), (string) old('ends'), $sym, $cur, $tz->getName(), $today)
            . '</div><div class="card-foot"><button class="btn primary" type="submit">' . icon('plus') . 'Make the code</button></div></form>';
        return $h;
    }

    /** Which order forms of the store ask for a code (the tip at the top of the list). */
    private static function where(int $storeId): string
    {
        $forms = self::forms($storeId);
        $how = 'In Flows, open the flow, press the settings button of its Checkout step and turn on <b>Discount codes</b>.';
        if (!$forms) {
            return '<div class="notice warn">' . icon('alert') . '<div>Buyers type codes on the order form, and this store has none yet. Add a Checkout step to a flow, then turn on <b>Discount codes</b> in its settings.</div></div>';
        }
        $link = fn(array $f) => '<a class="linkish" href="' . e(studio_url('flows/' . $f['flow_id'])) . '">' . e($f['flow'] . ' › ' . $f['name']) . '</a>';
        $asks = array_filter($forms, fn($f) => $f['asks']);
        $not = array_filter($forms, fn($f) => !$f['asks']);
        if (!$asks) {
            return '<div class="notice warn">' . icon('alert') . '<div><b>No order form asks for a code yet,</b> so buyers can\'t use these. ' . $how
                . '<ul>' . implode('', array_map(fn($f) => '<li>' . $link($f) . '</li>', $not)) . '</ul></div></div>';
        }
        return '<div class="notice">' . icon('info') . '<div>Buyers see a <b>Have a discount code?</b> box on these order forms: '
            . implode(', ', array_map($link, $asks)) . '.'
            . ($not ? ' Not on ' . implode(', ', array_map($link, $not)) . ': ' . $how : '') . '</div></div>';
    }

    /** The store's order forms (Checkout steps): [flow_id, flow, name, asks]. */
    private static function forms(int $storeId): array
    {
        $out = [];
        foreach (Db::all("SELECT s.name, s.settings, s.flow_id, f.name flow FROM steps s JOIN flows f ON f.id = s.flow_id
                          WHERE s.store_id = ? AND s.kind = 'checkout' AND s.deleted_at IS NULL AND f.deleted_at IS NULL ORDER BY f.id, s.position", [$storeId]) as $s) {
            $out[] = ['flow_id' => (int) $s['flow_id'], 'flow' => (string) $s['flow'], 'name' => (string) $s['name'], 'asks' => !empty(json_col($s['settings'])['coupons'])];
        }
        return $out;
    }

    private static function row(array $c, ?array $sale, string $cur, \DateTimeZone $tz): string
    {
        $id = (int) $c['id'];
        $code = (string) $c['code'];
        $ended = $c['ends_at'] !== null && $c['ends_at'] < now();
        $usedUp = $c['max_uses'] !== null && (int) $c['used'] >= (int) $c['max_uses'];
        $meta = [
            (int) $c['min_minor'] > 0 ? 'Orders from ' . money((int) $c['min_minor'], $cur) : 'Any order',
            $c['max_uses'] !== null ? (int) $c['used'] . ' of ' . (int) $c['max_uses'] . ' used' : (int) $c['used'] . ' used',
            $c['ends_at'] !== null ? ($ended ? 'Ended ' : 'Ends ') . self::localDay((string) $c['ends_at'], $tz)->format('j M Y') : 'No end date',
        ];
        $brought = $sale ? 'Brought in <b>' . e(money((int) $sale['total'], $cur)) . '</b> from ' . (int) $sale['n'] . ' paid order' . ((int) $sale['n'] === 1 ? '' : 's') : 'No paid orders yet';
        return '<div class="r cp-row"><div class="grow cp-main">'
            . '<div class="cp-top"><button type="button" class="cp-code" data-open="cp-e-' . $id . '" aria-label="Change ' . e($code) . '" title="Change it">' . e($code) . '</button>'
            . '<b>' . e(self::what($c, $cur)) . '</b>'
            . ($ended ? '<span class="pill bad">Ended</span>' : '') . ($usedUp ? '<span class="pill warn">Used up</span>' : '') . '</div>'
            . '<div class="cp-meta small muted">' . e(implode(' · ', $meta)) . '</div>'
            . '<div class="cp-meta small' . ($sale ? '' : ' muted') . '">' . $brought . '</div></div>'
            . '<form method="post" action="' . e(studio_url('modules/coupons/' . $id . '/active')) . '" data-fetch>' . csrf_field()
            . '<input type="hidden" name="active" value="0"><label class="switch cp-on" title="On or off"><input type="checkbox" name="active" value="1"' . ((int) $c['active'] === 1 ? ' checked' : '')
            . ' data-autosubmit aria-label="' . e($code) . ' works"><span class="track"></span></label></form>'
            . '<form method="post" action="' . e(studio_url('modules/coupons/' . $id . '/delete')) . '" data-confirm="Delete the code ' . e($code) . '? Orders that used it keep their discount." data-confirm-ok="Delete">' . csrf_field()
            . '<button class="btn icon sm danger" type="submit" aria-label="Delete ' . e($code) . '" title="Delete">' . icon('trash', 'sm') . '</button></form>'
            . '</div>';
    }

    private static function editDialog(array $c, string $cur, string $sym, \DateTimeZone $tz): string
    {
        $id = (int) $c['id'];
        $p = 'cp' . $id;
        $value = match ($c['kind']) {
            'percent' => (string) (int) $c['value'],
            'fixed' => Money::major((int) $c['value'], $cur),
            default => '',
        };
        $h = '<dialog id="cp-e-' . $id . '" aria-labelledby="' . $p . '-h"><form method="post" action="' . e(studio_url('modules/coupons/' . $id)) . '" class="dlg" autocomplete="off">' . csrf_field()
            . '<div class="dlg-head"><div><h2 id="' . $p . '-h">Change <span class="mono">' . e($c['code']) . '</span></h2><p>' . e(self::what($c, $cur))
            . '. Orders that already used it keep their discount. To change the code or what it gives, make a new one.</p></div>'
            . '<button type="button" class="btn ghost icon sm" data-close aria-label="Close">' . icon('x') . '</button></div>'
            . '<div class="dlg-body form-grid">';
        if ($c['kind'] !== 'shipping') {
            $h .= self::valueField($p . '-value', $value, $sym, $c['kind'] === 'percent' ? 'percent' : 'fixed');
        }
        $h .= self::limitFields($p, (int) $c['min_minor'] > 0 ? Money::major((int) $c['min_minor'], $cur) : '', $c['max_uses'] !== null ? (string) (int) $c['max_uses'] : '',
            $c['ends_at'] !== null ? self::localDay((string) $c['ends_at'], $tz)->format('Y-m-d') : '', $sym, $cur, $tz->getName(), null)
            . '</div><div class="dlg-foot"><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn primary" type="submit">' . icon('check') . 'Save</button></div></form></dialog>';
        return $h;
    }

    /**
     * The value box for a percent or a fixed code. With $kind null (the "Make a code" form) it carries
     * both the % and the currency, and the panel's CSS shows the one that fits the kind picked (and
     * hides the box for free delivery).
     */
    private static function valueField(string $id, string $value, string $sym, ?string $kind): string
    {
        $parts = [
            'percent' => ['Percent off', '', '%', 'A whole number, 1 to 100. Taken off the items, not the delivery.'],
            'fixed' => ['Amount off', e($sym), '', 'Taken off the items, never more than they cost.'],
        ];
        $pick = fn(int $i) => $kind !== null ? $parts[$kind][$i]
            : '<span class="cp-pct">' . $parts['percent'][$i] . '</span><span class="cp-cur">' . $parts['fixed'][$i] . '</span>';
        $before = $kind === null ? '<span class="cp-cur">' . e($sym) . '</span>' : ($parts[$kind][1] !== '' ? '<span>' . $parts[$kind][1] . '</span>' : '');
        $after = $kind === null ? '<span class="cp-pct">%</span>' : ($parts[$kind][2] !== '' ? '<span>%</span>' : '');
        return '<div class="field cp-value"><label for="' . e($id) . '">' . $pick(0) . '</label>'
            . '<div class="affix">' . $before . '<input class="input num" id="' . e($id) . '" name="value" value="' . e($value) . '" inputmode="decimal" maxlength="20" placeholder="20"'
            . ($kind !== null ? ' required' : '') . '>' . $after . '</div>'
            . '<span class="help">' . $pick(3) . '</span></div>';
    }

    /** Minimum order, number of uses and end day (in both forms). $minDay: the earliest day to pick, or null. */
    private static function limitFields(string $p, string $min, string $max, string $ends, string $sym, string $cur, string $tzName, ?string $minDay): string
    {
        return '<div class="field"><label for="' . $p . '-min">Minimum order <span class="muted">(optional)</span></label>'
            . '<div class="affix"><span>' . e($sym) . '</span><input class="input num" id="' . $p . '-min" name="min" value="' . e($min) . '" inputmode="decimal" maxlength="20" placeholder="' . e(Money::major(5000, $cur)) . '"></div>'
            . '<span class="help">What the items come to, before delivery. Empty: any order.</span></div>'
            . '<div class="field"><label for="' . $p . '-max">How many times it works <span class="muted">(optional)</span></label>'
            . '<input class="input num" id="' . $p . '-max" name="max_uses" type="number" min="1" step="1" value="' . e($max) . '" placeholder="No limit">'
            . '<span class="help">Each order that counts uses it once: paid, or placed for cash on delivery or bank transfer.</span></div>'
            . '<div class="field"><label for="' . $p . '-ends">Ends on <span class="muted">(optional)</span></label>'
            . '<input class="input" id="' . $p . '-ends" name="ends" type="date" value="' . e($ends) . '"' . ($minDay !== null ? ' min="' . e($minDay) . '"' : '') . '>'
            . '<span class="help">It works until the end of that day, ' . e(str_replace('_', ' ', $tzName)) . ' time. Empty: no end.</span></div>';
    }

    // ---- What the forms send ----------------------------------------------------------------------

    private function add(): never
    {
        $store = current_store();
        $row = self::read($store, null);
        if (is_string($row)) {
            keep_old();
            self::back('error', $row);
        }
        try {
            Db::insert('coupons', $row + ['store_id' => (int) $store['id'], 'used' => 0, 'active' => 1, 'created_at' => now()]);
        } catch (\PDOException $e) {
            keep_old();
            self::back('error', str_contains($e->getMessage(), 'Duplicate') ? 'This store already has the code ' . $row['code'] . '.' : 'The code could not be saved: ' . $e->getMessage());
        }
        Core::activity('coupon.created', $row['code']);
        $asks = array_filter(self::forms((int) $store['id']), fn($f) => $f['asks']);
        self::back('ok', $row['code'] . ' is ready.' . ($asks ? '' : ' Turn on "Discount codes" on an order form so buyers can use it.'));
    }

    private function change(int $id): never
    {
        $store = current_store();
        $c = self::find($id, $store);
        $row = self::read($store, $c);
        if (is_string($row)) {
            self::back('error', $c['code'] . ' wasn\'t changed: ' . lcfirst($row));
        }
        Db::update('coupons', $row, 'id = ? AND store_id = ?', [$id, (int) $store['id']]);
        Core::activity('coupon.updated', $c['code']);
        self::back('ok', 'Saved ' . $c['code'] . '.');
    }

    private function switchOn(int $id): never
    {
        $store = current_store();
        $c = self::find($id, $store);
        $on = input_bool('active');
        Db::update('coupons', ['active' => $on ? 1 : 0], 'id = ? AND store_id = ?', [$id, (int) $store['id']]);
        Core::activity('coupon.updated', $c['code'], ['active' => $on]);
        $msg = $c['code'] . ($on ? ' works again.' : ' is off: buyers who type it are told it isn\'t valid.');
        if (wants_json()) {
            json_out(['message' => $msg]);
        }
        self::back('ok', $msg);
    }

    private function delete(int $id): never
    {
        $store = current_store();
        $c = self::find($id, $store);
        Db::run('DELETE FROM coupons WHERE id = ? AND store_id = ?', [$id, (int) $store['id']]);
        Core::activity('coupon.deleted', $c['code']);
        self::back('ok', 'Deleted ' . $c['code'] . '.');
    }

    private function script(): never
    {
        header('Content-Type: text/javascript; charset=utf-8');
        header('Cache-Control: private, max-age=604800');
        header('X-Content-Type-Options: nosniff');
        echo self::scriptText();
        exit;
    }

    private static function scriptText(): string
    {
        return strtr(self::SCRIPT, ['%WORDS%' => json_encode(self::WORDS), '%CHARS%' => json_encode(self::CHARS)]);
    }

    /**
     * The posted fields as a coupons row, or what's wrong (one sentence). $old is the code being
     * changed: its code and kind stay; a new one also takes both from the form.
     */
    private static function read(array $store, ?array $old): array|string
    {
        $cur = (string) $store['currency'];
        $row = [];
        if ($old === null) {
            $code = strtoupper(trim((string) input('code')));
            if ($code === '') {
                $code = self::makeUp((int) $store['id'], (string) input('kind'), (string) input('value'));
            }
            if (!preg_match(self::CODE_RULE, $code)) {
                return 'A code can only have letters, digits, - and _ (no spaces), up to 40, starting with a letter or digit.';
            }
            if (Db::value('SELECT id FROM coupons WHERE store_id = ? AND code = ?', [(int) $store['id'], $code])) {
                return 'This store already has the code ' . $code . '.';
            }
            $kind = (string) input('kind');
            $kind = isset(self::KINDS[$kind]) ? $kind : 'percent';
            $row = ['code' => $code, 'kind' => $kind];
        } else {
            $kind = (string) $old['kind'];
        }

        $raw = trim((string) input('value'));
        if ($kind === 'percent') {
            $n = str_replace(['%', ' '], '', $raw);
            if (!preg_match('/^\d{1,3}$/', $n) || (int) $n < 1 || (int) $n > 100) {
                return 'Type the percent off as a whole number from 1 to 100, like 20.';
            }
            $row['value'] = (int) $n;
        } elseif ($kind === 'fixed') {
            $minor = $raw === '' ? null : Money::parse($raw, $cur);
            if ($minor === null || $minor <= 0) {
                return 'Type the amount off, like ' . Money::major(1000, $cur) . '.';
            }
            $row['value'] = $minor;
        } else {
            $row['value'] = 0;
        }

        $min = trim((string) input('min'));
        $minor = $min === '' ? 0 : Money::parse($min, $cur);
        if ($minor === null || $minor < 0) {
            return 'Type the minimum order as an amount, like ' . Money::major(5000, $cur) . ', or leave it empty.';
        }
        $row['min_minor'] = $minor;

        $max = trim((string) input('max_uses'));
        if ($max !== '' && (!ctype_digit($max) || (int) $max < 1 || (int) $max > 4000000000)) {
            return 'How many times it works should be a whole number, 1 or more, or empty for no limit.';
        }
        $row['max_uses'] = $max === '' ? null : (int) $max;

        $ends = trim((string) input('ends'));
        $row['ends_at'] = null;
        if ($ends !== '') {
            $tz = self::tz($store);
            $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $ends, $tz);
            if (!$day || $day->format('Y-m-d') !== $ends) {
                return 'Pick the day it ends, or leave it empty.';
            }
            $row['ends_at'] = $day->setTime(23, 59, 59)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            if ($old === null && $row['ends_at'] < now()) {
                return 'That day has already ended. Pick today or a later day.';
            }
        }
        return $row;
    }

    /** A random code nobody in the store has yet: SAVE20-K7QX, FREESHIP-M4TB, HELLO-9PZC. */
    private static function makeUp(int $storeId, string $kind, string $value): string
    {
        $pct = (int) $value;
        $word = match (true) {
            $kind === 'shipping' => 'FREESHIP',
            $kind === 'percent' && $pct >= 1 && $pct <= 100 => 'SAVE' . $pct,
            default => self::WORDS[random_int(0, count(self::WORDS) - 1)],
        };
        do {
            $code = $word . '-';
            for ($i = 0; $i < 4; $i++) {
                $code .= self::CHARS[random_int(0, strlen(self::CHARS) - 1)];
            }
        } while (Db::value('SELECT id FROM coupons WHERE store_id = ? AND code = ?', [$storeId, $code]));
        return $code;
    }

    // ---- Small helpers -------------------------------------------------------------------------

    /** A code of this store, or a 404 (another store's code can't be touched from here). */
    private static function find(int $id, array $store): array
    {
        $c = Db::one('SELECT * FROM coupons WHERE id = ? AND store_id = ?', [$id, (int) $store['id']]);
        if (!$c) {
            abort(404, 'No such code', 'It was deleted, or it belongs to another store: switch stores at the top left.');
        }
        return $c;
    }

    /** "20% off", "RM 10.00 off", "Free delivery". */
    private static function what(array $c, string $cur): string
    {
        return match ((string) $c['kind']) {
            'percent' => (int) $c['value'] . '% off',
            'shipping' => 'Free delivery',
            default => money((int) $c['value'], $cur) . ' off',
        };
    }

    private static function tz(array $store): \DateTimeZone
    {
        try {
            return new \DateTimeZone((string) ($store['timezone'] ?: 'UTC'));
        } catch (\Throwable) {
            return new \DateTimeZone('UTC');
        }
    }

    /** A UTC time from the database in the store's timezone. */
    private static function localDay(string $utc, \DateTimeZone $tz): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone($tz);
    }

    private static function back(string $type, string $message): never
    {
        flash($type, $message);
        redirect(studio_url('modules/coupons'));
    }
}
