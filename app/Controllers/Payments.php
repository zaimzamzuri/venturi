<?php
// Studio > Payments: the ways buyers can pay. Turn one on, paste its keys, upload your own as a
// zip, or have an AI write one from the blueprint.

declare(strict_types=1);

namespace Venturi\Controllers;

use Venturi\Core;
use Venturi\PackageForm;
use Venturi\Packages;

final class Payments
{
    public function index(): void
    {
        $store = current_store();
        $list = [];
        foreach (Packages::ofType('payment') as $id => $p) {
            $g = Packages::gateway($id);
            $p['ready'] = $g ? $g->ready() : 'It could not be loaded.';
            $p['test'] = $g && !$p['offline'] && $g->isTest();
            $p['fits'] = !$p['currencies'] || in_array($store['currency'], $p['currencies'], true);
            $p['icon'] = Packages::iconSvg($p);
            $list[$id] = $p;
        }
        // On first, then those that fit this store's currency, then the rest; by name inside each.
        uasort($list, fn($a, $b) => [$b['enabled'], $b['fits'], $a['id'] === 'test-pay', $a['name']] <=> [$a['enabled'], $a['fits'], $b['id'] === 'test-pay', $b['name']]);
        studio_page('studio/payments/index', ['title' => 'Payments', 'nav' => 'payments', 'store' => $store, 'list' => $list,
            'problems' => array_filter(Packages::problems(), fn($k) => isset($list[$k]) || !Packages::get($k), ARRAY_FILTER_USE_KEY)]);
    }

    public function show(string $pkg): void
    {
        $store = current_store();
        [$p, $g] = self::load($pkg);
        $saved = Packages::settings($p['id']);
        studio_page('studio/payments/show', ['title' => $p['name'], 'nav' => 'payments', 'store' => $store, 'p' => $p, 'g' => $g,
            'fields' => PackageForm::fields($p, $g), 'saved' => $saved, 'wording' => PackageForm::wording($p, $store),
            'ready' => $g->ready(), 'note' => (string) ($saved['_note'] ?? ''), 'here' => $g->can('on_page') ? \Venturi\Publisher::onPage(['gateway' => $g] + $p, $store) !== null : null, 'icon' => Packages::iconSvg($p), 'readme' => is_file($p['dir'] . '/README.md') ? (string) file_get_contents($p['dir'] . '/README.md') : '',
            'notify' => \Venturi\Publisher::origin($store) . site_path('_v/pay/' . $p['id'] . '/notify'),
            'returnTo' => \Venturi\Publisher::origin($store) . site_path('_v/pay/' . $p['id'] . '/return')]);
    }

    public function save(string $pkg): void
    {
        [$p, $g] = self::load($pkg);
        PackageForm::save($p, $g, $_POST);
        Packages::forget();
        $g = Packages::gateway($p['id']);
        $ready = $g ? $g->ready() : null;
        // Choices that live on the service's side go there now (Stripe: Apple Pay and Google Pay).
        $note = $g && $ready === null ? Packages::afterSave($p, $g) : null;
        PackageForm::republish();
        Core::activity('payment.settings', 'package:' . $p['id']);
        if ($ready !== null) {
            flash('error', 'Saved, but it isn\'t ready: ' . $ready);
        } elseif ($note !== null) {
            flash('error', 'Saved, but there is something to look at. It\'s at the top of this page.');
        } else {
            flash('ok', 'Saved.' . (Packages::get($p['id'])['enabled'] ? '' : ' Turn it on to offer it at checkout.'));
        }
        redirect(studio_url('payments/' . $p['id']));
    }

    /** "Make one with AI": the blueprint and a prompt, ready to paste into any AI assistant. */
    public function ai(): void
    {
        $store = current_store();
        $service = mb_substr(trim((string) input('service')), 0, 60);
        $docs = mb_substr(trim((string) input('docs')), 0, 300);
        studio_page('studio/payments/ai', ['title' => 'Make a payment method with AI', 'nav' => 'payments', 'store' => $store,
            'service' => $service, 'docs' => $docs, 'prompt' => $service !== '' ? self::prompt($service, $docs, $store) : '']);
    }

    /** The blueprint as a Markdown file, with the current base class in it. */
    public function blueprint(): void
    {
        header('Content-Type: text/markdown; charset=utf-8');
        header('Content-Disposition: attachment; filename="VENTURI_PAYMENT_BLUEPRINT.md"');
        header('Cache-Control: no-store');
        echo self::blueprintText();
        exit;
    }

    public static function blueprintText(): string
    {
        $md = (string) file_get_contents(ROOT . '/docs/PAYMENT_PACKAGE_BLUEPRINT.md');
        $src = (string) file_get_contents(ROOT . '/app/PaymentGateway.php');
        $base = preg_match('#// BLUEPRINT:BEGIN\n(.*?)// BLUEPRINT:END#s', $src, $m) ? trim($m[1]) : '';
        $base = "namespace Venturi;\n\n" . $base;
        return (string) preg_replace_callback('#<!-- BASE_CLASS -->.*?<!-- /BASE_CLASS -->#s',
            fn() => "```php\n" . $base . "\n```", $md);
    }

    private static function prompt(string $service, string $docs, array $store): string
    {
        $id = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($service)), '-') ?: 'my-pay';
        if (!preg_match('/^[a-z]/', $id)) {
            $id = 'pay-' . $id;
        }
        $id = substr($id, 0, 39);
        return "Build a payment method package for Venturi (an open-source funnel and checkout in plain PHP 8.3) that takes payments through {$service}.\n\n"
            . "Follow the blueprint below exactly. Use the id \"{$id}\" (folder {$id}/, namespace " . Packages::ns($id) . ").\n"
            . ($docs !== '' ? "Read {$service}'s API documentation here and use only what it says: {$docs}\n" : "Use {$service}'s official API documentation; if you are not sure about an endpoint, field or signature scheme, say so instead of guessing.\n")
            . "The store sells in {$store['currency']} from " . \Venturi\Countries::name($store['country']) . ".\n\n"
            . "What I need back:\n"
            . "1. The complete files: venturi.json, gateway.php, icon.svg (and form.js, see 5) and a short README.md telling me where to find each key in {$service}'s dashboard and which webhook address to add.\n"
            . "2. Use the sandbox when test mode is on.\n"
            . "3. In confirm(), say 'paid' only after checking a signature or asking {$service}'s API.\n"
            . "4. If {$service} can charge a saved card or token again without the buyer, add \"one_click\" and chargeSaved(); if it can refund through the API, add \"refund\" and refund().\n"
            . "5. If {$service} has its own card form for shops' pages (fields in {$service}'s frame), add \"on_page\", onPage() and form.js as section 7 shows, and keep {$service}'s page working too. If it doesn't, leave section 7 out.\n"
            . "6. Tell me how to zip it.\n\n"
            . "----- BLUEPRINT -----\n\n" . self::blueprintText();
    }

    /** [manifest row, gateway object] or a 404. */
    private static function load(string $pkg): array
    {
        $p = Packages::get($pkg);
        if (!$p || $p['type'] !== 'payment') {
            abort(404, 'No such payment method');
        }
        $g = Packages::gateway($pkg);
        if (!$g) {
            abort(500, $p['name'] . ' could not be loaded', (string) (Packages::problems()[$pkg] ?? ''));
        }
        return [$p, $g];
    }
}
