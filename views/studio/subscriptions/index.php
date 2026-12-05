<?php
/** @var array $store @var array $rows @var string $show @var string $q @var array $counts @var array $stats @var int $total @var int $page @var int $pages @var bool $hasRepeat */
use Venturi\Controllers\Subscriptions as C;
use Venturi\Subscriptions as Subs;

$keep = fn(array $over) => studio_url('subscriptions') . '?' . http_build_query(array_filter($over + ['show' => $show === 'live' ? '' : $show, 'q' => $q], fn($v) => $v !== '' && $v !== null));
$tz = new DateTimeZone($store['timezone'] ?: 'UTC');
$day = fn(?string $d) => $d ? (new DateTimeImmutable($d, new DateTimeZone('UTC')))->setTimezone($tz)->format('j M Y') : '';
$mrr = $stats['mrr'];
?>
<div class="page-head">
  <div class="t"><span class="label"><?= e($store['name']) ?></span><h1>Subscriptions</h1></div>
  <?php if ($counts['all']): ?>
  <div class="actions">
    <form method="get" class="search-box" role="search"><?= icon('search', 'sm') ?>
      <?php if ($show !== 'live'): ?><input type="hidden" name="show" value="<?= e($show) ?>"><?php endif; ?>
      <input class="input" name="q" value="<?= e($q) ?>" placeholder="Find a buyer or product" aria-label="Find a subscription by buyer or product"></form>
  </div>
  <?php endif; ?>
</div>

<?php if (!$counts['all']): ?>
  <div class="card">
    <div class="empty">
      <svg class="art" viewBox="0 0 180 96" aria-hidden="true">
        <path d="M58 48a32 32 0 0 1 56-21" fill="none" stroke="var(--blue)" stroke-width="1.6" stroke-linecap="round"/><path d="M114 14v13h-13" fill="none" stroke="var(--blue)" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M122 48a32 32 0 0 1-56 21" fill="none" stroke="var(--coral)" stroke-width="1.6" stroke-linecap="round"/><path d="M66 82V69h13" fill="none" stroke="var(--coral)" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
        <circle cx="90" cy="48" r="11" fill="var(--blue-wash)" stroke="var(--blue)" stroke-width="1.5"/>
      </svg>
      <h3>Sales that come back every month</h3>
      <p>Memberships, courses paid monthly, payment plans, subscription boxes. Open a product, choose <b>Again and again</b> under How it's paid, and sell it on any order form. Cards are charged on the day; FPX, e-wallets and bank transfers get a link to pay by email.</p>
      <?php if (!$hasRepeat): ?><a class="btn primary" href="<?= e(studio_url('products')) ?>"><?= icon('products') ?>Products</a><?php endif; ?>
    </div>
  </div>
<?php else: ?>
  <section class="kpis" aria-label="Subscriptions now">
    <div class="kpi"><span class="label">Every month</span><span class="v num"><?= $mrr ? e(implode(' + ', array_map(fn($c, $v) => money($v, $c), array_keys($mrr), $mrr))) : '—' ?></span><span class="d">Running ones, on average</span></div>
    <div class="kpi"><span class="label">Running</span><span class="v num"><?= number_format($stats['live']) ?></span><span class="d"><?= $stats['trial'] ? number_format($stats['trial']) . ' on free days' : '&nbsp;' ?></span></div>
    <div class="kpi"><span class="label">Payment late</span><span class="v num"><?= number_format($stats['late']) ?></span><span class="d">Reminded, still open</span></div>
    <div class="kpi"><span class="label">Last 30 days</span><span class="v num">+<?= number_format($stats['started']) ?> <span class="faint">/</span> −<?= number_format($stats['churned']) ?></span><span class="d">Started / ended</span></div>
  </section>

  <nav class="tabs" aria-label="Show">
    <?php foreach (C::FILTERS as $k => $label): ?>
      <a href="<?= e(studio_url('subscriptions') . ($k === 'live' ? '' : '?show=' . $k)) ?>"<?= $show === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?>
        <?php if ($counts[$k] > 0): ?><span class="count"><?= number_format($counts[$k]) ?></span><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>

  <div class="card">
    <?php if (!$rows): ?>
      <div class="empty compact"><p>None here<?= $q !== '' ? ' for “' . e($q) . '”' : '' ?>.</p><a class="btn sm" href="<?= e(studio_url('subscriptions?show=all')) ?>">Show all</a></div>
    <?php else: ?>
      <div class="rows">
        <?php foreach ($rows as $s): [$sl, $tone] = Subs::STATUSES[$s['status']] ?? [$s['status'], 'plain']; $live = in_array($s['status'], Subs::LIVE, true); ?>
          <a class="r" href="<?= e(studio_url('subscriptions/' . $s['id'])) ?>">
            <span class="thumb"><?= icon('refresh', 'sm') ?></span>
            <span class="grow"><span class="title"><?= e($s['buyer'] ?: (string) $s['email']) ?> · <?= e($s['name']) ?></span>
              <span class="sub"><?= e(Subs::label($s)) ?><?= (int) $s['payments_total'] > 0 ? ' · paid ' . (int) $s['payments_made'] . ' of ' . (int) $s['payments_total'] : '' ?>
                <?php if ($live && $s['cancel_at']): ?> · ends <?= e($day($s['cancel_at'])) ?><?php elseif ($live): ?> · next <?= e($day($s['period_end'])) ?><?php elseif ($s['ended_at']): ?> · ended <?= e($day($s['ended_at'])) ?><?php endif; ?></span></span>
            <span class="pill <?= e($tone) ?>"><?= e($live && $s['cancel_at'] ? 'Cancelling' : $sl) ?></span>
            <span class="num"><?= e(money((int) $s['amount_minor'] * max(1, (int) $s['qty']), $s['currency'])) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <?php if ($pages > 1): ?>
        <div class="card-foot pager">
          <span class="small muted"><?= number_format(($page - 1) * 50 + 1) ?>–<?= number_format(min($total, $page * 50)) ?> of <?= number_format($total) ?></span>
          <span class="spacer"></span>
          <?php if ($page > 1): ?><a class="btn sm" href="<?= e($keep(['page' => $page - 1])) ?>"><?= icon('chevron-left', 'sm') ?>Back</a><?php endif; ?>
          <?php if ($page < $pages): ?><a class="btn sm" href="<?= e($keep(['page' => $page + 1])) ?>">More<?= icon('chevron-right', 'sm') ?></a><?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php endif; ?>
