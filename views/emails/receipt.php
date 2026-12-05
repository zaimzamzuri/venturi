<?php
/**
 * The buyer's receipt (or, for cash on delivery and bank transfers, how to pay). Every sentence
 * can be reworded per store in Settings > Wording.
 * @var array $o (Orders::view) @var array $store
 */
use Venturi\Countries;
use Venturi\Lang;
use Venturi\Theme;
use Venturi\Words;

$t = fn(string $s) => e(Lang::t($s, $store));
$m = fn(int|string $minor) => e(money($minor, $o['currency']));
$awaiting = $o['status'] === 'awaiting';
$theme = Theme::merge(is_array($store['theme'] ?? null) ? $store['theme'] : json_col($store['theme'] ?? null));
$accent = $theme['accent'];
$font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
$cell = "padding:10px 0;border-bottom:1px solid #eeebe4;font:15px/1.45 $font;color:#33353b;";
$a = is_array($o['address'] ?? null) ? $o['address'] : [];
$addr = array_filter([
    trim((string) ($a['line1'] ?? '')), trim((string) ($a['line2'] ?? '')),
    trim(trim((string) ($a['postcode'] ?? '')) . ' ' . trim((string) ($a['city'] ?? ''))),
    trim((string) ($a['state'] ?? '')),
    ($a['country'] ?? '') !== '' ? Countries::name((string) $a['country']) : '',
], fn($l) => $l !== '');
// Cash on delivery with confirming on (Payments › Cash on delivery): a button to confirm before it's sent.
$cod = $awaiting && $o['payment_method'] === 'cod' ? \Venturi\Packages::gateway('cod') : null;
$askConfirm = $cod && method_exists($cod, 'asksInEmail') && $cod->asksInEmail() && \Venturi\Orders::needsConfirming($o);
?>
<p style="margin:0 0 22px;"><?= e(Words::get($store, $awaiting ? 'email.receipt.awaiting' : 'email.receipt.intro', ['name' => $o['name'], 'order' => $o['number']])) ?></p>

<?php if ($awaiting && trim($o['instructions']) !== ''): ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
  <tr><td style="padding:18px 20px;border-radius:12px;background:#f7f6f2;border-left:4px solid <?= e($accent) ?>;font:15px/1.6 <?= $font ?>;color:#15161a;">
    <div style="font:700 12px/1.4 <?= $font ?>;letter-spacing:.08em;text-transform:uppercase;color:#6b6e76;margin-bottom:6px;"><?= $t('How to pay') ?></div>
    <?= nl2br(e(trim($o['instructions']))) ?>
  </td></tr>
</table>
<?php endif; ?>

<?php if ($askConfirm): ?>
<p style="margin:0 0 12px;font:600 15px/1.5 <?= $font ?>;color:#15161a;"><?= e(Words::get($store, 'email.confirm.text', ['name' => $o['name'], 'order' => $o['number']])) ?></p>
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 26px;"><tr>
  <td class="vt-btn" style="border-radius:10px;background:<?= e($accent) ?>;">
    <a href="<?= e(\Venturi\Orders::confirmUrl($o, $store)) ?>" style="display:inline-block;padding:13px 22px;font:700 15px/1.2 <?= $font ?>;color:<?= e(Theme::readableOn($accent)) ?>;text-decoration:none;border-radius:10px;"><?= e(Words::get($store, 'email.confirm.button')) ?></a>
  </td>
