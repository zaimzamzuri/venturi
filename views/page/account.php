<?php
/**
 * The buyer's own page. $mode: signin (the email form), link (the button of a sign-in link),
 * expired (a used or old link), account (subscriptions, members-only pages, orders and downloads).
 * @var array $store @var string $mode @var string $action @var string $next @var bool $sent @var string $error
 * @var array $customer @var array $subs @var array $orders @var array $pages @var string $out @var string $again
 */
use Venturi\Lang;
use Venturi\Subscriptions;

$t = fn(string $k) => e(Lang::t($k, $store));
$status = fn(string $s) => match ($s) {
    'trial' => Lang::t('Free days', $store), 'active' => Lang::t('Active', $store), 'past_due' => Lang::t('Payment late', $store),
    'completed' => Lang::t('Paid off', $store), 'cancelled' => Lang::t('Cancelled', $store), default => Lang::t('Ended', $store),
};
?><!doctype html>
<html lang="<?= e($store['locale'] ?: 'en') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $t('Your account') ?> · <?= e($store['name']) ?></title>
<?= render('page/_small', ['store' => $store]) ?>
</head>
<body>
<main>
  <p class="store"><?= e($store['name']) ?></p>
<?php if ($mode === 'signin'): ?>
  <h1><?= $t('Your account') ?></h1>
  <?php if ($sent): ?>
    <p class="done" role="status"><?= $t('Check your email. If it\'s one we know, a sign-in link is on its way. It works for 30 minutes.') ?></p>
  <?php else: ?>
    <p class="lead"><?= $t('Sign in with the email you used to buy. We\'ll send you a link: no password needed.') ?></p>
  <?php endif; ?>
  <?php if ($error === 'email'): ?><p class="alert" role="alert"><?= $t('Enter a valid email.') ?></p><?php endif; ?>
  <?php if ($error === 'busy'): ?><p class="alert" role="alert"><?= $t('Too many tries. Wait a minute, then try again.') ?></p><?php endif; ?>
  <form method="post" action="<?= e($action) ?>">
    <label class="field"><span><?= $t('Email') ?></span><input name="email" type="email" autocomplete="email" required maxlength="190"></label>
    <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>
    <button class="btn" type="submit"><?= $t('Send me a link') ?></button>
  </form>

<?php elseif ($mode === 'link'): ?>
  <h1><?= $t('Your account') ?></h1>
  <p class="lead"><?= $t('Tap the button to sign in.') ?></p>
  <form method="post" action="<?= e($action) ?>"><button class="btn" type="submit"><?= $t('Sign in') ?></button></form>

<?php elseif ($mode === 'expired'): ?>
  <h1><?= $t('This link has expired.') ?></h1>
  <p class="lead"><?= $t('Sign in with the email you used to buy. We\'ll send you a link: no password needed.') ?></p>
  <a class="btn" href="<?= e($again) ?>"><?= $t('Send a new link') ?></a>

<?php else: ?>
  <h1><?= $t('Your account') ?></h1>
  <p class="lead"><?= e($customer['email'] ?: $customer['name']) ?></p>

  <?php if ($subs): ?>
  <h2><?= $t('Your subscriptions') ?></h2>
  <div class="box">
    <?php foreach ($subs as $s): $live = in_array($s['status'], Subscriptions::LIVE, true); ?>
      <a class="r link" href="<?= e(site_path('_v/subscription/' . $s['token'])) ?>">
        <span><b><?= e($s['name']) ?></b><small><?= e(money((int) $s['amount_minor'] * max(1, (int) $s['qty']), $s['currency']) . ' ' . Subscriptions::cadence($s, $store)) ?>
          <?php if ($live && $s['cancel_at']): ?> · <?= e(sprintf(Lang::t('Ends on %s', $store), Subscriptions::date($s['cancel_at'], $store))) ?>
          <?php elseif ($live): ?> · <?= e(sprintf(Lang::t('Next payment on %s', $store), Subscriptions::date($s['period_end'], $store))) ?><?php endif; ?></small></span>
        <span class="pill <?= e($s['status']) ?>"><?= e($status($s['status'])) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($pages): ?>
  <h2><?= $t('Members area') ?></h2>
  <div class="box">
    <?php foreach ($pages as $p): ?>
      <?php if ($p['opens'] === null): ?>
        <a class="r link" href="<?= e($p['url']) ?>"><span><b><?= e($p['name']) ?></b></span><span aria-hidden="true">›</span></a>
      <?php else: ?>
        <div class="r"><span><b><?= e($p['name']) ?></b></span><span class="muted"><?= e(sprintf(Lang::t('Opens on %s', $store), Subscriptions::date(gmdate('Y-m-d H:i:s', $p['opens']), $store))) ?></span></div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <h2><?= $t('Your orders') ?></h2>
  <?php if (!$orders): ?><p class="muted"><?= $t('Nothing here yet.') ?></p><?php endif; ?>
  <?php foreach ($orders as $o): ?>
    <div class="box">
      <div class="r head"><span><?= $t('Order') ?> #<?= (int) $o['number'] ?> <small><?= e(Subscriptions::date($o['paid_at'] ?: $o['created_at'], $store)) ?></small></span>
        <span><?= e(money((int) $o['total_minor'], $o['currency'])) ?></span></div>
      <?php foreach ($o['items'] as $i): ?>
        <div class="r"><span><?= e($i['name']) ?><?= (int) $i['qty'] > 1 ? ' × ' . (int) $i['qty'] : '' ?></span><span class="muted"><?= match ($o['status']) {
            'paid', 'fulfilled' => $t('Paid'), 'awaiting' => $t('Awaiting payment'), 'refunded' => $t('Refunded'), default => '' } ?></span></div>
      <?php endforeach; ?>
      <?php foreach ($o['downloads'] as $dl): ?>
        <a class="r link" href="<?= e($dl['url']) ?>"><span><?= $t('Download') ?>: <?= e($dl['name']) ?></span><span aria-hidden="true">↓</span></a>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>

  <form method="post" action="<?= e($out) ?>"><button class="btn plain" type="submit"><?= $t('Sign out') ?></button></form>
<?php endif; ?>
</main>
</body>
</html>
