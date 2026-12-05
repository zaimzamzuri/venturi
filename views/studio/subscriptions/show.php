<?php
/** @var array $store @var array $s @var ?array $c @var array $orders @var ?\Venturi\PaymentGateway $card @var int $next @var array $set @var string $link */
use Venturi\Orders as O;
use Venturi\Subscriptions as Subs;

$tz = new DateTimeZone($store['timezone'] ?: 'UTC');
$day = fn(?string $d) => $d ? (new DateTimeImmutable($d, new DateTimeZone('UTC')))->setTimezone($tz)->format('j M Y') : '—';
$when = fn(?string $d) => $d ? (new DateTimeImmutable($d, new DateTimeZone('UTC')))->setTimezone($tz)->format('j M Y, H:i') : '—';
[$sl, $tone] = Subs::STATUSES[$s['status']] ?? [$s['status'], 'plain'];
$live = in_array($s['status'], Subs::LIVE, true);
$lateUntil = gmdate('Y-m-d H:i:s', strtotime($s['period_end'] . ' UTC') + $set['grace'] * 86400);
?>
<div class="page-head">
  <div class="t">
    <a class="crumb" href="<?= e(studio_url('subscriptions')) ?>"><?= icon('arrow-left', 'sm') ?>Subscriptions</a>
    <h1><?= e($s['name']) ?></h1>
    <span class="muted small"><?= e(Subs::label($s)) ?> · started <?= e($day($s['started_at'])) ?></span>
  </div>
  <div class="actions"><span class="pill <?= e($tone) ?>"><?= e($live && $s['cancel_at'] ? 'Cancelling' : $sl) ?></span></div>
</div>

<?php if ($s['status'] === 'past_due'): ?>
  <div class="notice warn"><?= icon('alert') ?><div>The payment due <?= e($day($s['period_end'])) ?> isn't in yet<?= $s['last_error'] !== '' ? ': ' . e($s['last_error']) : '.' ?> The buyer was emailed a link to pay. Unpaid by <?= e($day($lateUntil)) ?>, it ends.</div></div>
<?php elseif ($live && $s['cancel_at']): ?>
  <div class="notice"><?= icon('info') ?><div>Cancelled<?= $s['cancelled_by'] !== '' ? ' by ' . e($s['cancelled_by'] === 'buyer' ? 'the buyer' : $s['cancelled_by']) : '' ?> on <?= e($day($s['cancelled_at'])) ?>. It ends <?= e($day($s['cancel_at'])) ?>; no more payments are taken.</div></div>
<?php endif; ?>

<div class="kpis three">
  <div class="kpi"><span class="label"><?= $live && !$s['cancel_at'] ? 'Next payment' : 'Each payment' ?></span><span class="v num"><?= e(money($next, $s['currency'])) ?></span><span class="d"><?= $live && !$s['cancel_at'] ? e($day($s['period_end'])) : '&nbsp;' ?></span></div>
  <div class="kpi"><span class="label">Payments</span><span class="v num"><?= (int) $s['payments_made'] ?><?= (int) $s['payments_total'] > 0 ? ' <span class="faint">of ' . (int) $s['payments_total'] . '</span>' : '' ?></span><span class="d">&nbsp;</span></div>
  <div class="kpi"><span class="label">Paid for until</span><span class="v"><?= e($day($s['period_end'])) ?></span><span class="d"><?= $s['status'] === 'trial' ? 'Free days' : '&nbsp;' ?></span></div>
</div>

