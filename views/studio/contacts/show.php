<?php
/** @var array $store @var array $c @var array $orders @var array $events @var array $steps @var string $wa */
use Venturi\Countries;
use Venturi\Orders as O;

$tz = new DateTimeZone($store['timezone'] ?: 'UTC');
$at = fn(string $d) => (new DateTimeImmutable($d, new DateTimeZone('UTC')))->setTimezone($tz);
$t = \Venturi\Orders::sourceNames(json_col($c['first_touch']));
$name = $c['name'] ?: ($c['email'] ?: $c['phone']);
$waText = \Venturi\Words::get($store, 'whatsapp.contact', ['name' => strtok((string) $c['name'], ' ') ?: $c['name'], 'store' => $store['name']]);

// One list: orders and what they did (lead forms), newest first.
$feed = [];
foreach ($orders as $o) {
    $feed[] = ['t' => $o['created_at'], 'order' => $o];
}
foreach ($events as $ev) {
    $d = json_col($ev['data']);
    $s = $steps[(int) ($d['step'] ?? 0)] ?? null;
    $feed[] = ['t' => $ev['created_at'], 'text' => match ($ev['kind']) {
        'optin' => 'Filled in ' . ($s ? $s['name'] . ' (' . $s['flow'] . ')' : 'a lead form'),
        default => ucfirst(str_replace(['.', '_'], ' ', $ev['kind'])),
    }, 'i' => $ev['kind'] === 'optin' ? 'optin' : 'info'];
}
usort($feed, fn($x, $y) => strcmp($y['t'], $x['t']));
?>
<div class="page-head">
  <div class="t">
    <a class="crumb" href="<?= e(studio_url('contacts')) ?>"><?= icon('arrow-left', 'sm') ?>Contacts</a>
    <h1><?= e($name) ?></h1>
    <span class="muted small">Added <?= e($at($c['created_at'])->format('j M Y')) ?><?= $c['country'] ? ' · ' . e(Countries::name($c['country'])) : '' ?></span>
  </div>
  <div class="actions">
    <?php if ($wa !== ''): ?><a class="btn wa" href="https://wa.me/<?= e($wa) ?>?text=<?= e(rawurlencode($waText)) ?>" target="_blank" rel="noopener"><?= icon('chat') ?>WhatsApp</a><?php endif; ?>
    <?php if ($c['email']): ?><a class="btn" href="mailto:<?= e($c['email']) ?>"><?= icon('mail') ?>Email</a><?php endif; ?>
  </div>
</div>

<div class="kpis three">
  <div class="kpi"><span class="label">Spent</span><span class="v num"><?= e(money($c['total_minor'], $store['currency'])) ?></span></div>
  <div class="kpi"><span class="label">Orders</span><span class="v num"><?= (int) $c['orders_count'] ?></span></div>
  <div class="kpi"><span class="label">Last order</span><span class="v"><?= $c['last_order_at'] ? e($at($c['last_order_at'])->format('j M')) : '—' ?></span></div>
</div>

<div class="grid side-r">
  <section class="card">
    <div class="card-head"><h2 class="h3">History</h2></div>
    <?php if (!$feed): ?>
      <div class="empty compact"><p>Nothing yet.</p></div>
    <?php else: ?>
      <div class="rows">
        <?php foreach ($feed as $f): if (isset($f['order'])): $o = $f['order']; [$sl, $tone] = O::STATUSES[$o['status']] ?? [$o['status'], 'plain']; ?>
          <a class="r" href="<?= e(studio_url('orders/' . $o['id'])) ?>"><span class="thumb"><?= icon('orders', 'sm') ?></span>
            <span class="grow"><span class="title">Order #<?= (int) $o['number'] ?></span><span class="sub"><?= e($at($o['created_at'])->format('j M Y, H:i')) ?></span></span>
            <span class="pill <?= e($tone) ?>"><?= e($sl) ?></span><span class="num"><?= e(money($o['total_minor'], $o['currency'])) ?></span></a>
        <?php else: ?>
          <div class="r"><span class="thumb"><?= icon($f['i'], 'sm') ?></span><span class="grow"><span class="title"><?= e($f['text']) ?></span><span class="sub"><?= e($at($f['t'])->format('j M Y, H:i')) ?></span></span></div>
        <?php endif; endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <aside class="stack">
    <?php if (!empty($subs)): ?>
    <section class="card">
      <div class="card-head"><h2 class="h3">Subscriptions</h2></div>
      <div class="rows">
        <?php foreach ($subs as $sb): [$sl, $tone] = \Venturi\Subscriptions::STATUSES[$sb['status']] ?? [$sb['status'], 'plain']; ?>
          <a class="r" href="<?= e(studio_url('subscriptions/' . $sb['id'])) ?>"><span class="thumb"><?= icon('refresh', 'sm') ?></span>
            <span class="grow"><span class="title"><?= e($sb['name']) ?></span><span class="sub"><?= e(\Venturi\Subscriptions::label($sb)) ?> · <?= e(money((int) $sb['amount_minor'] * max(1, (int) $sb['qty']), $sb['currency'])) ?></span></span>
            <span class="pill <?= e($tone) ?>"><?= e($sl) ?></span></a>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>
    <form class="card" method="post" action="<?= e(studio_url('contacts/' . $c['id'])) ?>" data-fetch>
      <?= csrf_field() ?>
      <div class="card-head"><h2 class="h3">Details</h2><button class="btn sm" type="submit">Save</button></div>
      <div class="card-body stack tight">
        <div class="field"><label for="c-name">Name</label><input class="input" id="c-name" name="name" value="<?= e($c['name']) ?>" maxlength="160"></div>
        <div class="field"><label for="c-email">Email</label><input class="input" id="c-email" type="email" name="email" value="<?= e((string) $c['email']) ?>"></div>
        <div class="field"><label for="c-phone">Phone</label><input class="input" id="c-phone" type="tel" name="phone" value="<?= e($c['phone']) ?>"></div>
        <div class="field"><label for="c-tags">Tags</label><input class="input" id="c-tags" name="tags" value="<?= e(str_replace(',', ', ', (string) $c['tags'])) ?>" placeholder="vip, reseller">
          <span class="help">Separate with commas. Lead forms and modules add tags too.</span></div>
        <div class="field"><label for="c-notes">Notes</label><textarea class="textarea" id="c-notes" name="notes" rows="3" placeholder="Only your team sees this"><?= e((string) $c['notes']) ?></textarea></div>
      </div>
    </form>

    <section class="card">
      <div class="card-head"><h2 class="h3">First came from</h2></div>
      <div class="card-body">
        <?php $src = array_filter(['Source' => $t['utm_source'] ?? '', 'Medium' => $t['utm_medium'] ?? '', 'Campaign' => $t['utm_campaign'] ?? '', 'Campaign ID' => $t['utm_id'] ?? '', 'Ad' => $t['utm_content'] ?? ''], fn($v) => $v !== ''); ?>
        <?php if (!$src): ?><p class="muted small">No ad or campaign link on their first visit.</p>
        <?php else: ?><dl class="kv"><?php foreach ($src as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd><?php endforeach; ?></dl><?php endif; ?>
      </div>
    </section>
  </aside>
</div>
