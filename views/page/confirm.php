<?php
/**
 * A cash-on-delivery buyer confirms their order before it's sent, or cancels it. Opened from a
 * WhatsApp message or the order email. Opening it changes nothing; the buttons do.
 * @var array $store @var array $order @var array $items @var array $address @var string $action
 */
use Venturi\Lang;
use Venturi\Orders;

$t = fn(string $k) => e(Lang::t($k, $store));
$m = fn(int $v) => e(money($v, $order['currency']));
$ask = Orders::needsConfirming($order);
?><!doctype html>
<html lang="<?= e($store['locale'] ?: 'en') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $t('Confirm your order') ?> · <?= e($store['name']) ?></title>
<?= render('page/_small', ['store' => $store]) ?>
</head>
<body>
<main>
  <p class="store"><?= e($store['name']) ?></p>
<?php if ($order['status'] === 'cancelled'): ?>
  <h1><?= $t('Your order is cancelled.') ?></h1>
<?php elseif (!$ask): ?>
  <h1><?= $t('Thank you! Your order is confirmed.') ?></h1>
<?php else: ?>
  <h1><?= $t('Confirm your order') ?></h1>
  <p class="lead"><?= $t('Please check your order. If it\'s right, confirm it and we\'ll send it.') ?></p>
<?php endif; ?>

  <div class="box">
    <div class="r head"><span><?= $t('Order') ?> #<?= (int) $order['number'] ?></span><span></span></div>
    <?php foreach ($items as $i): ?>
      <div class="r"><span><?= e($i['name']) ?><?= (int) $i['qty'] > 1 ? ' × ' . (int) $i['qty'] : '' ?></span><span><?= $m((int) $i['total_minor']) ?></span></div>
    <?php endforeach; ?>
    <?php if ((int) $order['shipping_minor'] > 0): ?><div class="r"><span><?= $t('Delivery') ?></span><span><?= $m((int) $order['shipping_minor']) ?></span></div><?php endif; ?>
    <?php if ((int) $order['discount_minor'] > 0): ?><div class="r"><span><?= $t('Discount') ?></span><span>−<?= $m((int) $order['discount_minor']) ?></span></div><?php endif; ?>
    <?php if ((int) ($order['tax_minor'] ?? 0) > 0): ?><div class="r"><span><?= e(\Venturi\Tax::label(json_col($order['tax'] ?? null), $store)) ?></span><span><?= $m((int) $order['tax_minor']) ?></span></div><?php endif; ?>
    <div class="r tot"><span><?= $t('Total') ?></span><span><?= $m((int) $order['total_minor']) ?></span></div>
  </div>

  <?php if ($address && $order['status'] !== 'cancelled'): ?>
    <p class="addr"><b><?= $t('Delivery address') ?></b><?= e($order['name'] . "\n" . implode("\n", $address)) ?><?= $order['phone'] !== '' ? "\n" . e($order['phone']) : '' ?></p>
  <?php endif; ?>

  <?php if ($ask): ?>
  <form method="post" action="<?= e($action) ?>">
    <button class="btn" type="submit" name="answer" value="yes"><?= $t('Yes, send my order') ?></button>
    <button class="btn plain" type="submit" name="answer" value="cancel"><?= $t('Cancel my order') ?></button>
  </form>
  <?php endif; ?>
</main>
</body>
</html>
