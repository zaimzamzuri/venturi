<?php
// Studio > Settings: the store (name, address, money, delivery, footer), every word buyers read,
// the store's own code, sending email, the team and the system's health. Studio > Your account is
// each person's own name, email and password.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Auth;
use Venturi\Core;
use Venturi\Countries;
use Venturi\Db;
use Venturi\Flow;
use Venturi\Jobs;
use Venturi\Lang;
use Venturi\Mailer;
use Venturi\Money;
use Venturi\Packages;
use Venturi\Publisher;
use Venturi\Settings as S;
use Venturi\TwoStep;
use Venturi\Words;

final class Settings
{
    /** key => [label, address, who may open it] */
    public const TABS = [
        'store'   => ['Store', 'settings', 'admin'],
        'wording' => ['Wording', 'settings/wording', 'admin'],
        'code'    => ['Custom code', 'settings/code', 'admin'],
        'email'   => ['Email', 'settings/email', 'admin'],
        'team'    => ['Team', 'settings/team', 'owner'],
        'system'  => ['System', 'settings/system', 'admin'],
    ];

    public const ROLE_HELP = [
        'owner' => 'Everything, including the team, uploading packages and deleting stores.',
        'admin' => 'Everything except the team, uploading packages and deleting stores.',
        'staff' => 'Orders and contacts only: marking paid and sent, notes, messages.',
    ];

    // ---- Store ----------------------------------------------------------------------------------

