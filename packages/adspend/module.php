<?php
// Ad spend and ROAS: what each campaign spent, next to the sales it brought. Spend comes from a CSV
// or Excel export of Meta Ads Manager, TikTok Ads Manager or Google Ads (any of them, any time:
// importing the same days again replaces them), or every day straight from Meta's and TikTok's APIs.
// Sales go to the campaign of the last ad link the buyer clicked (see Report). The report lives at
// Studio › /studio/ads, with a card on the Today page.

declare(strict_types=1);

namespace Pkg\Adspend;

use Venturi\Db;
use Venturi\Money;
use Venturi\Publisher;
use Venturi\Settings;

require_once __DIR__ . '/Sheet.php';
require_once __DIR__ . '/Report.php';
require_once __DIR__ . '/Sources.php';

final class Module extends \Venturi\Module
{
    /** Roles a file's columns can have, as the column form names them. */
    private const COLUMNS = ['day' => 'Day', 'campaign' => 'Campaign name', 'spend' => 'Amount spent', 'campaign_id' => 'Campaign ID', 'currency' => 'Currency',
        'impressions' => 'Impressions', 'clicks' => 'Clicks', 'account' => 'Ad account ID'];

    public function fields(): array
    {
        return [
            ['key' => 'target', 'label' => 'Break-even ROAS', 'type' => 'text', 'placeholder' => '2.5',
                'help' => 'Optional. Campaigns at or above it show Paying, below it Losing. For example 2.5 when every RM 1 of ads must bring RM 2.50 of sales to pay for the product, delivery and the ad.'],
            ['key' => 'meta_account', 'label' => 'Meta ad account ID', 'type' => 'text', 'placeholder' => '1234567890',
                'help' => 'To bring in Facebook and Instagram spend every day by itself. Business settings › Accounts › Ad accounts: the number, without "act_". Leave it empty to import exports only.'],
            ['key' => 'meta_token', 'label' => 'Meta access token', 'type' => 'secret', 'when' => 'meta_account',
                'help' => 'A system user\'s token with the ads_read permission and this ad account (Business settings › Users › System users › Generate new token). A token that expires after 60 days has to be replaced then.'],
            ['key' => 'tt_app_id', 'label' => 'TikTok app ID', 'type' => 'text',
                'help' => 'To bring in TikTok spend every day by itself: your app in TikTok API for Business (business-api.tiktok.com › My Apps), with the Reporting permission. Its advertiser redirect URL must be the one shown under this form.'],
            ['key' => 'tt_secret', 'label' => 'TikTok app secret', 'type' => 'secret', 'when' => 'tt_app_id'],
            ['key' => 'tt_auth_url', 'label' => 'TikTok advertiser authorization URL', 'type' => 'text', 'when' => 'tt_app_id',
                'help' => 'On your app\'s page (Basic Information). Save, then press Connect TikTok under this form.'],
            ['key' => 'tt_advertiser', 'label' => 'TikTok advertiser ID', 'type' => 'text', 'when' => 'tt_app_id',
                'help' => 'Optional: which ad account, when the connection has several. Else the first.'],
        ];
    }

    public function boot(): void
    {
        $admin = ['auth', 'role:admin'];
        $this->get('/studio/ads', fn() => $this->page(), $admin);
        $this->get('/studio/ads/export', fn() => $this->export(), $admin);
        $this->post('/studio/ads/import', fn() => $this->upload(), $admin);
        $this->get('/studio/ads/map/{token}', fn(string $t) => $this->mapPage($t), $admin);
        $this->post('/studio/ads/map/{token}', fn(string $t) => $this->mapImport($t), $admin);
        $this->post('/studio/ads/match', fn() => $this->match(), $admin);
        $this->post('/studio/ads/remove', fn() => $this->remove(), $admin);
        $this->post('/studio/ads/pull', fn() => $this->pullNow(), $admin);
        $this->post('/studio/modules/adspend/test', fn() => $this->testNow(), $admin);
        $this->get('/studio/modules/adspend/tiktok/connect', fn() => $this->connect(), $admin);
        $this->get('/studio/modules/adspend/tiktok/callback', fn() => $this->callback(), $admin);
        $this->post('/studio/modules/adspend/tiktok/disconnect', fn() => $this->disconnect(), $admin);
        $this->on('studio.menu', fn(array $items) => [...$items, ['ads', 'Ads', 'studio/ads', 'chart']]);
        $this->on('studio.today', fn(string $html, array $store = [], int $range = 7) => $html . $this->todayCard($store, $range));
        $this->handle('pull', fn(array $p) => $this->pullJob($p));
        $this->on('daily', fn() => $this->daily());
    }

    // ---- Bringing spend in ----------------------------------------------------------------------------

