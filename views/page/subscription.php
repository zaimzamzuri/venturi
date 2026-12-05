<?php
/**
 * One subscription, for its buyer: what it is, the next payment, how it's paid, pay now, cancel or
 * keep it, and the payments so far. Opened from its emails, receipts and the buyer's account.
 * @var array $store @var array $s @var string $action @var string $pay @var bool $canCancel @var ?\Venturi\PaymentGateway $card
 * @var int $amount @var int $grace @var array $payments @var string $done @var string $account
 */
use Venturi\Lang;
use Venturi\Subscriptions;

$t = fn(string $k) => e(Lang::t($k, $store));
$d = fn(?string $utc) => e(Subscriptions::date($utc, $store));
$live = in_array($s['status'], Subscriptions::LIVE, true);
$status = match ($s['status']) {
    'trial' => Lang::t('Free days', $store), 'active' => Lang::t('Active', $store), 'past_due' => Lang::t('Payment late', $store),
    'completed' => Lang::t('Paid off', $store), 'cancelled' => Lang::t('Cancelled', $store), default => Lang::t('Ended', $store),
};
$lateUntil = gmdate('Y-m-d H:i:s', strtotime($s['period_end'] . ' UTC') + $grace * 86400);
?><!doctype html>
<html lang="<?= e($store['locale'] ?: 'en') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $t('Your subscription') ?> · <?= e($store['name']) ?></title>
<?= render('page/_small', ['store' => $store]) ?>
</head>
<body>
<main>
  <p class="store"><?= e($store['name']) ?></p>
  <h1><?= e($s['name']) ?></h1>
  <p class="lead"><?= e(money((int) $s['amount_minor'] * max(1, (int) $s['qty']), $s['currency']) . ' ' . Subscriptions::cadence($s, $store)) ?>
    <?php if ((int) $s['payments_total'] > 0): ?> · <?= e(sprintf(Lang::t('Payment %s of %s', $store), (int) $s['payments_made'], (int) $s['payments_total'])) ?><?php endif; ?></p>

  <?php if ($done === 'cancelled' && $s['cancel_at']): ?><p class="done" role="status"><?= e(sprintf(Lang::t('Cancelled. You keep it until %s.', $store), Subscriptions::date($s['cancel_at'], $store))) ?></p><?php endif; ?>
  <?php if ($done === 'resumed'): ?><p class="done" role="status"><?= $t('Your subscription goes on as before.') ?></p><?php endif; ?>
  <?php if ($s['status'] === 'past_due'): ?><p class="alert" role="alert"><?= e(sprintf(Lang::t('The payment is late. Pay by %s to keep it.', $store), Subscriptions::date($lateUntil, $store))) ?></p><?php endif; ?>

  <div class="box">
    <div class="r head"><span><?= $t('Your subscription') ?></span><span class="pill <?= e($s['status']) ?>"><?= e($status) ?></span></div>
    <div class="r"><span><?= e(sprintf(Lang::t('Started %s', $store), Subscriptions::date($s['started_at'], $store))) ?></span><span></span></div>
    <?php if ($live && $s['cancel_at']): ?>
      <div class="r"><span><?= e(sprintf(Lang::t('Ends on %s', $store), Subscriptions::date($s['cancel_at'], $store))) ?></span><span></span></div>
    <?php elseif ($s['status'] === 'trial'): ?>
      <div class="r"><span><?= e(sprintf(Lang::t('Free days until %s', $store), Subscriptions::date($s['period_end'], $store))) ?></span><span></span></div>
      <div class="r"><span><?= $t('Next payment') ?></span><span><?= e(money($amount, $s['currency'])) ?> · <?= $d($s['period_end']) ?></span></div>
    <?php elseif ($live): ?>
      <div class="r"><span><?= $t('Next payment') ?></span><span><?= e(money($amount, $s['currency'])) ?> · <?= $d($s['period_end']) ?></span></div>
    <?php elseif ($s['status'] === 'completed'): ?>
      <div class="r"><span><?= $t('Paid off. It\'s yours to keep.') ?></span><span></span></div>
    <?php else: ?>
      <div class="r"><span><?= $t('This subscription has ended.') ?></span><span><?= $d($s['ended_at']) ?></span></div>
    <?php endif; ?>
    <?php if ($live && !$s['cancel_at']): ?>
      <div class="r"><span><?= $t('Paid with') ?></span><span><?= $card ? e(sprintf(Lang::t('Card saved with %s', $store), $card->name())) : $t('A link by email') ?></span></div>
    <?php endif; ?>
  </div>
  <?php if ($live && !$s['cancel_at'] && !$card): ?><p class="muted small"><?= $t('You get a link to pay by email before each payment.') ?></p><?php endif; ?>

  <?php if ($pay !== ''): ?><a class="btn" href="<?= e($pay) ?>"><?= $t('Pay now') ?></a><?php endif; ?>

  <?php if ($live && $s['cancel_at'] && strtotime($s['cancel_at'] . ' UTC') > time()): ?>
  <form method="post" action="<?= e($action) ?>"><button class="btn" type="submit" name="do" value="resume"><?= $t('Keep my subscription') ?></button></form>
  <?php elseif ($canCancel): ?>
  <details class="cancel">
    <summary><?= $t('Cancel my subscription') ?></summary>
    <p><?= e(sprintf(Lang::t('You keep it until %s. No more payments are taken.', $store), Subscriptions::date($s['period_end'], $store))) ?></p>
    <form method="post" action="<?= e($action) ?>"><button class="btn plain" type="submit" name="do" value="cancel"><?= $t('Cancel my subscription') ?></button></form>
  </details>
  <?php endif; ?>

  <?php if ($payments): ?>
  <h2><?= $t('Payments') ?></h2>
  <div class="box">
    <?php foreach ($payments as $p): ?>
      <div class="r"><span><?= $t('Order') ?> #<?= (int) $p['number'] ?> <small><?= $d($p['paid_at'] ?: $p['created_at']) ?></small></span>
        <span><?= e(money((int) $p['total_minor'], $p['currency'])) ?><?= $p['status'] === 'refunded' ? ' · ' . $t('Refunded') : ($p['status'] === 'awaiting' ? ' · ' . $t('Awaiting payment') : '') ?></span></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <p class="foot"><a href="<?= e($account) ?>"><?= $t('Your account') ?></a></p>
</main>
</body>
</html>
