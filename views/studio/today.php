<?php
/** @var array $store @var int $range @var array $summary @var array $days @var array $flows @var array $flowStats
 *  @var array $flowSteps @var array $orders @var ?array $setup @var bool $hasOrders */
use Venturi\Stats;

$cur = $store['currency'];
$u = user();
$tz = new DateTimeZone($store['timezone'] ?: 'UTC');
$hour = (int) (new DateTimeImmutable('now', $tz))->format('G');
$hello = $hour < 5 ? 'Up late' : ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'));
$first = explode(' ', trim($u['name'] ?? ''))[0];
$label = [1 => 'today', 7 => 'the last 7 days', 30 => 'the last 30 days'][$range];
$vs = [1 => 'this time yesterday', 7 => 'the 7 days before', 30 => 'the 30 days before'][$range];
$now = $summary['now'];
$before = $summary['before'];
$delta = function ($a, $b) use ($vs) {
    $c = Stats::change($a, $b);
    if ($c === null) {
        return '<span class="faint">nothing to compare yet</span>';
    }
    $cls = $c >= 0 ? 'up' : 'down';
    return '<span class="' . $cls . '">' . ($c >= 0 ? '▲ ' : '▼ ') . e(number_format(abs($c) * 100, abs($c) < 0.1 ? 1 : 0)) . '%</span> vs ' . e($vs);
};
$statusPill = array_map(fn($s) => [$s[1], $s[0]], \Venturi\Orders::STATUSES);
$maxDay = max(1, ...array_column($days, 'sales'));
$anySales = array_sum(array_column($days, 'sales')) > 0;
?>
<div class="page-head">
  <div class="t">
    <span class="label"><?= e((new DateTimeImmutable('now', $tz))->format('l, j F')) ?></span>
    <h1><?= e($hello . ($first ? ", $first" : '')) ?></h1>
  </div>
  <div class="actions">
    <div class="seg" role="group" aria-label="Period">
      <?php foreach ([1 => 'Today', 7 => '7 days', 30 => '30 days'] as $r => $t): ?>
        <a href="<?= e(studio_url('?range=' . $r)) ?>"<?= $range === $r ? ' aria-current="page"' : '' ?>><?= $t ?></a>
      <?php endforeach; ?>
    </div>
    <a class="btn hot" href="<?= e(studio_url('flows#new')) ?>"><?= icon('plus') ?>New flow</a>
  </div>
</div>

<?php if (!empty($mailTrouble)): ?>
<?= render('studio/_mail_trouble', ['trouble' => $mailTrouble]) ?>
<?php endif; ?>

<?php if ($setup): ?>
<section class="card setup-card" aria-labelledby="setup-h">
  <div class="card-head">
    <div><h2 id="setup-h">Get your first sale</h2><p class="sub"><?= (int) $setup['done'] ?> of <?= count($setup['steps']) ?> done. Each step takes a minute or two.</p></div>
    <form method="post" action="<?= e(studio_url('setup/dismiss')) ?>" data-fetch data-remove=".setup-card"><?= csrf_field() ?><button class="btn ghost sm" type="submit">Hide</button></form>
  </div>
  <div class="setup">
    <?php foreach ($setup['steps'] as $i => [$t, $s, $href, $done]): ?>
      <a href="<?= e(url($href)) ?>" class="<?= $done ? 'done' : '' ?>">
        <span class="n"><?= $done ? icon('check', 'sm') : $i + 1 ?></span>
        <b><?= e($t) ?></b><span><?= e($s) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="kpis" aria-label="Numbers for <?= e($label) ?>">
  <div class="kpi"><span class="label">Sales</span><span class="v"><?= e(money($now['sales'], $cur)) ?></span><span class="d"><?= $delta($now['sales'], $before['sales']) ?></span></div>
  <div class="kpi"><span class="label">Orders</span><span class="v"><?= number_format($now['orders']) ?></span><span class="d"><?= $delta($now['orders'], $before['orders']) ?></span></div>
  <div class="kpi"><span class="label">Visitors</span><span class="v"><?= e(Stats::short($now['visitors'])) ?></span><span class="d"><?= $before['visitors'] === null ? '<span class="faint">' . e(Stats::short((int) ($before['visitors_day'] ?? 0))) . ' yesterday, all day</span>' : $delta($now['visitors'], $before['visitors']) ?></span></div>
  <div class="kpi"><span class="label">Conversion</span><span class="v"><?= $now['conversion'] === null ? '—' : e(number_format($now['conversion'] * 100, 1)) . '%' ?></span>
    <span class="d"><?= $now['conversion'] === null ? '<span class="faint">needs visitors first</span>' : 'orders per visitor' ?></span></div>
</section>

