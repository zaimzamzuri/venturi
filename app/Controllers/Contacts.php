<?php
// Studio > Contacts: everyone who bought or left their details, with tags, notes and what they did.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Countries;
use Venturi\Db;

final class Contacts
{
    private const PER_PAGE = 50;

    public function index(): void
    {
        $store = current_store();
        [$where, $params, $q, $tag, $who] = self::filter($store);
        $page = max(1, input_int('page', 1));
        $total = (int) Db::value("SELECT COUNT(*) FROM customers c WHERE $where", $params);
        $contacts = Db::all("SELECT c.* FROM customers c WHERE $where ORDER BY COALESCE(c.last_order_at, c.created_at) DESC, c.id DESC LIMIT "
            . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $params);
        $tags = [];
        foreach (Db::all("SELECT tags FROM customers WHERE store_id = ? AND tags IS NOT NULL AND tags <> ''", [$store['id']]) as $r) {
            foreach (explode(',', $r['tags']) as $t) {
                $tags[$t] = ($tags[$t] ?? 0) + 1;
            }
        }
        arsort($tags);
        $counts = [
            'all' => (int) Db::value('SELECT COUNT(*) FROM customers WHERE store_id = ?', [$store['id']]),
            'buyers' => (int) Db::value('SELECT COUNT(*) FROM customers WHERE store_id = ? AND orders_count > 0', [$store['id']]),
            'leads' => (int) Db::value('SELECT COUNT(*) FROM customers WHERE store_id = ? AND orders_count = 0', [$store['id']]),
        ];
        studio_page('studio/contacts/index', ['title' => 'Contacts', 'nav' => 'contacts', 'store' => $store, 'contacts' => $contacts, 'q' => $q, 'tag' => $tag,
            'who' => $who, 'tags' => array_slice($tags, 0, 30, true), 'counts' => $counts, 'total' => $total, 'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PER_PAGE))]);
    }

    public function csv(): void
    {
        $store = current_store();
        [$where, $params, , , $who] = self::filter($store);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $store['slug'] . '-contacts-' . $who . '-' . gmdate('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Name', 'Email', 'Phone', 'WhatsApp', 'Country', 'Tags', 'Orders', 'Spent', 'Currency', 'Added', 'Last order', 'Source', 'Campaign', 'Notes'], ',', '"', '');
        $st = Db::pdo()->prepare("SELECT c.* FROM customers c WHERE $where ORDER BY c.id");
        $st->execute($params);
        while ($c = $st->fetch(\PDO::FETCH_ASSOC)) {
            $t = \Venturi\Orders::sourceNames(json_col($c['first_touch']));
            $line = [$c['name'], (string) $c['email'], $c['phone'], Countries::intl($c['phone'], $c['country'] ?: $store['country']), $c['country'], (string) $c['tags'],
                $c['orders_count'], \Venturi\Money::major((int) $c['total_minor'], $store['currency']), $store['currency'], substr($c['created_at'], 0, 10),
                substr((string) $c['last_order_at'], 0, 10), $t['utm_source'] ?? '', $t['utm_campaign'] ?? '', (string) $c['notes']];
            fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v, $line), ',', '"', '');
        }
        fclose($out);
        exit;
    }

    public function show(string $id): void
    {
        $store = current_store();
        $c = self::find((int) $id);
        $orders = Db::all('SELECT id, number, status, total_minor, currency, created_at, fulfillment FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 50', [$c['id']]);
        $events = Db::all('SELECT * FROM contact_events WHERE customer_id = ? ORDER BY id DESC LIMIT 100', [$c['id']]);
        $steps = [];
        foreach (Db::all('SELECT s.id, s.name, f.name flow FROM steps s JOIN flows f ON f.id = s.flow_id WHERE s.store_id = ?', [$store['id']]) as $s) {
            $steps[(int) $s['id']] = $s;
        }
        studio_page('studio/contacts/show', ['title' => $c['name'] ?: ($c['email'] ?: 'Contact'), 'nav' => 'contacts', 'store' => $store, 'c' => $c, 'subs' => Db::all('SELECT * FROM subscriptions WHERE customer_id = ? ORDER BY id DESC', [$c['id']]),
            'orders' => $orders, 'events' => $events, 'steps' => $steps, 'wa' => Countries::intl($c['phone'], $c['country'] ?: $store['country'])]);
    }

    public function update(string $id): void
    {
        $c = self::find((int) $id);
        $tags = [];
        foreach (explode(',', (string) input('tags')) as $t) {
            $t = mb_substr(trim((string) preg_replace('/[,\s]+/', '-', mb_strtolower(trim($t)))), 0, 40);
            if ($t !== '' && !in_array($t, $tags, true)) {
                $tags[] = $t;
            }
        }
        $email = strtolower(trim((string) input('email')));
        $set = ['name' => mb_substr(trim((string) input('name')), 0, 160), 'phone' => \Venturi\Orders::phone((string) input('phone')),
            'tags' => $tags ? implode(',', $tags) : null, 'notes' => trim((string) input('notes')) !== '' ? mb_substr(trim((string) input('notes')), 0, 5000) : null,
            'updated_at' => now()];
        if ($email === '') {
            $set['email'] = null;
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if (Db::value('SELECT id FROM customers WHERE store_id = ? AND email = ? AND id <> ?', [$c['store_id'], $email, $c['id']])) {
                self::done($c, 'error', 'Another contact already has ' . $email . '.');
            }
            $set['email'] = $email;
        } else {
            self::done($c, 'error', 'That email address doesn\'t look right.');
        }
        Db::update('customers', $set, 'id = ?', [$c['id']]);
        self::done($c, 'ok', 'Saved.');
    }

    // ---- Helpers ------------------------------------------------------------------------------

    private static function filter(array $store): array
    {
        $q = trim((string) input('q'));
        $tag = trim((string) input('tag'));
        $who = in_array(input('who'), ['buyers', 'leads'], true) ? (string) input('who') : 'all';
        $where = 'c.store_id = ?';
        $params = [$store['id']];
        if ($who === 'buyers') {
            $where .= ' AND c.orders_count > 0';
        } elseif ($who === 'leads') {
            $where .= ' AND c.orders_count = 0';
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where .= ' AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if ($tag !== '') {
            $where .= ' AND FIND_IN_SET(?, c.tags)';
            $params[] = $tag;
        }
        return [$where, $params, $q, $tag, $who];
    }

    private static function find(int $id): array
    {
        $c = $id > 0 ? Db::one('SELECT * FROM customers WHERE id = ? AND store_id = ?', [$id, store_id()]) : null;
        if (!$c) {
            abort(404, 'Contact not found', 'They may belong to another store: switch stores at the top left.');
        }
        return $c;
    }

    private static function done(array $c, string $type, string $message): never
    {
        if (wants_json()) {
            json_out(['message' => $message], $type === 'ok' ? 200 : 422);
        }
        flash($type, $message);
        redirect(studio_url('contacts/' . $c['id']));
    }
}
