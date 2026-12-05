<?php
/**
 * "Finish your order": a buyer who didn't pay comes back (a reminder email, a WhatsApp message).
 * Their order, the ways to pay, one button. With $closed: the order can't be finished any more.
 * @var array $store @var array $order @var ?bool $closed @var array $q @var array $methods @var array $items
 * @var string $action @var string $code @var string $sig @var string $error
 */
use Venturi\Lang;

$t = fn(string $k) => e(Lang::t($k, $store));
$cur = $order['currency'];
$m = fn(int $v) => e(money($v, $cur));
$messages = ['pay' => 'The payment didn\'t go through. Try again or pick another way to pay.', 'start' => 'Could not start the payment. Try again or pick another way to pay.',
    'gone' => 'Sorry, this is sold out.', 'method' => 'Pick a way to pay.', 'cod' => 'Cash on delivery isn\'t available for this order. Please pick another way to pay.'];
$alert = !empty($closed) ? '' : (isset($messages[$error ?? '']) ? Lang::t($messages[$error], $store) : (!empty($q['bad_code']) ? Lang::t('That code isn\'t valid.', $store) : ''));
$soldOut = empty($closed) && ($q['error'] ?? null) === 'gone';
?><!doctype html>
<html lang="<?= e($store['locale'] ?: 'en') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $t('Finish your order') ?> · <?= e($store['name']) ?></title>
<?= render('page/_small', ['store' => $store]) ?>
</head>
<body>
<main>
  <p class="store"><?= e($store['name']) ?></p>
<?php if (!empty($closed)): ?>
  <h1><?= $t('This link has expired.') ?></h1>
  <p class="lead"><?= $t('Order') ?> #<?= (int) $order['number'] ?></p>
<?php elseif (!empty($order['subscription_id'])): ?>
  <h1><?= $t('Renew your subscription') ?></h1>
  <p class="lead"><?= $t('Pay now and keep it without a break.') ?></p>
<?php else: ?>
  <h1><?= $t('Finish your order') ?></h1>
  <p class="lead"><?= $t('Your order is saved. Pick how to pay and it\'s yours.') ?></p>
<?php endif; ?>
<?php if (empty($closed)): ?>
  <?php if ($alert !== ''): ?><p class="alert" role="alert"><?= e($alert) ?></p><?php endif; ?>

  <div class="box">
    <div class="r head"><span><?= $t('Order') ?> #<?= (int) $order['number'] ?></span><span></span></div>
    <?php foreach ($items as $i): ?>
      <div class="r"><span><?= e($i['name']) ?><?= (int) $i['qty'] > 1 ? ' × ' . (int) $i['qty'] : '' ?></span><span><?= $m((int) $i['total_minor']) ?></span></div>
    <?php endforeach; ?>
    <?php if ((int) $order['shipping_minor'] > 0): ?><div class="r"><span><?= $t('Delivery') ?></span><span><?= $m((int) $order['shipping_minor']) ?></span></div><?php endif; ?>
    <?php if ((int) $q['discount'] > 0): ?>
      <div class="r"><span><?= $t('Discount') ?><?php $c = $q['coupon']['code'] ?? $order['coupon']; if ($c !== ''): ?><span class="tag"><?= e($c) ?></span><?php endif; ?></span><span>−<?= $m((int) $q['discount']) ?></span></div>
    <?php endif; ?>
    <?php if ((int) ($q['tax'] ?? 0) > 0): ?><div class="r"><span><?= e(\Venturi\Tax::label($q['tax_detail'] ?? null, $store)) ?></span><span><?= $m((int) $q['tax']) ?></span></div><?php endif; ?>
    <div class="r tot"><span><?= $t('Total') ?></span><span><?= $m((int) $q['total']) ?></span></div>
  </div>

  <?php if (!$soldOut): ?>
  <form method="post" action="<?= e($action) ?>">
    <?php if ($code !== ''): ?><input type="hidden" name="c" value="<?= e($code) ?>"><input type="hidden" name="s" value="<?= e($sig) ?>"><?php endif; ?>
    <?php if ((int) $q['total'] > 0): ?>
    <fieldset>
      <legend><?= $t('Payment') ?></legend>
      <?php if (!$methods): ?><p class="muted"><?= $t('Payments are not available right now.') ?></p><?php endif; ?>
      <?php foreach ($methods as $i => $g): ?>
        <label class="paym"><input type="radio" name="method" value="<?= e($g['id']) ?>"<?= ($order['payment_method'] === $g['id'] || ($i === 0 && !in_array($order['payment_method'], array_column($methods, 'id'), true))) ? ' checked' : '' ?> required>
          <span class="ic"><?= $g['icon'] ?></span><span class="nm"><b><?= e($g['label']) ?></b><?= $g['hint'] !== '' ? '<small>' . e($g['hint']) . '</small>' : '' ?></span><span class="dot" aria-hidden="true"></span></label>
      <?php endforeach; ?>
    </fieldset>
    <?php endif; ?>
    <button class="btn" type="submit"<?= (int) $q['total'] > 0 && !$methods ? ' disabled' : '' ?>><?= $t('Complete my order') ?></button>
    <p class="secure"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg><?= $t('Secure checkout. Your details are encrypted.') ?></p>
  </form>
  <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