<div class="grid side-r">
  <section class="card" aria-labelledby="sales-h">
    <div class="card-head"><div><h2 id="sales-h">Sales, last 14 days</h2><p class="sub">Paid orders and orders placed with cash on delivery or bank transfer.</p></div></div>
    <div class="card-body">
      <?php if (!$anySales): ?>
        <div class="chart-empty"><?= icon('chart', 'lg') ?><p>Your first sale will show up here.</p></div>
      <?php else: ?>
        <div class="bars" role="img" aria-label="Sales per day for the last 14 days">
          <?php foreach ($days as $d => $v): $hgt = $v['sales'] > 0 ? max(3, round($v['sales'] / $maxDay * 100, 1)) : 0; $dt = new DateTimeImmutable($d); ?>
            <div class="bar<?= $d === array_key_last($days) ? ' today' : '' ?>" tabindex="0" data-tip="<?= e($dt->format('D j M') . ' · ' . money($v['sales'], $cur) . ' · ' . $v['orders'] . ' order' . ($v['orders'] === 1 ? '' : 's')) ?>">
              <i style="--h:<?= $hgt / 100 ?>"></i><span><?= e($dt->format('j')) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <table class="sr"><caption>Sales per day</caption><?php foreach ($days as $d => $v): ?><tr><th><?= e($d) ?></th><td><?= e(money($v['sales'], $cur)) ?></td><td><?= (int) $v['orders'] ?> orders</td></tr><?php endforeach; ?></table>
      <?php endif; ?>
    </div>
  </section>

  <section class="card flows-card" aria-labelledby="flows-h">
    <div class="card-head"><div><h2 id="flows-h">Your flows</h2><p class="sub">Visitors at each step, <?= e($label) ?>.</p></div><a class="btn ghost sm" href="<?= e(studio_url('flows')) ?>">All</a></div>
    <?php if (!$flows): ?>
      <div class="empty compact">
        <?= render('partials/stream', ['counts' => [0, 0, 0, 0], 'w' => 300, 'h' => 70]) ?>
        <p>A flow is your pages in order: landing, checkout, upsell, thank you.</p>
        <a class="btn primary sm" href="<?= e(studio_url('flows#new')) ?>"><?= icon('plus', 'sm') ?>Build one from a template</a>
      </div>
    <?php else: ?>
      <div class="rows">
        <?php foreach ($flows as $f):
          $steps = $flowSteps[$f['id']] ?? [];
          $counts = array_map(fn($s) => (int) ($flowStats[$f['id']][$s['id']]['uniques'] ?? 0), $steps);
          $conv = (int) ($flowSales[$f['id']] ?? 0); ?>
          <a class="r flow-row" href="<?= e(studio_url('flows/' . $f['id'])) ?>">
            <div class="mini"><?= render('partials/stream', ['counts' => $counts ?: [0, 0], 'w' => 160, 'h' => 44]) ?></div>
            <div class="grow"><div class="title"><?= e($f['name']) ?></div>
              <div class="sub"><?= $f['status'] === 'live' ? '<span class="pill ok">Live</span>' : ($f['status'] === 'paused' ? '<span class="pill warn">Paused</span>' : '<span class="pill plain">Draft</span>') ?>
                <span><?= (int) $f['steps'] ?> step<?= (int) $f['steps'] === 1 ? '' : 's' ?></span></div></div>
            <div class="nums"><b><?= e(Stats::short($counts[0] ?? 0)) ?></b><span>visitors</span></div>
            <div class="nums"><b><?= number_format($conv) ?></b><span>sales</span></div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<?= $cards ?? '' /* modules' cards (studio.today), each a <section class="card"> */ ?>

<section class="card" aria-labelledby="orders-h">
  <div class="card-head"><div><h2 id="orders-h">Latest orders</h2></div><a class="btn ghost sm" href="<?= e(studio_url('orders')) ?>">All orders</a></div>
  <?php if (!$orders): ?>
    <div class="empty compact"><p class="muted"><?= $hasOrders ? 'No placed orders yet: buyers are still at the payment page.' : 'No orders yet. Once a flow is live, they arrive here as they happen.' ?></p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="t stackable">
      <thead><tr><th>Order</th><th>Buyer</th><th>Status</th><th class="r">Total</th><th class="r">When</th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): [$pc, $pt] = $statusPill[$o['status']] ?? ['plain', ucfirst($o['status'])]; ?>
        <tr class="link" data-href="<?= e(studio_url('orders/' . $o['id'])) ?>">
          <td data-label="Order" class="strong"><a href="<?= e(studio_url('orders/' . $o['id'])) ?>">#<?= (int) $o['number'] ?></a></td>
          <td data-label="Buyer"><div class="cell-main"><span><?= e($o['name'] ?: '—') ?></span><span class="sub"><?= e($o['email'] ?: $o['phone']) ?></span></div></td>
          <td data-label="Status"><span class="pill <?= $pc ?>"><?= e($pt) ?></span></td>
          <td data-label="Total" class="r num strong"><?= e(money($o['total_minor'], $o['currency'])) ?></td>
          <td data-label="When" class="r muted"><?= time_ago($o['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