</tr></table>
<?php endif; ?>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 6px;">
  <tr>
    <td style="padding:0 0 8px;font:700 12px/1.4 <?= $font ?>;letter-spacing:.08em;text-transform:uppercase;color:#6b6e76;"><?= $t('Order') ?> #<?= e($o['number']) ?></td>
    <td align="right" style="padding:0 0 8px;font:700 12px/1.4 <?= $font ?>;letter-spacing:.08em;text-transform:uppercase;color:<?= $awaiting ? '#8a5a00' : '#1d6b3f' ?>;">
      <?= $t($awaiting ? 'Awaiting payment' : (in_array($o['status'], ['paid', 'fulfilled'], true) ? 'Paid' : 'Processing')) ?>
    </td>
  </tr>
  <?php foreach ($o['items'] as $i): ?>
  <tr>
    <td style="<?= $cell ?>"><?= e($i['name']) ?><?= (int) $i['qty'] > 1 ? ' <span style="color:#6b6e76;">× ' . (int) $i['qty'] . '</span>' : '' ?></td>
    <td align="right" style="<?= $cell ?>white-space:nowrap;"><?= $m($i['total_minor']) ?></td>
  </tr>
  <?php endforeach; ?>
  <?php if ((int) $o['shipping_minor'] > 0 || (int) $o['discount_minor'] > 0 || (int) ($o['tax_minor'] ?? 0) > 0): ?>
  <tr><td style="padding:12px 0 2px;font:14px/1.4 <?= $font ?>;color:#6b6e76;"><?= $t('Subtotal') ?></td><td align="right" style="padding:12px 0 2px;font:14px/1.4 <?= $font ?>;color:#6b6e76;"><?= $m($o['subtotal_minor']) ?></td></tr>
  <?php endif; ?>
  <?php if ((int) $o['shipping_minor'] > 0): ?>
  <tr><td style="padding:2px 0;font:14px/1.4 <?= $font ?>;color:#6b6e76;"><?= $t('Delivery') ?></td><td align="right" style="padding:2px 0;font:14px/1.4 <?= $font ?>;color:#6b6e76;"><?= $m($o['shipping_minor']) ?></td></tr>
  <?php endif; ?>
  <?php if ((int) $o['discount_minor'] > 0): ?>
  <tr><td style="padding:2px 0;font:14px/1.4 <?= $font ?>;color:#6b6e76;"><?= $t('Discount') ?><?= $o['coupon'] !== '' ? ' (' . e($o['coupon']) . ')' : '' ?></td><td align="right" style="padding:2px 0;font:14px/1.4 <?= $font ?>;color:#6b6e76;">−<?= $m($o['discount_minor']) ?></td></tr>
  <?php endif; ?>
  <?php if ((int) ($o['tax_minor'] ?? 0) > 0): ?>
  <tr><td style="padding:2px 0;font:14px/1.4 <?= $font ?>;color:#6b6e76;"><?= e(\Venturi\Tax::label(json_col($o['tax'] ?? null), $store)) ?></td><td align="right" style="padding:2px 0;font:14px/1.4 <?= $font ?>;color:#6b6e76;"><?= $m($o['tax_minor']) ?></td></tr>
  <?php endif; ?>
  <tr>
    <td style="padding:12px 0 0;font:800 18px/1.3 <?= $font ?>;color:#15161a;"><?= $t('Total') ?></td>
    <td align="right" style="padding:12px 0 0;font:800 18px/1.3 <?= $font ?>;color:#15161a;white-space:nowrap;"><?= $m($o['total_minor']) ?></td>
  </tr>
  <?php if ($o['method_name'] !== ''): ?>
  <tr><td colspan="2" style="padding:4px 0 0;font:13px/1.4 <?= $font ?>;color:#6b6e76;"><?= $t('Payment') ?>: <?= e($o['method_name']) ?></td></tr>
  <?php endif; ?>
</table>

<?php if ($o['downloads']): ?>
<p style="margin:26px 0 10px;font:700 12px/1.4 <?= $font ?>;letter-spacing:.08em;text-transform:uppercase;color:#6b6e76;"><?= $t('Your downloads') ?></p>
<?php foreach ($o['downloads'] as $d): ?>
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 10px;"><tr>
  <td class="vt-btn" style="border-radius:10px;background:<?= e($accent) ?>;">
    <a href="<?= e(\Venturi\Publisher::origin($store) . $d['url']) ?>" style="display:inline-block;padding:12px 20px;font:700 15px/1.2 <?= $font ?>;color:<?= e(Theme::readableOn($accent)) ?>;text-decoration:none;border-radius:10px;"><?= $t('Download') ?> · <?= e($d['name']) ?></a>
  </td>
</tr></table>
<?php endforeach; ?>
<?php endif; ?>

<?php foreach (\Venturi\Checkout::links($o, $store) as $l): ?>
<p style="margin:18px 0 0;font:15px/1.5 <?= $font ?>;"><a href="<?= e(str_starts_with($l['url'], '/') ? \Venturi\Publisher::origin($store) . $l['url'] : $l['url']) ?>" style="color:#15161a;font-weight:700;text-decoration:underline;"><?= e($l['label']) ?> →</a></p>
<?php endforeach; ?>

<?php if ($addr): ?>
<p style="margin:26px 0 6px;font:700 12px/1.4 <?= $font ?>;letter-spacing:.08em;text-transform:uppercase;color:#6b6e76;"><?= $t('Delivery address') ?></p>
<p style="margin:0;font:15px/1.55 <?= $font ?>;color:#33353b;"><?= e($o['name']) ?><br><?= implode('<br>', array_map('e', $addr)) ?><?= $o['phone'] !== '' ? '<br>' . e($o['phone']) : '' ?></p>
<?php endif; ?>

<p style="margin:28px 0 0;color:#55585f;"><?= e(Words::get($store, 'email.receipt.outro', ['name' => $o['name'], 'order' => $o['number']])) ?></p>