    /**
     * Save spend rows (Sheet::rows' or a Source's) for a platform: each day of each campaign replaces
     * what was there, whichever ad account or import it came from. A campaign is known by its ID when
     * the rows have one, else by its name. When an ID arrives for a name that earlier imports knew
     * without one, those days move to the ID (where the ID has no figures for the day already), and
     * later imports without IDs find it by its name: a CSV and the API meet on one campaign.
     * Returns ['campaigns', 'days', 'from', 'to', 'spend' => [currency => minor]].
     */
    public function save(array $store, string $platform, array $rows, string $source = 'csv'): array
    {
        $sid = (int) $store['id'];
        $known = [];
        foreach (Db::all("SELECT DISTINCT campaign_key, campaign_name FROM ad_spend WHERE store_id = ? AND platform = ? AND campaign_id <> ''", [$sid, $platform]) as $r) {
            $known[Report::norm($r['campaign_name'])] ??= $r['campaign_key'];
        }
        // each campaign's day once: rows of one campaign on one day (from two ad accounts, say) add up
        $one = $ids = [];
        foreach ($rows as $r) {
            $name = mb_substr(trim((string) $r['campaign']), 0, 255);
            $cid = mb_substr(trim((string) $r['campaign_id']), 0, 64);
            $norm = mb_substr(Report::norm($name), 0, 191);
            if (($cid === '' && $norm === '') || Sheet::day((string) $r['day']) === null) {
                continue;
            }
            if ($cid !== '' && $norm !== '') {
                $ids[$norm] ??= $cid;
            }
            $key = $cid !== '' ? $cid : ($ids[$norm] ?? $known[$norm] ?? $norm);
            $cur = strtoupper((string) $r['currency']);
            $k = $key . '|' . $r['day'];
            $o = $one[$k] ?? ['key' => $key, 'cid' => $cid !== '' ? $cid : ($key !== $norm ? $key : ''), 'name' => $name, 'day' => (string) $r['day'], 'account' => '',
                'minor' => 0, 'currency' => $cur, 'impressions' => 0, 'clicks' => 0];
            $o['minor'] += (int) round((float) $r['spend'] * 10 ** Money::decimals($cur));
            $o['impressions'] += (int) $r['impressions'];
            $o['clicks'] += (int) $r['clicks'];
            $o['account'] = $o['account'] !== '' ? $o['account'] : mb_substr((string) ($r['account'] ?? ''), 0, 64);
            $o['name'] = $o['name'] !== '' ? $o['name'] : $name;
            $one[$k] = $o;
        }
        $now = now();
        $camps = $days = $spend = [];
        $from = $to = '';
        Db::tx(function () use ($one, $ids, $sid, $platform, $source, $now, &$camps, &$days, &$spend, &$from, &$to) {
            foreach ($ids as $norm => $cid) {
                // days an earlier import knew by the name only: the ID's own figures win, the rest move to the ID
                Db::run("DELETE n FROM ad_spend n JOIN ad_spend i ON i.store_id = n.store_id AND i.platform = n.platform AND i.day = n.day AND i.campaign_key = ?
                    WHERE n.store_id = ? AND n.platform = ? AND n.campaign_id = '' AND n.campaign_key = ?", [$cid, $sid, $platform, $norm]);
                Db::run("UPDATE ad_spend SET campaign_key = ?, campaign_id = ? WHERE store_id = ? AND platform = ? AND campaign_id = '' AND campaign_key = ?", [$cid, $cid, $sid, $platform, $norm]);
            }
            foreach ($one as $o) {
                Db::run('INSERT INTO ad_spend (store_id, platform, account, campaign_key, campaign_id, campaign_name, day, spend_minor, currency, impressions, clicks, source, imported_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE account = IF(VALUES(account) <> \'\', VALUES(account), account), campaign_id = IF(VALUES(campaign_id) <> \'\', VALUES(campaign_id), campaign_id),
                      campaign_name = IF(VALUES(campaign_name) <> \'\', VALUES(campaign_name), campaign_name),
                      spend_minor = VALUES(spend_minor), currency = VALUES(currency), impressions = VALUES(impressions), clicks = VALUES(clicks), source = VALUES(source), imported_at = VALUES(imported_at)',
                    [$sid, $platform, $o['account'], $o['key'], $o['cid'], $o['name'], $o['day'], $o['minor'], $o['currency'], $o['impressions'], $o['clicks'], $source, $now]);
                $camps[$o['key']] = true;
                $days[$o['day']] = true;
                $spend[$o['currency']] = ($spend[$o['currency']] ?? 0) + $o['minor'];
                $from = $from === '' || $o['day'] < $from ? $o['day'] : $from;
                $to = $o['day'] > $to ? $o['day'] : $to;
            }
        });
        return ['campaigns' => count($camps), 'days' => count($days), 'from' => $from, 'to' => $to, 'spend' => $spend];
    }

    /** "12 campaigns, 1 Nov to 30 Nov, RM 4,321.00 spent" */
    private function summary(array $s): string
    {
        $money = implode(' + ', array_map(fn($c, $v) => money((int) $v, (string) $c), array_keys($s['spend']), $s['spend']));
        return $s['campaigns'] . ' campaign' . ($s['campaigns'] === 1 ? '' : 's') . ', ' . self::span($s['from'], $s['to']) . ', ' . ($money ?: 'nothing') . ' spent';
    }

    /** Two days as people write them: "3 Nov 2026", "1 to 30 Nov 2026", "28 Oct to 3 Nov 2026". */
    public static function span(string $from, string $to): string
    {
        if ($from === '' || $to === '') {
            return 'no days';
        }
        $a = new \DateTimeImmutable($from);
        $b = new \DateTimeImmutable($to);
        if ($from === $to) {
            return $a->format('j M Y');
        }
        if ($a->format('Y-m') === $b->format('Y-m')) {
            return $a->format('j') . ' to ' . $b->format('j M Y');
        }
        return $a->format($a->format('Y') === $b->format('Y') ? 'j M' : 'j M Y') . ' to ' . $b->format('j M Y');
    }

    private function upload(): never
    {
        $store = $this->store();
        $back = studio_url('ads');
        $f = $_FILES['file'] ?? null;
        $err = is_array($f) ? (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            flash('error', 'The file is bigger than this server accepts. Export a shorter date range.');
            redirect($back);
        }
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            flash('error', 'Choose an export to import first: a CSV or Excel file.');
            redirect($back);
        }
        try {
            $rows = Sheet::read((string) $f['tmp_name']);
        } catch (\RuntimeException $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }
        $det = Sheet::detect($rows);
        $platform = (string) input('platform');
        $platform = isset(Report::PLATFORMS[$platform]) ? $platform : $det['platform'];
        $currency = strtoupper((string) input('currency'));
        $file = ['store' => (int) $store['id'], 'name' => mb_substr(basename((string) $f['name']), 0, 120), 'rows' => $rows, 'header' => $det['header'], 'cols' => $det['cols'],
            'platform' => $platform, 'currency' => $det['currency'] ?: (preg_match('/^[A-Z]{3}$/', $currency) ? $currency : (string) $store['currency']), 'at' => time()];
        $complete = $platform !== '' && !array_diff(Sheet::NEEDED, array_keys($det['cols']));
        if ($complete) {
            try {
                $this->importFile($store, $file);
            } catch (\RuntimeException $e) {
                // the columns looked right but the rows didn't read: let the owner look
                $file['problem'] = $e->getMessage();
            }
        }
        $token = $this->keep($file);
        flash('ok', $complete ? 'Venturi couldn\'t read every column by itself. Check them, then import.' : 'Tell Venturi which column holds what, then import.');
        redirect(studio_url('ads/map/' . $token));
    }

    /** Import a kept file with its columns; on success, back to the report showing its days. */
    private function importFile(array $store, array $file, string $order = ''): never
    {
        $p = Sheet::rows($file['rows'], (int) $file['header'], $file['cols'], (string) $file['currency'], $order);
        $s = $this->save($store, $file['platform'], $p['rows']);
        $who = user()['name'] ?? 'Studio';
        $this->remember('import', 'ok', (Report::PLATFORMS[$file['platform']] ?? 'Ads') . ' export ' . ($file['name'] !== '' ? '"' . $file['name'] . '" ' : '') . 'imported by ' . $who . ': ' . $this->summary($s) . '.', 'import', (int) $store['id']);
        flash('ok', 'Imported ' . (Report::PLATFORMS[$file['platform']] ?? 'ad') . ' spend: ' . $this->summary($s) . '.' . ($p['skipped'] ? ' ' . $p['skipped'] . ' row' . ($p['skipped'] === 1 ? '' : 's') . ' that weren\'t a day of a campaign (totals, blank lines) were left out.' : ''));
        redirect(studio_url('ads?from=' . $s['from'] . '&to=' . $s['to']));
    }

    /** Keep an uploaded file's rows for the column form (an hour at most); returns its token. */
    private function keep(array $file): string
    {
        $dir = ROOT . '/storage/tmp';
        @mkdir($dir, 0775, true);
        foreach (glob($dir . '/adspend-*.json') ?: [] as $old) {
            if (filemtime($old) < time() - 3600) {
                @unlink($old);
            }
        }
        $token = token(16);
        file_put_contents($dir . '/adspend-' . $token . '.json', json_encode($file, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX);
        return $token;
    }

    private function kept(string $token): array
    {
        $path = ROOT . '/storage/tmp/adspend-' . $token . '.json';
        $file = preg_match('/^[A-Za-z0-9_-]{10,40}$/', $token) && is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (!is_array($file) || (int) $file['store'] !== store_id() || (int) $file['at'] < time() - 3600) {
            flash('error', 'That import is gone (an hour has passed, or it was for another store). Choose the file again.');
            redirect(studio_url('ads'));
        }
        return $file + ['token' => $token];
    }

    private function mapPage(string $token): never
    {
        $file = $this->kept($token);
        $store = $this->store();
        $header = max(0, min(14, input_int('header', (int) $file['header'])));
        $cols = $header === (int) $file['header'] ? $file['cols'] : Sheet::detect([$file['rows'][$header] ?? []])['cols'];
        $names = array_map(fn($c) => (string) $c, $file['rows'][$header] ?? []);
        $opt = function (string $role) use ($names, $cols) {
            $h = '<option value="">' . (in_array($role, Sheet::NEEDED, true) ? 'Choose' : 'None') . '</option>';
            foreach ($names as $i => $n) {
                $h .= '<option value="' . $i . '"' . (isset($cols[$role]) && (int) $cols[$role] === $i ? ' selected' : '') . '>' . e(($n !== '' ? $n : 'Column ' . ($i + 1))) . '</option>';
            }
            return $h;
        };
        $base = studio_url('ads/map/' . $file['token']);
        $h = '<div class="page-head"><div class="t"><a class="crumb" href="' . e(studio_url('ads')) . '">' . icon('arrow-left', 'sm') . 'Ad spend and ROAS</a><h1>Import ' . e($file['name'] ?: 'an export') . '</h1>'
            . '<span class="muted small">' . count($file['rows']) . ' rows read. Tell Venturi which column holds what.</span></div></div>';
        if (!empty($file['problem'])) {
            $h .= '<div class="notice warn">' . icon('alert') . '<div><b>Not imported yet.</b> ' . e($file['problem']) . '</div></div>';
        }
        $h .= '<form class="card" method="post" action="' . e($base) . '">' . csrf_field() . '<input type="hidden" name="header" value="' . $header . '">'
            . '<div class="card-head"><div><h2 class="h3">Columns</h2><p class="sub">Day, campaign name and amount spent are needed; the rest make the report fuller.</p></div></div><div class="card-body stack">'
            . '<div class="grid two">'
            . '<div class="field"><label for="m-platform">Ads from</label><select class="select" id="m-platform" name="platform">';
        foreach (Report::PLATFORMS as $k => $label) {
            $h .= '<option value="' . $k . '"' . ($file['platform'] === $k ? ' selected' : '') . '>' . e($label) . '</option>';
        }
        $h .= '</select></div>';
        foreach (self::COLUMNS as $role => $label) {
            $h .= '<div class="field"><label for="m-' . $role . '">' . e($label) . '</label><select class="select" id="m-' . $role . '" name="col[' . $role . ']">' . $opt($role) . '</select></div>';
        }
        $h .= '<div class="field"><label for="m-currency">Currency, when the file doesn\'t say</label><select class="select" id="m-currency" name="currency">';
        foreach (Money::options() as $code => $label) {
            $h .= '<option value="' . e((string) $code) . '"' . ($code === $file['currency'] ? ' selected' : '') . '>' . e(is_string($label) ? $label : (string) $code) . '</option>';
        }
        $h .= '</select></div><div class="field"><label for="m-order">Days written as</label><select class="select" id="m-order" name="order">'
            . '<option value="">Find out from the file</option><option value="dmy">Day first (31/12/2026)</option><option value="mdy">Month first (12/31/2026)</option></select></div></div>'
            . '<div class="row wraps"><button class="btn primary" type="submit">' . icon('upload') . 'Import</button><a class="btn ghost" href="' . e(studio_url('ads')) . '">Cancel</a></div></div></form>';
        // The first rows, to see which is the header.
        $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">The file\'s first rows</h2><p class="sub">Exports often have a title above the column names. The row marked Header holds them; choose another if it\'s wrong.</p></div></div>'
            . '<div class="table-wrap"><table class="t"><tbody>';
        foreach (array_slice($file['rows'], 0, 15, true) as $i => $row) {
            $h .= '<tr' . ($i === $header ? ' style="background:var(--surface-2);font-weight:620"' : '') . '><td class="nowrap">' . ($i === $header ? '<span class="pill">Header</span>'
                : '<a class="linkish small" href="' . e($base . '?header=' . $i) . '">Header</a>') . '</td>';
            foreach (array_slice((array) $row, 0, 10) as $c) {
                $h .= '<td class="small">' . e(mb_substr((string) $c, 0, 40)) . '</td>';
            }
            $h .= '</tr>';
        }
        $h .= '</tbody></table></div></section>';
        studio_page('studio/modules/page', ['title' => 'Import ad spend', 'nav' => 'ads', 'html' => $h]);
    }

    private function mapImport(string $token): never
    {
        $file = $this->kept($token);
        $store = $this->store();
        $cols = [];
        foreach ((array) input('col', []) as $role => $i) {
            if (isset(self::COLUMNS[$role]) && is_string($i) && ctype_digit($i)) {
                $cols[$role] = (int) $i;
            }
        }
        $platform = (string) input('platform');
        $currency = strtoupper((string) input('currency'));
        $file['cols'] = $cols;
        $file['header'] = max(0, min(14, input_int('header', (int) $file['header'])));
        $file['platform'] = isset(Report::PLATFORMS[$platform]) ? $platform : 'other';
        $file['currency'] = preg_match('/^[A-Z]{3}$/', $currency) ? $currency : $file['currency'];
        $order = in_array(input('order'), ['dmy', 'mdy'], true) ? (string) input('order') : '';
        try {
            @unlink(ROOT . '/storage/tmp/adspend-' . $file['token'] . '.json');
            $this->importFile($store, $file, $order);
        } catch (\RuntimeException $e) {
            $file['problem'] = $e->getMessage();
            unset($file['token']);
            redirect(studio_url('ads/map/' . $this->keep($file) . '?header=' . $file['header']));
        }
    }

    private function remove(): never
    {
        $store = $this->store();
        $platform = (string) input('platform');
        $from = (string) input('from');
        $to = (string) input('to');
        if (!isset(Report::PLATFORMS[$platform]) || Sheet::day($from) === null || Sheet::day($to) === null) {
            flash('error', 'Choose the ads and the days to remove.');
            redirect(studio_url('ads'));
        }
        [$from, $to] = $from <= $to ? [$from, $to] : [$to, $from];
        $n = Db::run('DELETE FROM ad_spend WHERE store_id = ? AND platform = ? AND day BETWEEN ? AND ?', [$store['id'], $platform, $from, $to])->rowCount();
        $this->remember('remove', 'ok', Report::PLATFORMS[$platform] . ' spend of ' . self::span($from, $to) . ' removed by ' . (user()['name'] ?? 'Studio') . ' (' . $n . ' rows).', 'remove', (int) $store['id']);
        flash('ok', $n ? 'Removed ' . Report::PLATFORMS[$platform] . ' spend of ' . self::span($from, $to) . '.' : 'There was no ' . Report::PLATFORMS[$platform] . ' spend on those days.');
        redirect(studio_url('ads?from=' . $from . '&to=' . $to));
    }

    /** The owner says a campaign tag on orders belongs to a campaign (or, with none chosen, forgets that). */
    private function match(): never
    {
        $store = $this->store();
        $platform = (string) input('platform');
        $tag = Report::norm((string) input('tag'));
        $key = (string) input('campaign');
        if (!isset(Report::PLATFORMS[$platform]) || $tag === '') {
            back('studio/ads');
        }
        if ($key === '') {
            Db::run('DELETE FROM ad_aliases WHERE store_id = ? AND platform = ? AND tag = ?', [$store['id'], $platform, mb_substr($tag, 0, 191)]);
            flash('ok', 'Orders tagged "' . $tag . '" aren\'t matched to a campaign any more.');
            back('studio/ads');
        }
        if (!Db::value('SELECT 1 FROM ad_spend WHERE store_id = ? AND CONCAT(platform, \'|\', campaign_key) = ? LIMIT 1', [$store['id'], $key])) {
            flash('error', 'Choose one of the campaigns in the list.');
            back('studio/ads');
        }
        Db::run('INSERT INTO ad_aliases (store_id, platform, tag, campaign_key, created_at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE campaign_key = VALUES(campaign_key)',
            [$store['id'], $platform, mb_substr($tag, 0, 191), $key, now()]);
        flash('ok', 'Orders tagged "' . $tag . '" now count for that campaign, earlier ones too.');
        back('studio/ads');
    }

    // ---- Straight from the platforms -------------------------------------------------------------------

    /** The platform's client for a store, or null when it isn't set up. */
    public function source(array $store, string $platform): ?Source
    {
        if ($platform === 'meta') {
            $acc = (string) preg_replace('/\D+/', '', $this->setting('meta_account', '', $store));
            $token = trim($this->setting('meta_token', '', $store));
            return $acc !== '' && $token !== '' ? new Meta($acc, $token) : null;
        }
        if ($platform === 'tiktok') {
            $t = $this->tiktok($store);
            $adv = trim($this->setting('tt_advertiser', '', $store)) ?: (string) ($t['advertisers'][0] ?? '');
            return $t && $adv !== '' ? new TikTok((string) $t['token'], $adv) : null;
        }
        return null;
    }

    /** TikTok's connection for a store: ['token', 'advertisers', 'since'] while it's for the app in the settings. */
    private function tiktok(array $store): array
    {
        $t = json_decode((string) Settings::get('adspend_tt_' . (int) $store['id'], ''), true);
        return is_array($t) && !empty($t['token']) && ($t['app'] ?? '') === trim($this->setting('tt_app_id', '', $store)) ? $t : [];
    }

    private function callbackUrl(): string
    {
        return url('studio/modules/adspend/tiktok/callback');
    }

    private function connect(): never
    {
        $store = $this->store();
        $auth = trim($this->setting('tt_auth_url', '', $store));
        $host = strtolower((string) parse_url($auth, PHP_URL_HOST));
        if (trim($this->setting('tt_app_id', '', $store)) === '' || trim($this->setting('tt_secret', '', $store)) === '' || parse_url($auth, PHP_URL_SCHEME) !== 'https'
            || !preg_match('/(^|\.)tiktok\.com$/', $host)) {
            flash('error', 'Add the TikTok app ID, secret and advertiser authorization URL (a tiktok.com address), and save first.');
            redirect(studio_url('modules/adspend'));
        }
        session_start_once();
        $state = token(16);
        $_SESSION['vt_tt_connect'] = ['state' => $state, 'store' => (int) $store['id'], 'at' => time()];
        $q = [];
        parse_str((string) parse_url($auth, PHP_URL_QUERY), $q);
        $q['state'] = $state;
        redirect(strtok($auth, '?') . '?' . http_build_query($q));
    }

    private function callback(): never
    {
        session_start_once();
        $want = $_SESSION['vt_tt_connect'] ?? null;
        unset($_SESSION['vt_tt_connect']);
        $back = studio_url('modules/adspend');
        if (!is_array($want) || !hash_equals((string) $want['state'], (string) input('state')) || time() - (int) $want['at'] > 900) {
            flash('error', 'That sign-in didn\'t come from here, or it took too long. Press Connect TikTok again.');
            redirect($back);
        }
        $code = (string) (input('auth_code') ?: input('code'));
        $store = Publisher::loadStore((int) $want['store']);
        if ($code === '' || !$store) {
            flash('error', 'TikTok didn\'t connect. Press Connect TikTok to try again.');
            redirect($back);
        }
        try {
            $t = TikTok::exchange(trim($this->setting('tt_app_id', '', $store)), trim($this->setting('tt_secret', '', $store)), $code);
        } catch (Refused | Busy $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }
        Settings::set('adspend_tt_' . (int) $store['id'], (string) json_encode($t + ['app' => trim($this->setting('tt_app_id', '', $store)), 'since' => now()]), true);
        $this->remember('connected', 'ok', 'TikTok connected by ' . (user()['name'] ?? 'Studio') . ' (' . count($t['advertisers']) . ' ad account' . (count($t['advertisers']) === 1 ? '' : 's') . ').', 'tiktok', (int) $store['id']);
        $this->queuePull($store, 'tiktok', 30);
        flash('ok', 'TikTok is connected. The last 30 days of spend are coming in now, then each day by itself.');
        redirect($back);
    }

    private function disconnect(): never
    {
        $store = $this->store();
        Settings::set('adspend_tt_' . (int) $store['id'], null);
        $this->remember('disconnected', 'ok', 'TikTok disconnected by ' . (user()['name'] ?? 'Studio') . '.', 'tiktok', (int) $store['id']);
        flash('ok', 'TikTok is disconnected. The spend already brought in stays.');
        redirect(studio_url('modules/adspend'));
    }

    private function testNow(): never
    {
        $store = $this->store();
        $said = [];
        $type = 'ok';
        if ($m = $this->source($store, 'meta')) {
            try {
                $a = $m->account();
                $said[] = 'Meta works: ad account "' . $a['name'] . '", in ' . $a['currency'] . ', time zone ' . $a['timezone'] . '.'
                    . ($a['currency'] !== '' && $a['currency'] !== $store['currency'] ? ' It spends in ' . $a['currency'] . ' and the store sells in ' . $store['currency'] . ': its spend is shown, but not counted in ROAS.' : '')
                    . ($a['timezone'] !== '' && $a['timezone'] !== (string) $store['timezone'] ? ' Its days follow ' . $a['timezone'] . ', the store\'s follow ' . ($store['timezone'] ?: 'UTC') . ', so a day\'s spend and sales can differ by those hours.' : '')
                    . (!$a['active'] ? ' The ad account isn\'t active.' : '');
            } catch (Refused | Busy $e) {
                [$said[], $type] = [$e->getMessage(), 'error'];
            }
        }
        if ($t = $this->source($store, 'tiktok')) {
            try {
                $y = (new \DateTimeImmutable('yesterday', new \DateTimeZone($store['timezone'] ?: 'UTC')))->format('Y-m-d');
                $rows = $t->spend($y, $y);
                $said[] = 'TikTok works: ' . count($rows) . ' campaign' . (count($rows) === 1 ? '' : 's') . ' with numbers yesterday.';
            } catch (Refused | Busy $e) {
                [$said[], $type] = [$e->getMessage(), 'error'];
            }
        }
        flash($said ? $type : 'error', $said ? implode(' ', $said) : 'Nothing to test: add a Meta ad account and token, or connect TikTok.');
        redirect(studio_url('modules/adspend'));
    }

    /** Ask for the platform's last $days days in the background, in the store's days. */
    private function queuePull(array $store, string $platform, int $days, int $delay = 0): void
    {
        $tz = new \DateTimeZone($store['timezone'] ?: 'UTC');
        $to = new \DateTimeImmutable('today', $tz);
        $this->queue('pull', ['store' => (int) $store['id'], 'platform' => $platform, 'from' => $to->modify('-' . ($days - 1) . ' days')->format('Y-m-d'), 'to' => $to->format('Y-m-d')], $delay, 4);
    }

    private function pullNow(): never
    {
        $store = $this->store();
        $days = max(1, min(90, input_int('days', 30)));
        $names = [];
        foreach (['meta', 'tiktok'] as $p) {
            if ($this->source($store, $p)) {
                $this->queuePull($store, $p, $days);
                $names[] = Report::PLATFORMS[$p];
            }
        }
        flash($names ? 'ok' : 'error', $names ? 'Bringing in the last ' . $days . ' days from ' . implode(' and ', $names) . ' in the background. Reload this page in a minute.'
            : 'Add a Meta ad account and token, or connect TikTok, in the module\'s settings first.');
        back('studio/ads');
    }

    private function pullJob(array $p): void
    {
        $store = Publisher::loadStore((int) ($p['store'] ?? 0));
        $platform = (string) ($p['platform'] ?? '');
        $src = $store ? $this->source($store, $platform) : null;
        if (!$src || Sheet::day((string) ($p['from'] ?? '')) === null || Sheet::day((string) ($p['to'] ?? '')) === null) {
            return;
        }
        try {
            $rows = $src->spend((string) $p['from'], (string) $p['to']);
        } catch (Refused $e) {
            $this->remember('pull-' . $platform, 'failed', $e->getMessage(), $platform, (int) $store['id']);
            return;
        }
        // Busy is thrown on: the job tries again later.
        $s = $this->save($store, $platform, $rows, 'api');
        $this->remember('pull-' . $platform, 'ok', Report::PLATFORMS[$platform] . ': ' . ($rows ? $this->summary($s) : 'no spend on ' . self::span((string) $p['from'], (string) $p['to'])) . '.', $platform, (int) $store['id']);
    }

    /** Every day: the last 3 days again from each platform set up (they keep correcting a day's spend for a day or two). */
    private function daily(): void
    {
        foreach (Db::all('SELECT id FROM stores WHERE deleted_at IS NULL') as $r) {
            $store = Publisher::loadStore((int) $r['id']);
            foreach (['meta', 'tiktok'] as $p) {
                if ($store && $this->source($store, $p)) {
                    $this->queuePull($store, $p, 3, random_int(0, 1800));
                }
            }
        }
    }

    // ---- The report -----------------------------------------------------------------------------------

    private function store(): array
    {
        $store = Publisher::loadStore(store_id());
        if (!$store) {
            abort(404);
        }
        return $store;
    }

    /** The days asked for: ?from=&to= (at most a year), else ?range=7|30|month|last. Returns [from, to, which]. */
    private function range(array $store): array
    {
        $tz = new \DateTimeZone($store['timezone'] ?: 'UTC');
        $today = new \DateTimeImmutable('today', $tz);
        $f = Sheet::day((string) input('from'));
        $t = Sheet::day((string) input('to'));
        if ($f !== null && $t !== null) {
            [$f, $t] = $f <= $t ? [$f, $t] : [$t, $f];
            $min = (new \DateTimeImmutable($t))->modify('-365 days')->format('Y-m-d');
            return [max($f, $min), $t, 'custom'];
        }
        return match ((string) input('range')) {
            '7' => [$today->modify('-6 days')->format('Y-m-d'), $today->format('Y-m-d'), '7'],
            'month' => [$today->format('Y-m-01'), $today->format('Y-m-d'), 'month'],
            'last' => [$today->modify('first day of last month')->format('Y-m-d'), $today->modify('last day of last month')->format('Y-m-d'), 'last'],
            default => [$today->modify('-29 days')->format('Y-m-d'), $today->format('Y-m-d'), '30'],
        };
    }

    public static function roas(?float $v): string
    {
        return $v === null ? '—' : number_format($v, 2) . '×';
    }

    private function verdict(?float $roas, array $store): string
    {
        $target = (float) str_replace(',', '.', $this->setting('target', '', $store));
        if ($roas === null || $target <= 0) {
            return '';
        }
        return $roas >= $target ? ' <span class="pill ok">Paying</span>' : ' <span class="pill bad">Losing</span>';
    }

    private function page(): never
    {
        $store = $this->store();
        [$from, $to, $which] = $this->range($store);
        $r = Report::build($store, $from, $to);
        $cur = (string) $store['currency'];
        $t = $r['totals'];
        $admin = in_array(user()['role'] ?? '', ['owner', 'admin'], true);
        $any = (bool) Db::value('SELECT 1 FROM ad_spend WHERE store_id = ? LIMIT 1', [$store['id']]);
        $target = (float) str_replace(',', '.', $this->setting('target', '', $store));

        $h = '<div class="page-head"><div class="t"><span class="label">' . e(self::span($from, $to)) . '</span><h1>Ad spend and ROAS</h1></div><div class="actions">'
            . '<div class="seg" role="group" aria-label="Period">';
        foreach (['7' => '7 days', '30' => '30 days', 'month' => 'This month', 'last' => 'Last month'] as $k => $label) {
            $h .= '<a href="' . e(studio_url('ads?range=' . $k)) . '"' . ($which === $k ? ' aria-current="page"' : '') . '>' . $label . '</a>';
        }
        $h .= '</div><a class="btn" href="' . e(studio_url('ads/export?from=' . $from . '&to=' . $to)) . '">' . icon('download') . 'CSV</a>'
            . ($admin ? '<a class="btn ghost" href="' . e(studio_url('modules/adspend')) . '">' . icon('settings') . 'Settings</a>' : '') . '</div></div>';
        $h .= '<form class="row wraps" method="get" action="' . e(studio_url('ads')) . '" style="gap:8px;margin:-6px 0 18px"><label class="small muted" for="ad-from">Or choose days</label>'
            . '<input class="input sm" type="date" id="ad-from" name="from" value="' . e($from) . '" aria-label="From"><span class="muted small">to</span>'
            . '<input class="input sm" type="date" name="to" value="' . e($to) . '" aria-label="To"><button class="btn sm" type="submit">Show</button></form>';

        foreach ($r['other'] as $c => $v) {
            $h .= '<div class="notice warn">' . icon('alert') . '<div><b>' . e(money((int) $v, (string) $c)) . ' was spent in ' . e((string) $c) . '.</b> The store sells in ' . e($cur)
                . ', so that spend is listed below but left out of the totals and its campaigns have no ROAS.</div></div>';
        }

        $h .= '<section class="kpis" aria-label="Numbers for ' . e(self::span($from, $to)) . '">'
            . '<div class="kpi"><span class="label">Ad spend</span><span class="v">' . e(money($t['spend'], $cur)) . '</span><span class="d">' . count($r['campaigns']) . ' campaign' . (count($r['campaigns']) === 1 ? '' : 's') . '</span></div>'
            . '<div class="kpi"><span class="label">Sales from ads</span><span class="v">' . e(money($t['sales'], $cur)) . '</span><span class="d">' . number_format($t['orders']) . ' order' . ($t['orders'] === 1 ? '' : 's') . '</span></div>'
            . '<div class="kpi"><span class="label">ROAS</span><span class="v">' . e(self::roas($t['roas'])) . '</span><span class="d">' . ($target > 0 ? 'break-even ' . e(self::roas($target)) : 'sales from ads ÷ spend') . '</span></div>'
            . '<div class="kpi"><span class="label">Cost per order</span><span class="v">' . ($t['cpo'] !== null ? e(money($t['cpo'], $cur)) : '—') . '</span><span class="d">spend ÷ orders from ads</span></div></section>';
        $h .= '<p class="small muted" style="margin:10px 0 22px">All sales on these days: ' . e(money($t['all'], $cur)) . ' from ' . number_format($t['allOrders']) . ' order' . ($t['allOrders'] === 1 ? '' : 's')
            . ($t['blended'] !== null ? '. All sales ÷ ad spend (blended ROAS): <b>' . e(self::roas($t['blended'])) . '</b>, counting buyers who came back without an ad link.' : '.') . '</p>';

        if (!$any) {
            $h .= '<section class="card"><div class="card-body stack"><h2 class="h3">See which ads pay</h2><p>Import what your campaigns spent, from a CSV or Excel export. Venturi puts each campaign next to the orders its ads brought: sales, ROAS and cost per order.'
                . ($admin ? ' Or bring spend in every day by itself: add your Meta ad account, or connect TikTok, in the <a class="linkish" href="' . e(studio_url('modules/adspend')) . '">settings</a>.' : '') . '</p></div></section>';
        }

        // Campaigns
        if ($r['campaigns']) {
            $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Campaigns</h2><p class="sub">Each order counts for the campaign of the last ad link the buyer clicked. Most spend first.</p></div></div>'
                . '<div class="table-wrap"><table class="t"><thead><tr><th>Campaign</th><th class="r">Spend</th><th class="r">Clicks</th><th class="r">Orders</th><th class="r">Sales</th><th class="r">ROAS</th><th class="r">Cost per order</th></tr></thead><tbody>';
            foreach ($r['campaigns'] as $c) {
                $same = $c['currency'] === $cur;
                $h .= '<tr><td>' . e($c['name']) . '<div class="small muted">' . e(Report::PLATFORMS[$c['platform']] ?? $c['platform']) . ($c['id'] !== '' && $c['id'] !== $c['name'] ? ' · <span class="mono">' . e($c['id']) . '</span>' : '') . '</div></td>'
                    . '<td class="r nowrap">' . e(money($c['spend'], $c['currency'])) . '</td><td class="r">' . ($c['clicks'] ? number_format($c['clicks']) : '') . '</td><td class="r">' . number_format($c['orders']) . '</td>'
                    . '<td class="r nowrap">' . e(money($c['sales'], $cur)) . '</td><td class="r nowrap"><b>' . e(self::roas($c['roas'])) . '</b>' . ($same ? $this->verdict($c['roas'], $store) : ' <span class="small muted">other currency</span>') . '</td>'
                    . '<td class="r nowrap">' . ($c['cpo'] !== null ? e(money($c['cpo'], $cur)) : '—') . '</td></tr>';
            }
            $h .= '</tbody></table></div></section>';
        } elseif ($any) {
            $h .= '<section class="card"><div class="card-body"><p class="muted">No ad spend on these days. Choose other days, or import them.</p></div></section>';
        }

        // Sales from ads that match no campaign
        if ($r['unmatched']) {
            $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Sales from ads with no campaign found</h2><p class="sub">Their link\'s campaign tag (utm_campaign) matches no imported campaign: '
                . 'the spend isn\'t imported yet, or the tag differs from the name. ' . ($admin && $r['list'] ? 'Tell Venturi which campaign each tag is; it\'s remembered.' : '') . '</p></div></div><div class="card-body stack tight">';
            foreach (array_slice($r['unmatched'], 0, 40) as $u) {
                $h .= '<div class="row between wraps" style="gap:10px;padding:6px 0;border-bottom:1px solid var(--line)"><div><b>' . e($u['tag'] !== '' ? $u['tag'] : 'No campaign tag') . '</b><div class="small muted">'
                    . e(Report::PLATFORMS[$u['platform']] ?? $u['platform']) . ' · ' . number_format($u['orders']) . ' order' . ($u['orders'] === 1 ? '' : 's') . ' · ' . e(money($u['sales'], $cur)) . '</div></div>';
                if ($admin && $r['list'] && $u['norm'] !== '') {
                    $h .= '<form class="row" method="post" action="' . e(studio_url('ads/match')) . '" style="gap:8px">' . csrf_field()
                        . '<input type="hidden" name="platform" value="' . e($u['platform']) . '"><input type="hidden" name="tag" value="' . e($u['tag']) . '">'
                        . '<select class="select sm" name="campaign" aria-label="The campaign for ' . e($u['tag']) . '"><option value="">It\'s campaign…</option>';
                    foreach ($r['list'] as $k => $label) {
                        $h .= '<option value="' . e((string) $k) . '">' . e($label) . '</option>';
                    }
                    $h .= '</select><button class="btn sm" type="submit">Save</button></form>';
                }
                $h .= '</div>';
            }
            $h .= '</div></section>';
        }

        // By day
        $shown = array_filter($r['days'], fn($d) => $d['spend'] || $d['all']);
        if ($shown) {
            $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">By day</h2><p class="sub">In the store\'s days (' . e($store['timezone'] ?: 'UTC') . ').</p></div></div>'
                . '<div class="table-wrap"><table class="t"><thead><tr><th>Day</th><th class="r">Spend</th><th class="r">Sales from ads</th><th class="r">ROAS</th><th class="r">All sales</th></tr></thead><tbody>';
            foreach (array_reverse($shown, true) as $d => $v) {
                $h .= '<tr><td class="nowrap">' . e((new \DateTimeImmutable($d))->format('D j M')) . '</td><td class="r nowrap">' . e(money($v['spend'], $cur)) . '</td><td class="r nowrap">' . e(money($v['sales'], $cur))
                    . ($v['orders'] ? ' <span class="small muted">(' . $v['orders'] . ')</span>' : '') . '</td><td class="r">' . e(self::roas($v['spend'] > 0 ? $v['sales'] / $v['spend'] : null)) . '</td><td class="r nowrap">' . e(money($v['all'], $cur)) . '</td></tr>';
            }
            $h .= '</tbody></table></div></section>';
        }

        $h .= '<div class="grid two">';
        if ($admin) {
            $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Import spend</h2><p class="sub">A CSV or Excel export, broken down by day and campaign. Importing the same days again replaces them.</p></div></div>'
                . '<form class="card-body stack" method="post" action="' . e(studio_url('ads/import')) . '" enctype="multipart/form-data">' . csrf_field()
                . '<div class="field"><label for="ad-file">Export file</label><input class="input" type="file" id="ad-file" name="file" accept=".csv,.tsv,.txt,.xlsx" required></div>'
                . '<div class="grid two"><div class="field"><label for="ad-platform">Ads from</label><select class="select" id="ad-platform" name="platform"><option value="">Find out from the file</option>';
            foreach (Report::PLATFORMS as $k => $label) {
                $h .= '<option value="' . $k . '">' . e($label) . '</option>';
            }
            $h .= '</select></div><div class="field"><label for="ad-cur">Currency, when the file doesn\'t say</label><input class="input" id="ad-cur" name="currency" value="' . e($cur) . '" maxlength="3" pattern="[A-Za-z]{3}"></div></div>'
                . '<div><button class="btn primary" type="submit">' . icon('upload') . 'Import</button></div>'
                . '<details class="small"><summary>How to export</summary><ul class="stack tight" style="margin:8px 0 0;padding-left:18px">'
                . '<li><b>Meta Ads Manager:</b> Campaigns › Breakdown › By time › Day, then Reports › Export table data › CSV.</li>'
                . '<li><b>TikTok Ads Manager:</b> Analytics › Custom reports › Create report with the dimensions By Day and Campaign name, and the metric Cost, then Export.</li>'
                . '<li><b>Google Ads:</b> Campaigns › Segment › Time › Day (for up to 16 days; longer ranges from Reports › Report editor), then Download › CSV.</li></ul></details>'
                . '</form></section>';
        }
        // Tag the ads
        $tags = [
            'Meta' => ['utm_source={{site_source_name}}&utm_medium=paid&utm_campaign={{campaign.name}}&utm_id={{campaign.id}}&utm_content={{ad.name}}', 'In Ads Manager, each ad › Tracking › URL parameters.'],
            'TikTok' => ['utm_source=tiktok&utm_medium=paid&utm_campaign=__CAMPAIGN_NAME__&utm_id=__CAMPAIGN_ID__&utm_content=__CID_NAME__', 'In each ad, under the destination URL › URL parameters.'],
            'Google' => ['utm_source=google&utm_medium=paid&utm_campaign=Your+campaign+name&utm_id={campaignid}', 'Campaign settings › Campaign URL options › Final URL suffix. Write the campaign\'s name as Google Ads shows it.'],
        ];
        $h .= '<section class="card"><div class="card-head"><div><h2 class="h3">Tag your ads</h2><p class="sub">With these on your ads\' links, each order finds its campaign by itself, even after a campaign is renamed.</p></div></div><div class="card-body stack">';
        foreach ($tags as $name => [$code, $where]) {
            $h .= '<div class="stack tight"><div class="row between"><b>' . $name . '</b><button class="btn sm ghost" type="button" data-copy="' . e($code) . '" data-copied="Copied">' . icon('copy', 'sm') . 'Copy</button></div>'
                . '<code class="mono small" style="overflow-wrap:anywhere">' . e($code) . '</code><span class="small muted">' . e($where) . '</span></div>';
        }
        $h .= '</div></section></div>';

        if ($admin && $any) {
            $h .= '<details class="card" style="margin-top:18px"><summary class="card-body"><b>Remove imported spend</b> <span class="muted small">for days imported by mistake</span></summary>'
                . '<form class="card-body row wraps" method="post" action="' . e(studio_url('ads/remove')) . '" style="gap:8px;padding-top:0" data-confirm="Remove this spend? The orders stay." data-confirm-ok="Remove">' . csrf_field()
                . '<select class="select sm" name="platform" aria-label="Ads from">';
            foreach (Report::PLATFORMS as $k => $label) {
                $h .= '<option value="' . $k . '">' . e($label) . '</option>';
            }
            $h .= '</select><input class="input sm" type="date" name="from" value="' . e($from) . '" aria-label="From"><span class="muted small">to</span><input class="input sm" type="date" name="to" value="' . e($to) . '" aria-label="To">'
                . '<button class="btn sm ghost" type="submit">Remove</button></form></details>';
        }
        studio_page('studio/modules/page', ['title' => 'Ad spend and ROAS', 'nav' => 'ads', 'html' => $h]);
    }

    private function export(): never
    {
        $store = $this->store();
        [$from, $to] = $this->range($store);
        $r = Report::build($store, $from, $to);
        $cur = (string) $store['currency'];
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ads-' . $from . '-to-' . $to . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $cell = fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; // no formulas when opened in a spreadsheet
        fputcsv($out, ['Platform', 'Campaign', 'Campaign ID', 'Currency', 'Spend', 'Impressions', 'Clicks', 'Orders', 'Sales (' . $cur . ')', 'ROAS', 'Cost per order'], ',', '"', '');
        foreach ($r['campaigns'] as $c) {
            fputcsv($out, array_map($cell, [Report::PLATFORMS[$c['platform']] ?? $c['platform'], $c['name'], $c['id'], $c['currency'], Money::major($c['spend'], $c['currency']), $c['impressions'], $c['clicks'],
                $c['orders'], Money::major($c['sales'], $cur), $c['roas'] !== null ? round($c['roas'], 2) : '', $c['cpo'] !== null ? Money::major($c['cpo'], $cur) : '']), ',', '"', '');
        }
        foreach ($r['unmatched'] as $u) {
            fputcsv($out, array_map($cell, [Report::PLATFORMS[$u['platform']] ?? $u['platform'], ($u['tag'] !== '' ? $u['tag'] : 'No campaign tag') . ' (no campaign found)', '', '', '', '', '', $u['orders'], Money::major($u['sales'], $cur), '', '']), ',', '"', '');
        }
        fclose($out);
        exit;
    }

    // ---- Studio: the module page and the Today card -------------------------------------------------------

    public function panel(): string
    {
        $store = Publisher::loadStore(store_id());
        if (!$store) {
            return '';
        }
        $sid = (int) $store['id'];
        $base = studio_url('modules/adspend');
        $log = $this->recent(30, $sid);
        $last = function (string $p) use ($log): string {
            foreach ($log as $l) {
                if ($l['kind'] === 'pull-' . $p) {
                    return '<span class="small ' . ($l['status'] === 'ok' ? 'muted' : '') . '"' . ($l['status'] === 'ok' ? '' : ' style="color:var(--red-ink)"') . '>Last: ' . e($l['detail']) . ' (' . e(ago($l['created_at'])) . ')</span>';
                }
            }
            return '<span class="small muted">Nothing brought in yet.</span>';
        };
        $h = '<div class="card card-body stack"><div class="row between wraps"><div><h3>The report</h3><p class="small muted">Spend, sales, ROAS and cost per order by campaign and by day. Import exports there.</p></div>'
            . '<a class="btn primary" href="' . e(studio_url('ads')) . '">' . icon('chart') . 'Open the report</a></div></div>';
        $meta = $this->source($store, 'meta');
        $tt = $this->tiktok($store);
        $h .= '<div class="card card-body stack"><h3>Straight from the platforms</h3>'
            . '<div class="stack tight"><b>Meta</b>' . ($meta ? $last('meta') : '<span class="small muted">Add the ad account ID and a token above to bring spend in every day.</span>') . '</div>'
            . '<div class="stack tight"><b>TikTok</b>';
        if (trim($this->setting('tt_app_id', '', $store)) === '') {
            $h .= '<span class="small muted">Add your TikTok app above to bring spend in every day.</span>';
        } else {
            $h .= ($tt ? '<span class="small"><span class="pill ok">Connected</span> ' . count((array) $tt['advertisers']) . ' ad account' . (count((array) $tt['advertisers']) === 1 ? '' : 's') . ', since ' . e(substr((string) ($tt['since'] ?? ''), 0, 10)) . '</span>' . $last('tiktok')
                    : '<span class="small"><span class="pill warn">Not connected</span></span>')
                . '<div class="row wraps"><a class="btn sm' . ($tt ? '' : ' primary') . '" href="' . e($base . '/tiktok/connect') . '">' . ($tt ? 'Connect again' : 'Connect TikTok') . '</a>'
                . ($tt ? '<form method="post" action="' . e($base . '/tiktok/disconnect') . '" data-confirm="Disconnect TikTok? Its spend stops coming in; what\'s there stays.">' . csrf_field() . '<button class="btn sm ghost" type="submit">Disconnect</button></form>' : '') . '</div>'
                . '<span class="small muted">Advertiser redirect URL for your TikTok app: <span class="mono">' . e($this->callbackUrl()) . '</span></span>';
        }
        $h .= '</div>';
        if ($meta || $tt) {
            $h .= '<div class="row wraps"><form method="post" action="' . e($base . '/test') . '">' . csrf_field() . '<button class="btn sm" type="submit">Test connection</button></form>'
                . '<form method="post" action="' . e(studio_url('ads/pull')) . '">' . csrf_field() . '<input type="hidden" name="days" value="30"><button class="btn sm" type="submit">Bring in the last 30 days now</button></form></div>'
                . '<p class="small muted">Each night the last 3 days come in again: the platforms keep correcting a day\'s spend for a day or two.</p>';
        }
        $h .= '</div>';
        if ($log) {
            $h .= '<div class="card card-body stack tight"><h3>Lately</h3>';
            foreach (array_slice($log, 0, 12) as $l) {
                $h .= '<div class="row between small"><span' . ($l['status'] === 'failed' ? ' style="color:var(--red-ink)"' : '') . '>' . e($l['detail']) . '</span><span class="muted nowrap">' . e(ago($l['created_at'])) . '</span></div>';
            }
            $h .= '</div>';
        }
        return $h;
    }

    /** On the Today page: this period's spend and what it brought. */
    private function todayCard(array $store, int $range): string
    {
        if (!$store || !Db::value('SELECT 1 FROM ad_spend WHERE store_id = ? LIMIT 1', [$store['id']])) {
            return '';
        }
        $range = in_array($range, [1, 7, 30], true) ? $range : 7;
        $tz = new \DateTimeZone($store['timezone'] ?: 'UTC');
        $to = (new \DateTimeImmutable('today', $tz))->format('Y-m-d');
        $from = (new \DateTimeImmutable('today', $tz))->modify('-' . ($range - 1) . ' days')->format('Y-m-d');
        $r = Report::build($store, $from, $to);
        $t = $r['totals'];
        $cur = (string) $store['currency'];
        $best = null;
        foreach ($r['campaigns'] as $c) {
            if ($c['roas'] !== null && $c['spend'] > 0 && ($best === null || $c['roas'] > $best['roas'])) {
                $best = $c;
            }
        }
        $stat = fn(string $label, string $v, string $sub = '') => '<div class="stack" style="gap:2px;min-width:120px"><span class="small muted">' . $label . '</span><b style="font-size:20px">' . $v . '</b>' . ($sub !== '' ? '<span class="small muted">' . $sub . '</span>' : '') . '</div>';
        return '<section class="card" aria-labelledby="ads-h"><div class="card-head"><div><h2 id="ads-h">Ads</h2><p class="sub">Spend and the sales it brought, ' . e([1 => 'today', 7 => 'the last 7 days', 30 => 'the last 30 days'][$range]) . '.</p></div>'
            . '<a class="btn ghost sm" href="' . e(studio_url('ads?from=' . $from . '&to=' . $to)) . '">Report</a></div><div class="card-body"><div class="row wraps" style="gap:28px;align-items:flex-start">'
            . $stat('Ad spend', e(money($t['spend'], $cur)))
            . $stat('Sales from ads', e(money($t['sales'], $cur)), number_format($t['orders']) . ' order' . ($t['orders'] === 1 ? '' : 's'))
            . $stat('ROAS', e(self::roas($t['roas'])) . $this->verdict($t['roas'], $store))
            . $stat('Cost per order', $t['cpo'] !== null ? e(money($t['cpo'], $cur)) : '—')
            . ($best ? $stat('Best campaign', e(mb_strimwidth($best['name'], 0, 40, '…')), e(self::roas($best['roas'])) . ' ROAS') : '')
            . '</div></div></section>';
    }
}
