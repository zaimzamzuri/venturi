<?php
/** @var string $content */
use Venturi\Auth;
use Venturi\Db;

$u = user();
$store = current_store();
$demo = Venturi\Demo::on();
$stores = $demo && $store ? [$store] : Db::all('SELECT id, name, slug, currency FROM stores WHERE deleted_at IS NULL ORDER BY name');
$demoLeft = $demo && $store && ($until = Venturi\Demo::until($store)) ? max(1, (int) ceil(($until - time()) / 60)) : 0;
$nav = $nav ?? '';
$awaiting = $store ? (int) Db::value("SELECT COUNT(*) FROM orders WHERE store_id = ? AND status IN ('awaiting','paid') AND fulfillment = 'unfulfilled'", [$store['id']]) : 0;
$nonce = csp_nonce();
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; media-src 'self' https:; frame-src 'self' https://www.youtube-nocookie.com https://player.vimeo.com; connect-src 'self'; form-action 'self' https:; base-uri 'none'; frame-ancestors 'self'");
$items = [
    ['today', 'Today', 'studio', 'today'],
    ['flows', 'Flows', 'studio/flows', 'flows'],
    ['products', 'Products', 'studio/products', 'products'],
    ['orders', 'Orders', 'studio/orders', 'orders'],
    ['contacts', 'Contacts', 'studio/contacts', 'contacts'],
];
// Subscriptions: once the store sells something paid again and again.
if ($store && (Db::value('SELECT id FROM subscriptions WHERE store_id = ? LIMIT 1', [$store['id']])
    || Db::value("SELECT id FROM products WHERE store_id = ? AND billing = 'repeat' AND deleted_at IS NULL LIMIT 1", [$store['id']]))) {
    array_splice($items, 4, 0, [['subscriptions', 'Subscriptions', 'studio/subscriptions', 'refresh']]);
}
// Chat questions: once a page has a chat (or buyers asked it something).
// The same questions Chat questions lists (not those of deleted pages), without what the AI answered.
$chatOpen = $store ? (int) Db::value("SELECT COUNT(*) FROM chat_questions q JOIN steps s ON s.id = q.step_id WHERE q.store_id = ? AND q.status = 'open' AND q.kind <> 'ai' AND s.deleted_at IS NULL", [$store['id']]) : 0;
if ($store && ($chatOpen || Db::value("SELECT v.id FROM variants v JOIN steps s ON s.id = v.step_id WHERE s.store_id = ? AND s.deleted_at IS NULL AND v.doc LIKE '%\"t\":\"chat\"%' LIMIT 1", [$store['id']]))) {
    $items[] = ['chat', 'Chat questions', 'studio/chat', 'chat'];
}
$more = [
    ['payments', 'Payments', 'studio/payments', 'payments'],
    ['modules', 'Modules', 'studio/modules', 'modules'],
    ['settings', 'Settings', 'studio/settings', 'settings'],
];
if (!Auth::can('admin')) {
    $items = array_values(array_filter($items, fn($i) => in_array($i[0], ['orders', 'subscriptions', 'contacts'], true)));
    $more = [];
} else {
    $items = array_merge($items, studio_menu()); // modules' own pages, such as Ads
}
$initials = initials((string) ($u['name'] ?? 'V'));
?><!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<meta name="base" content="<?= e(base_path()) ?>">
<title><?= e(($title ?? 'Studio') . ' · Venturi') ?></title>
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<link rel="preload" href="<?= e(base_path() . '/assets/fonts/archivo-latin.woff2') ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('studio.css')) ?>">
<script nonce="<?= $nonce ?>">(function(){try{var t=localStorage.getItem('vt-theme');if(!t)t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';document.documentElement.dataset.theme=t;}catch(e){}})();</script>
<?= $head ?? '' ?>
</head>
<body data-page="<?= e($nav) ?>">
<div class="app">
  <aside class="side" id="side" aria-label="Main menu">
    <a class="brand" href="<?= e(studio_url()) ?>"><?= render('partials/mark') ?><span class="word">venturi</span></a>
    <?php if ($store): ?>
    <div class="store-pick">
      <button type="button" data-menu="store-menu" aria-haspopup="true" aria-expanded="false">
        <span class="dot"><?= e(mb_strtoupper(mb_substr($store['name'], 0, 1))) ?></span>
        <span class="meta"><b><?= e($store['name']) ?></b><span><?= e($store['currency']) ?> · <?= count($stores) === 1 ? '1 store' : count($stores) . ' stores' ?></span></span>
        <?= icon('updown', 'sm') ?>
      </button>
      <div class="menu hide" id="store-menu" style="left:0;right:0;top:calc(100% + 6px)">
        <div class="head">Stores</div>
        <?php foreach ($stores as $s): ?>
          <form method="post" action="<?= e(studio_url('store/switch')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
            <button type="submit" class="<?= (int) $s['id'] === (int) $store['id'] ? 'on' : '' ?>"><?= icon((int) $s['id'] === (int) $store['id'] ? 'check' : 'store', 'sm') ?><?= e($s['name']) ?><span class="faint" style="margin-left:auto;font-size:12px"><?= e($s['currency']) ?></span></button>
          </form>
        <?php endforeach; ?>
        <?php if (Auth::can('owner') && !$demo): ?>
          <div class="sep"></div>
          <a href="<?= e(studio_url('settings#stores')) ?>"><?= icon('plus', 'sm') ?>Add a store</a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
    <nav class="nav">
      <?php foreach ($items as [$key, $label, $href, $ic]): ?>
        <a href="<?= e(url($href)) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><?= e($label) ?>
          <?php if ($key === 'orders' && $awaiting > 0): ?><span class="count" title="Orders to ship or confirm"><?= $awaiting ?></span><?php endif; ?>
          <?php if ($key === 'chat' && $chatOpen > 0): ?><span class="count" title="Questions the chat couldn't answer"><?= $chatOpen ?></span><?php endif; ?></a>
      <?php endforeach; ?>
      <?php if ($more): ?><div class="sep"></div><?php endif; ?>
      <?php foreach ($more as [$key, $label, $href, $ic]): ?>
        <a href="<?= e(url($href)) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot">
      <button type="button" class="btn ghost" data-palette style="justify-content:flex-start;gap:10px;padding:0 10px">
        <?= icon('search') ?><span style="flex:1;text-align:left">Search or jump</span><span class="kbd">⌘K</span>
      </button>
      <div class="me" style="position:relative">
        <span class="avatar" aria-hidden="true"><?= e($initials ?: 'V') ?></span>
        <span class="who"><b><?= e($u['name'] ?? '') ?></b><span><?= e(Auth::ROLES[$u['role'] ?? 'admin'] ?? '') ?></span></span>
        <button type="button" class="btn ghost icon sm" data-theme-toggle aria-label="Switch light or dark"><?= icon('moon', 'sm theme-dark') ?><?= icon('sun', 'sm theme-light') ?></button>
        <button type="button" class="btn ghost icon sm" data-menu="me-menu" aria-label="Account menu" aria-haspopup="true" aria-expanded="false"><?= icon('more', 'sm') ?></button>
        <div class="menu hide" id="me-menu" style="right:0;bottom:calc(100% + 6px)">
          <a href="<?= e(studio_url('account')) ?>"><?= icon('user', 'sm') ?>Your account</a>
          <a href="https://github.com/zaimzamzuri/venturi" target="_blank" rel="noopener"><?= icon('help', 'sm') ?>Help and docs</a>
          <div class="sep"></div>
          <form method="post" action="<?= e(studio_url('logout')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('logout', 'sm') ?>Sign out</button></form>
        </div>
      </div>
    </div>
  </aside>
  <div class="scrim" data-side-close></div>
  <main class="main" id="main">
    <header class="topbar">
      <button type="button" class="btn ghost icon" data-side-open aria-label="Open the menu"><?= icon('menu') ?></button>
      <a class="brand" href="<?= e(studio_url()) ?>"><?= render('partials/mark') ?><span class="word">venturi</span></a>
      <span class="spacer"></span>
      <button type="button" class="btn ghost icon" data-palette aria-label="Search"><?= icon('search') ?></button>
    </header>
    <?php if ($demo): ?>
    <div class="demo-bar" role="note"><?= icon('sparkle', 'sm') ?>
      <span><b>Demo store<?= $demoLeft ? ', yours alone for ' . ($demoLeft === 1 ? '1 more minute' : $demoLeft . ' more minutes') : '' ?>.</b> Change anything: nobody else sees it, and it's removed after. Emails aren't sent, and payments are test payments.</span>
      <a class="btn sm" href="https://github.com/zaimzamzuri/venturi#install" target="_blank" rel="noopener">Get Venturi free</a>
    </div>
    <?php endif; ?>
    <div class="wrap<?= !empty($narrow) ? ' narrow' : '' ?>">
      <?= $content ?>
    </div>
  </main>
  <nav class="tabbar" aria-label="Quick menu">
    <?php foreach (array_slice($items, 0, 4) as [$key, $label, $href, $ic]): ?>
      <a href="<?= e(url($href)) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><?= e($label) ?></a>
    <?php endforeach; ?>
    <a href="#" data-side-open><?= icon('menu') ?>More</a>
  </nav>
</div>
<div class="toasts" id="toasts" role="status" aria-live="polite"></div>
<script type="application/json" id="flashes"><?= js_json(flashes()) ?></script>
<script src="<?= e(asset('studio.js')) ?>" defer></script>
<?= $foot ?? '' ?>
</body>
</html>
