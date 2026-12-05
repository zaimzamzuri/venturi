<?php
/** @var array $store @var array $orders @var string $view @var string $q @var array $counts @var int $total @var int $page @var int $pages @var array $methods @var bool $asksToConfirm */
use Venturi\Controllers\Orders as C;
use Venturi\Orders as O;

$cur = $store['currency'];
$link = fn(array $over) => studio_url('orders') . '?' . http_build_query($over + array_filter(['view' => $view === 'all' ? '' : $view, 'q' => $q]));
$tz = new DateTimeZone($store['timezone'] ?: 'UTC');
$hints = [
    'all' => 'Every order that was placed: paid, to be paid on delivery or by transfer, sent, refunded and cancelled.',
    'to-pay' => 'Cash on delivery and bank transfers. Mark each one paid when the money is in.',
    'to-send' => 'Paid, or to be paid on delivery, and not sent yet.',
    'sent' => 'On their way, or delivered.',
    'unfinished' => 'Buyers who filled in the order form but didn\'t finish paying. A friendly message often brings them back.',
    'to-confirm' => 'Cash-on-delivery orders the buyer hasn\'t confirmed yet. Open one and send the WhatsApp message: the buyer taps Confirm or Cancel.',
    'returned' => 'Parcels that came back unpaid. New orders from these numbers show a warning.',
];
$any = array_sum($counts) > 0;
?>
<div class="page-head">
  <div class="t"><span class="label"><?= e($store['name']) ?></span><h1>Orders</h1></div>
  <?php if ($any): ?>
  <div class="actions">
    <form method="get" class="search-box" role="search"><?= icon('search', 'sm') ?>
      <?php if ($view !== 'all'): ?><input type="hidden" name="view" value="<?= e($view) ?>"><?php endif; ?>
      <input class="input" name="q" value="<?= e($q) ?>" placeholder="Find an order" aria-label="Find an order by number, name, phone or email" title="Number, name, phone or email"></form>
    <a class="btn" href="<?= e(studio_url('orders.csv') . '?' . http_build_query(array_filter(['view' => $view, 'q' => $q]))) ?>"><?= icon('download') ?>Spreadsheet</a>
  </div>
  <?php endif; ?>
</div>

<?php if (!$any): ?>
  <div class="card">
    <div class="empty">
      <svg class="art" viewBox="0 0 180 96" aria-hidden="true">
        <rect x="30" y="14" width="120" height="70" rx="12" fill="var(--surface)" stroke="var(--line-2)" stroke-width="1.5"/>
        <path d="M30 34h120" stroke="var(--line-2)" stroke-width="1.5"/>
        <rect x="44" y="46" width="54" height="7" rx="3.5" fill="var(--ink)" opacity=".8"/><rect x="44" y="60" width="36" height="6" rx="3" fill="var(--line-2)"/>
        <rect x="112" y="45" width="26" height="12" rx="6" fill="var(--green-wash)" stroke="var(--green)" stroke-width="1.2"/>
        <circle cx="42" cy="24" r="3" fill="var(--coral)"/><circle cx="52" cy="24" r="3" fill="var(--line-2)"/><circle cx="62" cy="24" r="3" fill="var(--line-2)"/>
      </svg>
      <h3>Your orders will land here</h3>
      <p>Put a flow live and share its first page. Every order shows up here the moment it's placed, with who bought what, how they paid and which ad brought them.</p>
      <a class="btn hot" href="<?= e(studio_url('flows')) ?>"><?= icon('flows') ?>Go to your flows</a>
    </div>
  </div>
<?php else: ?>
  <nav class="tabs" aria-label="Which orders">
    <?php foreach (C::VIEWS as $k => [$label]): if ($view !== $k && ((in_array($k, C::QUIET, true) && !$counts[$k]) || ($k === 'to-confirm' && !$asksToConfirm))) continue; ?>
      <a href="<?= e(studio_url('orders') . ($k === 'all' ? '' : '?view=' . $k)) ?>"<?= $view === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?>
        <?php if ($counts[$k] > 0): ?><span class="count<?= in_array($k, ['to-pay', 'to-send', 'to-confirm'], true) ? ' hot' : '' ?>"><?= number_format($counts[$k]) ?></span><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>
  <p class="small muted" style="margin:-8px 0 16px"><?= e($hints[$view]) ?></p>

  <div class="card">
    <?php if (!$orders): ?>
      <div class="empty compact"><p><?= $q !== '' ? 'No order matches “' . e($q) . '”.' : 'Nothing here right now.' ?></p>
        <?php if ($q !== ''): ?><a class="btn sm" href="<?= e(studio_url('orders') . ($view === 'all' ? '' : '?view=' . $view)) ?>">Show all</a><?php endif; ?></div>
    <?php else: ?>
      <div class="rows orders">
        <?php foreach ($orders as $o): [$sl, $tone] = O::STATUSES[$o['status']] ?? [$o['status'], 'plain'];
          $when = (new DateTimeImmutable($o['created_at'], new DateTimeZone('UTC')))->setTimezone($tz); ?>
          <a class="r" href="<?= e(studio_url('orders/' . $o['id'])) ?>">
            <span class="ono"><b class="num">#<?= (int) $o['number'] ?></b><span><?= time_ago($o['created_at']) ?></span></span>
            <span class="grow"><span class="title"><?= e($o['name'] ?: 'No name') ?></span><span class="sub"><?= e((string) $o['items']) ?></span></span>
            <span class="meth"><?= e($methods[$o['payment_method']] ?? $o['payment_method']) ?></span>
            <span class="st"><span class="pill <?= e($tone) ?>"><?= e($sl) ?></span>
              <?php if ($o['fulfillment'] === 'fulfilled' && $o['status'] !== 'fulfilled'): ?><span class="pill info" title="Sent"><?= icon('truck', 'sm') ?></span><?php endif; ?>
              <?php if ((int) $o['returned_before'] > 0): ?><span class="pill bad" title="This number sent <?= (int) $o['returned_before'] ?> parcel<?= (int) $o['returned_before'] === 1 ? '' : 's' ?> back before"><?= icon('alert', 'sm') ?></span><?php endif; ?></span>
            <span class="amt num"><?= e(money($o['total_minor'], $o['currency'])) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <?php if ($pages > 1): ?>
        <div class="card-foot pager">
          <span class="small muted"><?= number_format(($page - 1) * 50 + 1) ?>–<?= number_format(min($total, $page * 50)) ?> of <?= number_format($total) ?></span>
          <span class="spacer"></span>
          <?php if ($page > 1): ?><a class="btn sm" href="<?= e($link(['page' => $page - 1])) ?>"><?= icon('chevron-left', 'sm') ?>Newer</a><?php endif; ?>
          <?php if ($page < $pages): ?><a class="btn sm" href="<?= e($link(['page' => $page + 1])) ?>">Older<?= icon('chevron-right', 'sm') ?></a><?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php endif; ?>