<div class="grid side-r">
  <section class="card">
    <div class="card-head"><h2 class="h3">Orders</h2></div>
    <div class="rows">
      <?php foreach ($orders as $o): [$ol, $ot] = O::STATUSES[$o['status']] ?? [$o['status'], 'plain']; ?>
        <a class="r" href="<?= e(studio_url('orders/' . $o['id'])) ?>"><span class="thumb"><?= icon('orders', 'sm') ?></span>
          <span class="grow"><span class="title">Order #<?= (int) $o['number'] ?><?= (int) $o['id'] === (int) $s['order_id'] ? ' · first' : ' · renewal' ?></span><span class="sub"><?= e($when($o['paid_at'] ?: $o['created_at'])) ?></span></span>
          <span class="pill <?= e($ot) ?>"><?= e($ol) ?></span><span class="num"><?= e(money($o['total_minor'], $o['currency'])) ?></span></a>
      <?php endforeach; ?>
    </div>
  </section>

  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2 class="h3">Buyer</h2></div>
      <div class="card-body stack tight">
        <?php if ($c): ?><a class="row" href="<?= e(studio_url('contacts/' . $c['id'])) ?>"><?= icon('user', 'sm') ?><b><?= e($c['name'] ?: (string) $c['email']) ?></b></a>
          <span class="small muted"><?= e(implode(' · ', array_filter([(string) $c['email'], (string) $c['phone']]))) ?></span><?php endif; ?>
        <dl class="kv">
          <dt>Paid with</dt><dd><?= $card ? 'Card saved with ' . e($card->name()) . ', charged on the day' : 'A link by email' . ($set['remind'] > 0 ? ', ' . (int) $set['remind'] . ' days before' : '') ?></dd>
          <?php if ($live): ?><dt>Next step</dt><dd><?= e($when($s['next_at'])) ?></dd><?php endif; ?>
          <?php if ($s['ended_at']): ?><dt>Ended</dt><dd><?= e($day($s['ended_at'])) ?><?= $s['cancelled_by'] !== '' ? ' (' . e($s['cancelled_by'] === 'buyer' ? 'by the buyer' : $s['cancelled_by']) . ')' : '' ?></dd><?php endif; ?>
        </dl>
        <div class="field"><label for="sub-link">The buyer's page</label><div class="row tight"><input class="input mono" id="sub-link" value="<?= e($link) ?>" readonly><button class="btn sm" type="button" data-copy="<?= e($link) ?>"><?= icon('copy', 'sm') ?>Copy</button></div>
          <span class="help">Their payments, Pay now, and Cancel. It's in every email about it.</span></div>
      </div>
    </section>

    <?php if ($live): ?>
    <section class="card">
      <div class="card-head"><h2 class="h3">Change it</h2></div>
      <div class="card-body stack tight">
        <form method="post" action="<?= e(studio_url('subscriptions/' . $s['id'])) ?>"><?= csrf_field() ?>
          <button class="btn block" type="submit" name="do" value="collect"><?= icon('cash', 'sm') ?><?= $card && strtotime($s['period_end'] . ' UTC') <= time() ? 'Charge the card now' : 'Email the link to pay now' ?></button></form>
        <form method="post" action="<?= e(studio_url('subscriptions/' . $s['id'])) ?>" class="row tight"><?= csrf_field() ?><input type="hidden" name="do" value="extend">
          <input class="input num" name="days" inputmode="numeric" placeholder="7" aria-label="Free days to add" style="max-width:6em" required><button class="btn grow" type="submit"><?= icon('gift', 'sm') ?>Add free days</button></form>
        <?php if ($s['cancel_at']): ?>
          <form method="post" action="<?= e(studio_url('subscriptions/' . $s['id'])) ?>"><?= csrf_field() ?><button class="btn block" type="submit" name="do" value="resume"><?= icon('undo', 'sm') ?>Keep it going</button></form>
        <?php else: ?>
          <form method="post" action="<?= e(studio_url('subscriptions/' . $s['id'])) ?>" data-confirm="Cancel <?= e($s['name']) ?> for <?= e($day($s['period_end'])) ?>? The buyer keeps it until then; no more payments are taken." data-confirm-ok="Cancel at the end"><?= csrf_field() ?>
            <button class="btn block" type="submit" name="do" value="cancel_end">Cancel at the end of what's paid for</button></form>
        <?php endif; ?>
        <form method="post" action="<?= e(studio_url('subscriptions/' . $s['id'])) ?>" data-confirm="End <?= e($s['name']) ?> now? Members-only pages close for this buyer at once. To give money back, refund the order too." data-confirm-ok="End it now"><?= csrf_field() ?>
          <button class="btn ghost danger block" type="submit" name="do" value="cancel_now">Cancel now</button></form>
      </div>
    </section>
    <?php endif; ?>
  </aside>
</div>