    public function store(): void
    {
        $store = current_store();
        $pages = Db::all('SELECT s.slug, s.name, f.name flow FROM steps s JOIN flows f ON f.id = s.flow_id
            WHERE s.store_id = ? AND s.deleted_at IS NULL AND f.deleted_at IS NULL ORDER BY f.name, s.position', [$store['id']]);
        self::page('store', [
            'stores' => \Venturi\Demo::on() ? Db::all('SELECT id, name, domain, prefix, currency FROM stores WHERE id = ?', [$store['id']])
                : Db::all('SELECT id, name, domain, prefix, currency FROM stores WHERE deleted_at IS NULL ORDER BY id'),
            'pages' => $pages,
            'priced' => (int) Db::value('SELECT COUNT(*) FROM products WHERE store_id = ? AND deleted_at IS NULL', [$store['id']])
                + (int) Db::value('SELECT COUNT(*) FROM orders WHERE store_id = ?', [$store['id']]) > 0,
            'publicUrl' => Publisher::origin($store) . Publisher::path($store, ''),
        ]);
    }

    public function saveStore(): void
    {
        $store = current_store();
        $err = [];
        $name = trim((string) input('name'));
        if ($name === '') {
            $err[] = 'Give the store a name.';
        }
        $email = strtolower(trim((string) input('email')));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err[] = 'The store email isn\'t a valid address.';
        }
        $country = strtoupper((string) input('country'));
        $country = isset(Countries::ALL[$country]) ? $country : $store['country'];
        $locale = isset(Lang::NAMES[(string) input('locale')]) ? (string) input('locale') : $store['locale'];
        $tz = in_array((string) input('timezone'), \DateTimeZone::listIdentifiers(), true) ? (string) input('timezone') : $store['timezone'];

        // Currency: prices are kept in the currency's smallest unit, so switching to a currency with
        // other decimals (MYR 2, JPY 0, KWD 3) would change every price. Only allowed when it can't.
        $currency = strtoupper((string) input('currency'));
        if (!isset(Money::CURRENCIES[$currency])) {
            $currency = $store['currency'];
        }
        if ($currency !== $store['currency'] && Money::decimals($currency) !== Money::decimals($store['currency'])) {
            $has = (int) Db::value('SELECT COUNT(*) FROM products WHERE store_id = ? AND deleted_at IS NULL', [$store['id']])
                + (int) Db::value('SELECT COUNT(*) FROM orders WHERE store_id = ?', [$store['id']]);
            if ($has > 0) {
                $err[] = $currency . ' counts money with ' . Money::decimals($currency) . ' decimals and ' . $store['currency'] . ' with '
                    . Money::decimals($store['currency']) . ', so every price would change. Add a new store for ' . $currency . ' instead.';
                $currency = $store['currency'];
            }
        }

        // Where buyers find the pages: its own domain, or a folder of this site.
        $domain = strtolower(trim((string) input('domain')));
        $domain = (string) preg_replace('#^https?://#', '', rtrim($domain, '/'));
        if ($domain !== '' && !preg_match('/^(?=.{3,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
            $err[] = 'The domain should look like shop.example.com (no https://, no slashes).';
            $domain = (string) $store['domain'];
        }
        if ($domain !== '' && Db::value('SELECT id FROM stores WHERE domain = ? AND id <> ? AND deleted_at IS NULL', [$domain, $store['id']])) {
            $err[] = $domain . ' is used by another store.';
            $domain = (string) $store['domain'];
        }
        $prefix = trim((string) input('prefix'), '/ ');
        $prefix = $prefix === '' ? '' : slugify($prefix, 60);
        if ($prefix !== '' && in_array($prefix, Flow::RESERVED, true)) {
            $err[] = '"' . $prefix . '" is used by Venturi itself. Pick another folder name.';
            $prefix = $store['prefix'];
        }
        if ($prefix !== '' && Db::value('SELECT id FROM stores WHERE prefix = ? AND id <> ? AND deleted_at IS NULL', [$prefix, $store['id']])) {
            $err[] = 'Another store uses the folder /' . $prefix . '.';
            $prefix = $store['prefix'];
        }
        if ($prefix === '' && $domain === '' && Db::value("SELECT id FROM stores WHERE prefix = '' AND (domain IS NULL OR domain = '') AND id <> ? AND deleted_at IS NULL", [$store['id']])) {
            $err[] = 'Only one store can sit at the top of this site. Give this one a folder name or its own domain.';
            $prefix = $store['prefix'] !== '' ? $store['prefix'] : slugify($name ?: $store['name'], 40);
        }
        if (\Venturi\Demo::on()) {
            // The public demo: a demo store keeps its address (they share this site).
            [$domain, $prefix] = [(string) $store['domain'], (string) $store['prefix']];
        }

        $settings = $store['settings'];
        $home = trim((string) input('home'));
        $settings['home'] = $home !== '' && Db::value('SELECT id FROM steps WHERE store_id = ? AND slug = ? AND deleted_at IS NULL', [$store['id'], $home]) ? $home : '';
        $flat = trim((string) input('ship_flat'));
        $free = trim((string) input('ship_free'));
        $settings['shipping'] = ['flat' => $flat === '' ? 0 : max(0, (int) Money::parse($flat, $currency)), 'free_over' => $free === '' ? 0 : max(0, (int) Money::parse($free, $currency))];
        $rate = \Venturi\Tax::parse((string) input('tax_rate'));
        if (input_bool('tax_on') && ($rate === null || $rate === 0)) {
            $err[] = 'Give the tax rate as a percent, like 8 or 6.5.';
        }
        $settings['tax'] = ['on' => input_bool('tax_on') && $rate ? 1 : 0, 'name' => mb_substr(trim((string) input('tax_name')), 0, 30), 'rate' => $rate ?? (int) ($store['settings']['tax']['rate'] ?? 0),
            'included' => (string) input('tax_included') === '0' ? '0' : '1', 'shipping' => input_bool('tax_shipping') ? 1 : 0, 'number' => mb_substr(trim((string) input('tax_number')), 0, 40)];
        $footer = ['text' => mb_substr(trim((string) input('footer_text')), 0, 200)];
        foreach (['terms', 'privacy', 'refunds', 'contact'] as $k) {
            $v = trim((string) input('footer_' . $k));
            if ($v !== '' && !preg_match('#^(https?://[^\s"<>]{3,500}|/[^\s"<>]{0,300}|mailto:[^\s"<>]{3,200})$#i', $v)) {
                $err[] = 'The ' . $k . ' link should start with https:// or /.';
                $v = (string) ($store['settings']['footer'][$k] ?? '');
            }
            $footer[$k] = $v;
        }
        $settings['footer'] = $footer;
        $settings['notify_off'] = !input_bool('notify');
        if (input('sub_grace', null) !== null) { // only from the form that has these fields
            $settings['subscriptions'] = ['remind' => max(0, min(14, input_int('sub_remind', 3))), 'grace' => max(1, min(60, input_int('sub_grace', 7))), 'buyer_cancel' => input_bool('sub_cancel') ? '1' : '0'];
        }
        $notifyTo = strtolower(trim((string) input('notify_to')));
        $settings['notify_to'] = filter_var($notifyTo, FILTER_VALIDATE_EMAIL) ? $notifyTo : '';
        $settings['whatsapp'] = (string) preg_replace('/[^\d+]/', '', (string) input('whatsapp'));

        $logo = (string) input('logo');
        $logo = preg_match('#^\d+/[a-z0-9._-]+$#', $logo) ? $logo : '';

        Db::update('stores', [
            'name' => mb_substr($name !== '' ? $name : $store['name'], 0, 120), 'email' => $email, 'phone' => mb_substr(trim((string) input('phone')), 0, 40),
            'logo' => $logo, 'country' => $country, 'currency' => $currency, 'locale' => $locale, 'timezone' => $tz,
            'domain' => $domain !== '' ? $domain : null, 'prefix' => $prefix, 'settings' => $settings, 'updated_at' => now(),
        ], 'id = ?', [$store['id']]);
        Publisher::map();
        Jobs::push('publish', ['store_id' => (int) $store['id']]);
        if ($domain !== (string) $store['domain']) {
            Jobs::push('venturi.addresses');
        }
        Core::activity('settings.store', 'store:' . $store['id']);
        if ($err) {
            flash('error', implode(' ', $err) . ' Everything else is saved.');
        } else {
            flash('ok', 'Saved. Live pages are updated in a moment.');
        }
        redirect(studio_url('settings'));
    }

    public function createStore(): void
    {
        $cur = current_store();
        $name = trim((string) input('name'));
        if ($name === '') {
            flash('error', 'Give the new store a name.');
            redirect(studio_url('settings#stores'));
        }
        $currency = strtoupper((string) input('currency'));
        $currency = isset(Money::CURRENCIES[$currency]) ? $currency : $cur['currency'];
        $base = slugify($name, 40);
        $slug = $base;
        for ($i = 2; Db::value('SELECT id FROM stores WHERE slug = ?', [$slug]); $i++) {
            $slug = $base . '-' . $i;
        }
        $prefix = in_array($slug, Flow::RESERVED, true) ? $slug . '-shop' : $slug;
        for ($i = 2; Db::value('SELECT id FROM stores WHERE prefix = ? AND deleted_at IS NULL', [$prefix]); $i++) {
            $prefix = $slug . '-' . $i;
        }
        $id = Db::insert('stores', ['name' => mb_substr($name, 0, 120), 'slug' => $slug, 'prefix' => $prefix, 'currency' => $currency,
            'locale' => $cur['locale'], 'country' => $cur['country'], 'timezone' => $cur['timezone'], 'email' => $cur['email'],
            'theme' => json_encode(\Venturi\Theme::defaults()), 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        session_start_once();
        $_SESSION['store_id'] = $id;
        Publisher::map();
        Core::activity('store.created', 'store:' . $id, ['name' => $name]);
        flash('ok', $name . ' is ready. Its pages live at /' . $prefix . ' until you give it a domain.');
        redirect(studio_url('settings'));
    }

    public function deleteStore(string $id): void
    {
        $s = Db::one('SELECT * FROM stores WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if (!$s) {
            abort(404);
        }
        if ((int) Db::value('SELECT COUNT(*) FROM stores WHERE deleted_at IS NULL') < 2) {
            flash('error', 'This is the only store. Add another one before deleting it.');
            redirect(studio_url('settings'));
        }
        if (trim((string) input('confirm')) !== $s['name']) {
            flash('error', 'Type the store\'s name exactly to delete it.');
            redirect(studio_url('settings#danger'));
        }
        Db::update('stores', ['deleted_at' => now(), 'domain' => null, 'slug' => substr($s['slug'], 0, 40) . '-deleted-' . $s['id']], 'id = ?', [$s['id']]);
        session_start_once();
        $_SESSION['store_id'] = (int) Db::value('SELECT id FROM stores WHERE deleted_at IS NULL ORDER BY id LIMIT 1');
        Publisher::map();
        Core::activity('store.deleted', 'store:' . $s['id'], ['name' => $s['name']]);
        flash('ok', $s['name'] . ' was deleted. Its pages are offline; its orders stay in the database.');
        redirect(studio_url('settings'));
    }

    // ---- Wording: every word buyers read ---------------------------------------------------------

    public function wording(): void
    {
        $store = current_store();
        self::page('wording', ['groups' => Words::catalogue($store['locale']), 'own' => Words::overrides($store)]);
    }

    public function saveWording(): void
    {
        $store = current_store();
        $own = [];
        if (!input_bool('reset')) {
            $posted = (array) input('w', []);
            foreach (Words::catalogue($store['locale']) as $rows) {
                foreach ($rows as [$key, $default]) {
                    $v = trim(str_replace("\r\n", "\n", (string) ($posted[self::wordId($key)] ?? '')));
                    if ($v !== '' && $v !== $default) {
                        $own[$key] = mb_substr($v, 0, 1000);
                    }
                }
            }
        }
        $settings = $store['settings'];
        $settings['words'] = $own;
        Db::update('stores', ['settings' => $settings, 'updated_at' => now()], 'id = ?', [$store['id']]);
        Jobs::push('publish', ['store_id' => (int) $store['id']]);
        Core::activity('settings.wording', 'store:' . $store['id'], ['own' => count($own)]);
        flash('ok', input_bool('reset') ? 'Every text is back to the standard words.' : ($own ? 'Saved. ' . count($own) . ' text' . (count($own) === 1 ? ' is' : 's are') . ' in your own words.' : 'Saved. All texts use the standard words.'));
        redirect(studio_url('settings/wording'));
    }

    /** A form-safe name for a text's key (keys hold spaces, %s and punctuation). */
    public static function wordId(string $key): string
    {
        return substr(hash('sha256', $key), 0, 16);
    }

    // ---- Custom code -------------------------------------------------------------------------------

    public function code(): void
    {
        self::page('code', ['code' => Publisher::storeCode(current_store())]);
    }

    public function saveCode(): void
    {
        $store = current_store();
        $origins = [];
        $bad = [];
        foreach (preg_split('/[\s,]+/', (string) input('origins')) ?: [] as $o) {
            $o = rtrim(trim($o), '/');
            if ($o === '') {
                continue;
            }
            if (preg_match('#^https://(\*\.)?[a-z0-9.-]+\.[a-z]{2,63}(:\d{2,5})?$#i', $o)) {
                $origins[] = strtolower($o);
            } else {
                $bad[] = $o;
            }
        }
        $settings = $store['settings'];
        $settings['code'] = [
            'css' => mb_substr((string) input('css'), 0, 100000),
            'head' => mb_substr((string) input('head'), 0, 100000),
            'end' => mb_substr((string) input('end'), 0, 100000),
            'origins' => array_values(array_unique(array_slice($origins, 0, 60))),
            'open' => input_bool('open'),
        ];
        Db::update('stores', ['settings' => $settings, 'updated_at' => now()], 'id = ?', [$store['id']]);
        Jobs::push('publish', ['store_id' => (int) $store['id']]);
        Core::activity('settings.code', 'store:' . $store['id']);
        flash($bad ? 'error' : 'ok', $bad ? 'Saved, but these aren\'t addresses like https://example.com and were left out: ' . implode(', ', array_slice($bad, 0, 5)) : 'Saved. Live pages are updated in a moment.');
        redirect(studio_url('settings/code'));
    }


    // ---- Email -----------------------------------------------------------------------------------

    public function email(): void
    {
        $keys = ['mailer', 'host', 'port', 'encryption', 'username', 'from_email', 'from_name'];
        $mail = [];
        foreach ($keys as $k) {
            $mail[$k] = (string) S::get('mail_' . $k, '');
        }
        $mail['mailer'] = $mail['mailer'] ?: 'mail';
        $mail['has_password'] = trim((string) S::get('mail_password', '')) !== '';
        self::page('email', ['mail' => $mail, 'trouble' => \Venturi\Mailer::trouble(), 'me' => user()]);
    }

    public function saveEmail(): void
    {
        [$cfg, $err] = self::mailInput();
        if ($err) {
            flash('error', $err);
            redirect(studio_url('settings/email'));
        }
        foreach ($cfg as $k => $v) {
            if ($k === 'password') {
                if ($v !== null) {
                    S::set('mail_password', $v, true);
                }
                continue;
            }
            S::set('mail_' . $k, $v);
        }
        Core::activity('settings.email');
        flash('ok', 'Saved.' . ($cfg['mailer'] === 'log' ? ' Emails are written to the log, not sent: switch to a sending method before taking orders.' : ' Send a test to check it works.'));
        redirect(studio_url('settings/email'));
    }

    /** Send a test email with the settings in the form (saved or not) to the person signed in. */
    public function testEmail(): void
    {
        [$cfg, $err] = self::mailInput();
        if ($err) {
            json_out(['error' => 'invalid', 'message' => $err], 422);
        }
        $cfg['password'] ??= (string) S::get('mail_password', '');
        $me = user();
        $store = current_store();
        $html = Mailer::layout($store, 'It works', '<p>This test came from Venturi\'s Settings › Email. Receipts and order emails will be sent the same way.</p>');
        $r = Mailer::send((string) $me['email'], 'Test email from Venturi', $html, ['name' => $cfg['from_name'] ?: $store['name'], 'email' => $cfg['from_email']], $cfg);
        if ($r === true) {
            json_out(['ok' => true, 'message' => $cfg['mailer'] === 'log' ? 'Written to storage/logs/mail.log (the "write to the log" method sends nothing).' : 'Sent to ' . $me['email'] . '. Check the inbox (and the spam folder).']);
        }
        json_out(['error' => 'failed', 'message' => 'Not sent: ' . $r], 422);
    }

    /** [settings from the form, error or null]. password: null = keep the saved one. */
    private static function mailInput(): array
    {
        $mailer = in_array((string) input('mailer'), ['mail', 'smtp', 'log'], true) ? (string) input('mailer') : 'mail';
        $from = strtolower(trim((string) input('from_email')));
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return [[], 'Enter the address emails come from.'];
        }
        $cfg = ['mailer' => $mailer, 'from_email' => $from, 'from_name' => mb_substr(trim((string) input('from_name')), 0, 80),
            'host' => trim((string) input('host')), 'port' => (string) max(1, min(65535, input_int('port', 587))),
            'encryption' => in_array((string) input('encryption'), ['tls', 'ssl', 'none'], true) ? (string) input('encryption') : 'tls',
            'username' => trim((string) input('username')), 'password' => null];
        $pass = (string) input('password');
        if ($pass !== '') {
            $cfg['password'] = $pass;
        } elseif (input_bool('clear_password')) {
            $cfg['password'] = '';
        }
        if ($mailer === 'smtp' && ($cfg['host'] === '' || !preg_match('/^[a-z0-9.-]+$/i', $cfg['host']))) {
            return [[], 'Enter the SMTP server, like smtp.example.com.'];
        }
        return [$cfg, null];
    }

    // ---- Team ------------------------------------------------------------------------------------

    public function team(): void
    {
        session_start_once();
        $new = $_SESSION['new_member'] ?? null;
        unset($_SESSION['new_member']);
        self::page('team', ['users' => Db::all('SELECT id, name, email, role, created_at, last_login_at, disabled_at, totp_enabled_at FROM users ORDER BY disabled_at IS NOT NULL, role = \'staff\', role = \'admin\', name'),
            'new' => $new, 'me' => user()]);
    }

    public function saveMember(): void
    {
        $id = input_int('id');
        $role = isset(Auth::ROLES[(string) input('role')]) ? (string) input('role') : 'staff';
        $me = user();
        if ($id) {
            $u = Db::one('SELECT * FROM users WHERE id = ?', [$id]);
            if (!$u) {
                abort(404);
            }
            if ((int) $u['id'] === (int) $me['id'] && $role !== 'owner') {
                self::back('team', 'You can\'t take away your own owner role. Another owner can.');
            }
            $row = ['role' => $role];
            if (input('active') !== '') {
                if ((int) $u['id'] === (int) $me['id']) {
                    self::back('team', 'You can\'t switch off your own account.');
                }
                $row['disabled_at'] = input_bool('active') ? null : now();
            }
            if ($u['role'] === 'owner' && ($role !== 'owner' || !empty($row['disabled_at'])) && (int) Db::value("SELECT COUNT(*) FROM users WHERE role = 'owner' AND disabled_at IS NULL") < 2) {
                self::back('team', 'There must always be an owner.');
            }
            Db::update('users', $row, 'id = ?', [$u['id']]);
            Core::activity('team.updated', 'user:' . $u['id'], $row);
            if (wants_json()) {
                json_out(['message' => $u['name'] . ' is saved.']);
            }
            flash('ok', $u['name'] . ' is saved.');
            redirect(studio_url('settings/team'));
        }
        $name = mb_substr(trim((string) input('name')), 0, 120);
        $email = strtolower(trim((string) input('email')));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::back('team', 'Enter their name and a valid email.');
        }
        if (Db::value('SELECT id FROM users WHERE email = ?', [$email])) {
            self::back('team', $email . ' already has an account.');
        }
        $pass = token(9);
        $uid = Db::insert('users', ['name' => $name, 'email' => $email, 'password' => password_hash($pass, PASSWORD_DEFAULT), 'role' => $role, 'created_at' => now()]);
        Core::activity('team.added', 'user:' . $uid, ['role' => $role]);
        session_start_once();
        $_SESSION['new_member'] = ['id' => $uid, 'name' => $name, 'email' => $email, 'password' => $pass];
        redirect(studio_url('settings/team'));
    }

    public function removeMember(string $id): void
    {
        $u = Db::one('SELECT * FROM users WHERE id = ?', [(int) $id]);
        if (!$u) {
            abort(404);
        }
        if ((int) $u['id'] === (int) user()['id']) {
            self::back('team', 'You can\'t remove yourself.');
        }
        if ($u['role'] === 'owner' && (int) Db::value("SELECT COUNT(*) FROM users WHERE role = 'owner' AND disabled_at IS NULL") < 2) {
            self::back('team', 'There must always be an owner.');
        }
        Db::run('UPDATE activity SET user_id = NULL WHERE user_id = ?', [$u['id']]);
        Db::run('DELETE FROM users WHERE id = ?', [$u['id']]);
        Core::activity('team.removed', 'user:' . $u['id'], ['name' => $u['name']]);
        flash('ok', $u['name'] . ' can no longer sign in.');
        redirect(studio_url('settings/team'));
    }

    // ---- System ----------------------------------------------------------------------------------

    public function system(): void
    {
        $checks = [];
        foreach (['curl' => 'Payments, ad events and webhooks', 'openssl' => 'Encryption and secure connections', 'mbstring' => 'Text in every language',
            'zip' => 'Uploading payment methods and modules', 'gd' => 'Resizing pictures', 'intl' => 'Better web addresses from non-English names (optional)'] as $ext => $why) {
            $checks[] = [$ext, $why, extension_loaded($ext), $ext === 'intl'];
        }
        $writable = [];
        foreach (['storage/cache', 'storage/private', 'storage/logs', 'storage/tmp', 'storage/packages', 'storage/visits', 'public/media'] as $d) {
            $path = ROOT . '/' . $d;
            $writable[] = [$d, is_dir($path) ? is_writable($path) : is_writable(dirname($path))];
        }
        $jobs = Jobs::stats();
        self::page('system', [
            'version' => VENTURI_VERSION, 'php' => PHP_VERSION, 'db' => (string) Db::value('SELECT VERSION()'),
            'checks' => $checks, 'writable' => $writable, 'jobs' => $jobs,
            'failed' => \Venturi\Demo::on() ? [] : Db::all('SELECT id, type, attempts, last_error, failed_at FROM jobs WHERE failed_at IS NOT NULL ORDER BY id DESC LIMIT 20'),
            'lastRun' => (string) Db::value('SELECT MAX(done_at) FROM jobs'),
            'problems' => Packages::problems(), 'mailer' => (string) S::get('mail_mailer', 'mail'),
            'cron' => Jobs::cronLine(),
            'siteUrl' => (string) S::get('site_url', ''), 'pinned' => S::get('site_url_pinned') === '1', 'redirect' => S::get('https_redirect') === '1',
            'here' => rtrim(url(), '/'), 'workerSeen' => (int) S::get('worker_seen', '0'), 'recovery' => Packages::on('recovery'),
            // Only OpenLiteSpeed names itself here; shared LiteSpeed hosting (where nobody can change lsphp) doesn't.
            'litespeed' => stripos((string) ($_SERVER['LSWS_EDITION'] ?? getenv('LSWS_EDITION') ?: ''), 'openlitespeed') === 0,
            'forced' => defined('FORCE_HTTPS') && FORCE_HTTPS, 'appUrl' => defined('APP_URL') ? (string) APP_URL : '',
            // Cloudflare marks every request it passes on; without TRUST_PROXY, Venturi sees its address, not the buyer's.
            'cloudflare' => !empty($_SERVER['HTTP_CF_RAY']) && !trusted_proxy(),
            'activity' => \Venturi\Demo::on() ? [] : Db::all('SELECT a.action, a.subject, a.data, a.created_at, u.name AS who FROM activity a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 15'),
        ]);
    }

    /** The site's address (pinned or learnt from sign-ins), and sending http:// visitors to https://. */
    public function saveAddress(): void
    {
        $url = rtrim(trim((string) input('site_url')), '/');
        if ($url === '') {
            $url = rtrim(url(), '/');
        }
        if (!preg_match('#^https?://[a-z0-9.\-]+(:\d{1,5})?(/[A-Za-z0-9._~\-/]*)?$#i', $url)) {
            self::back('system', 'That address doesn\'t look right. Write it like https://shop.example.com');
        }
        $p = parse_url($url);
        $url = strtolower((string) $p['scheme']) . '://' . strtolower((string) $p['host']) . (isset($p['port']) ? ':' . $p['port'] : '') . rtrim((string) ($p['path'] ?? ''), '/');
        $redirect = input_bool('https_redirect');
        if ($redirect && !str_starts_with($url, 'https://')) {
            self::back('system', 'Sending visitors to https:// needs an https:// address. Add a certificate first (most hosts give one free).');
        }
        if ($redirect && S::get('https_redirect') !== '1' && !is_https()) {
            self::back('system', 'Open Studio at https:// first, so we know the certificate works, then turn this on.');
        }
        $before = [(string) S::get('site_url', ''), (string) S::get('https_redirect', '0')];
        S::many(['site_url' => $url, 'site_url_pinned' => input_bool('pinned') ? '1' : '0', 'https_redirect' => $redirect ? '1' : '0']);
        if ($before !== [$url, $redirect ? '1' : '0']) {
            // Pages carry the address in their canonical and share links; the map carries the redirect.
            foreach (Db::all('SELECT id FROM stores WHERE deleted_at IS NULL') as $s) {
                Jobs::push('publish', ['store_id' => (int) $s['id']]);
            }
            Publisher::map();
        }
        Core::activity('settings.address', '', ['url' => $url]);
        flash('ok', 'Saved. ' . ($before[0] !== $url ? 'Pages are being published again with the new address.' : ''));
        redirect(studio_url('settings/system'));
    }

    public function retryJobs(): void
    {
        $n = Db::run('UPDATE jobs SET failed_at = NULL, attempts = 0, locked_until = NULL, run_at = ? WHERE failed_at IS NOT NULL', [now()])->rowCount();
        Core::activity('jobs.retried', '', ['count' => $n]);
        flash('ok', $n ? $n . ' job' . ($n === 1 ? '' : 's') . ' will run again in a moment.' : 'Nothing to retry.');
        redirect(studio_url('settings/system'));
    }

    public function clearJobs(): void
    {
        $n = Db::run('DELETE FROM jobs WHERE failed_at IS NOT NULL')->rowCount();
        Core::activity('jobs.cleared', '', ['count' => $n]);
        flash('ok', $n ? 'Cleared ' . $n . ' failed job' . ($n === 1 ? '' : 's') . '.' : 'Nothing to clear.');
        redirect(studio_url('settings/system'));
    }

    // ---- Your account ------------------------------------------------------------------------------

    public function account(): void
    {
        studio_page('studio/settings/account', ['title' => 'Your account', 'nav' => '', 'me' => Db::one('SELECT * FROM users WHERE id = ?', [user()['id']]),
            'recent' => \Venturi\Demo::on() ? [] : Db::all('SELECT action, subject, data, created_at FROM activity WHERE user_id = ? ORDER BY id DESC LIMIT 8', [user()['id']])]);
    }

    public function saveAccount(): void
    {
        $me = Db::one('SELECT * FROM users WHERE id = ?', [user()['id']]);
        $name = mb_substr(trim((string) input('name')), 0, 120);
        $email = strtolower(trim((string) input('email')));
        $new = (string) input('new_password');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::back('account', 'Enter your name and a valid email.');
        }
        $sensitive = $email !== $me['email'] || $new !== '';
        if ($sensitive && !password_verify((string) input('current_password'), (string) $me['password'])) {
            self::back('account', 'Your current password is needed to change your email or password, and that one isn\'t right.');
        }
        if ($email !== $me['email'] && Db::value('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $me['id']])) {
            self::back('account', 'Another account uses ' . $email . '.');
        }
        $row = ['name' => $name, 'email' => $email];
        if ($new !== '') {
            if (mb_strlen($new) < 10) {
                self::back('account', 'Make the new password at least 10 characters.');
            }
            if ($new !== (string) input('new_password2')) {
                self::back('account', 'The two new passwords are different.');
            }
            $row['password'] = password_hash($new, PASSWORD_DEFAULT);
        }
        Db::update('users', $row, 'id = ?', [$me['id']]);
        if ($new !== '') {
            // A new password signs out every other device (their sessions carry the old one's stamp).
            Auth::login(Db::one('SELECT * FROM users WHERE id = ?', [$me['id']]));
        }
        Core::activity($new !== '' ? 'account.password' : 'account.updated', 'user:' . $me['id']);
        flash('ok', $new !== '' ? 'Saved. Other devices were signed out.' : 'Saved.');
        redirect(studio_url('account'));
    }

    // ---- Two-step sign-in ------------------------------------------------------------------------

    /** Set it up: a new key for the authenticator app, as a QR code and as text, and a box for the first code. */
    public function twoStep(): void
    {
        $me = Db::one('SELECT * FROM users WHERE id = ?', [user()['id']]);
        if (TwoStep::enabled($me)) {
            redirect(studio_url('account'));
        }
        session_start_once();
        $setup = $_SESSION['two_step_setup'] ?? null;
        if (!is_array($setup) || (int) ($setup['at'] ?? 0) < time() - 1800) {
            $setup = ['secret' => TwoStep::newSecret(), 'at' => time()];
            $_SESSION['two_step_setup'] = $setup;
        }
        studio_page('studio/settings/two-step', ['title' => 'Two-step sign-in', 'nav' => '', 'me' => $me, 'secret' => $setup['secret'],
            'uri' => TwoStep::uri($setup['secret'], (string) $me['email']), 'error' => null]);
    }

    public function twoStepOn(): void
    {
        $me = Db::one('SELECT * FROM users WHERE id = ?', [user()['id']]);
        session_start_once();
        $secret = (string) ($_SESSION['two_step_setup']['secret'] ?? '');
        if (TwoStep::enabled($me) || $secret === '') {
            redirect(studio_url('account'));
        }
        if (\Venturi\Throttle::tooMany('2s-setup:' . $me['id'], 10, 900)) {
            abort(429);
        }
        $step = TwoStep::match($secret, (string) input('code'));
        if ($step === null) {
            \Venturi\Throttle::hit('2s-setup:' . $me['id'], 900);
            studio_page('studio/settings/two-step', ['title' => 'Two-step sign-in', 'nav' => '', 'me' => $me, 'secret' => $secret,
                'uri' => TwoStep::uri($secret, (string) $me['email']),
                'error' => 'That code didn\'t match. Check the phone\'s time is set automatically, then type the code your app shows now.']);
        }
        $codes = TwoStep::enable((int) $me['id'], $secret, $step);
        unset($_SESSION['two_step_setup']);
        Auth::login(Db::one('SELECT * FROM users WHERE id = ?', [$me['id']])); // this session stays in; other devices sign in again
        Core::activity('account.two_step_on', 'user:' . $me['id']);
        studio_page('studio/settings/two-step-codes', ['title' => 'Your recovery codes', 'nav' => '', 'codes' => $codes, 'fresh' => true]);
    }

    public function twoStepOff(): void
    {
        $me = Db::one('SELECT * FROM users WHERE id = ?', [user()['id']]);
        if (!password_verify((string) input('current_password'), (string) $me['password'])) {
            self::back('account', 'That password isn\'t right. Two-step sign-in is still on.');
        }
        if (TwoStep::required()) {
            self::back('account', 'The owner asks everyone to use two-step sign-in, so it stays on. To move it to a new phone, turn it off and on again from the owner\'s Settings › Team.');
        }
        TwoStep::disable((int) $me['id']);
        Auth::login(Db::one('SELECT * FROM users WHERE id = ?', [$me['id']]));
        Core::activity('account.two_step_off', 'user:' . $me['id']);
        flash('ok', 'Two-step sign-in is off. Signing in takes only your password now.');
        redirect(studio_url('account'));
    }

    public function twoStepCodes(): void
    {
        $me = Db::one('SELECT * FROM users WHERE id = ?', [user()['id']]);
        if (!TwoStep::enabled($me)) {
            redirect(studio_url('account'));
        }
        if (!password_verify((string) input('current_password'), (string) $me['password'])) {
            self::back('account', 'That password isn\'t right. Your recovery codes didn\'t change.');
        }
        $codes = TwoStep::newRecoveryCodes((int) $me['id']);
        Core::activity('account.two_step_codes', 'user:' . $me['id']);
        studio_page('studio/settings/two-step-codes', ['title' => 'Your recovery codes', 'nav' => '', 'codes' => $codes, 'fresh' => false]);
    }

    /** The owner turns off a team member's two-step sign-in (a lost phone). */
    public function memberTwoStepOff(string $id): void
    {
        $u = Db::one('SELECT * FROM users WHERE id = ?', [(int) $id]);
        if (!$u || (int) $u['id'] === (int) user()['id']) {
            self::back('team', 'Turn your own off in Your account.');
        }
        TwoStep::disable((int) $u['id']);
        Core::activity('team.two_step_off', 'user:' . $u['id']);
        flash('ok', 'Two-step sign-in is off for ' . $u['name'] . '. They sign in with their password' . (TwoStep::required() ? ', then set it up again on their phone.' : '.'));
        redirect(studio_url('settings/team'));
    }

    /** Everyone must use two-step sign-in (or not). The owner must have it on first. */
    public function requireTwoStep(): void
    {
        $on = input_bool('required');
        if ($on && !TwoStep::enabled(Db::one('SELECT * FROM users WHERE id = ?', [user()['id']]))) {
            self::back('team', 'Turn on two-step sign-in for yourself first, in Your account.');
        }
        S::set('two_step_required', $on ? '1' : '0');
        Core::activity($on ? 'team.two_step_required' : 'team.two_step_optional');
        flash('ok', $on ? 'Everyone uses two-step sign-in now. Team members without it are asked to set it up the next time they open Studio.' : 'Two-step sign-in is up to each person now.');
        redirect(studio_url('settings/team'));
    }

    // ---- Helpers ---------------------------------------------------------------------------------

    private static function page(string $tab, array $data): never
    {
        studio_page('studio/settings/' . $tab, ['title' => self::TABS[$tab][0] . ' · Settings', 'nav' => 'settings', 'tab' => $tab, 'store' => current_store()] + $data);
    }

    private static function back(string $to, string $message): never
    {
        if (wants_json()) {
            json_out(['error' => 'invalid', 'message' => $message], 422);
        }
        flash('error', $message);
        redirect(studio_url($to === 'account' ? 'account' : 'settings/' . $to));
    }
}
