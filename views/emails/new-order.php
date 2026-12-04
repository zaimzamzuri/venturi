<?php
/**
 * To the store owner: a new order came in. Short, with what to do next.
 * @var array $o (Orders::view) @var array $store
 */
use Venturi\Countries;
use Venturi\Orders;
use Venturi\Theme;

$font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
$theme = Theme::merge(is_array($store['theme'] ?? null) ? $store['theme'] : json_col($store['theme'] ?? null));
$cell = "padding:9px 0;border-bottom:1px solid #eeebe4;font:15px/1.45 $font;color:#33353b;";
$label = "padding:3px 14px 3px 0;font:13px/1.5 $font;color:#6b6e76;white-space:nowrap;vertical-align:top;";
$value = "padding:3px 0;font:15px/1.5 $font;color:#15161a;";
$a = is_array($o['address'] ?? null) ? $o['address'] : [];
$addr = implode(', ', array_filter([trim((string) ($a['line1'] ?? '')), trim((string) ($a['line2'] ?? '')), trim((string) ($a['postcode'] ?? '')) . ' ' . trim((string) ($a['city'] ?? '')),
    trim((string) ($a['state'] ?? '')), ($a['country'] ?? '') !== '' ? Countries::name((string) $a['country']) : ''], fn($l) => trim($l) !== ''));
$status = Orders::STATUSES[$o['status']][0] ?? $o['status'];
$attr = \Venturi\Orders::sourceNames(is_array($o['attribution'] ?? null) ? $o['attribution'] : []);
$source = trim(implode(' / ', array_filter([(string) ($attr['utm_source'] ?? ''), (string) ($attr['utm_campaign'] ?? '')])));
?>
<p style="margin:0 0 20px;"><?= e($o['name'] ?: 'Someone') ?> ordered from <?= e($store['name']) ?>.
<?= $o['status'] === 'awaiting' ? 'They will pay with ' . e($o['method_name']) . ': mark the order paid in Studio when the money is in.' : 'Paid with ' . e($o['method_name']) . '.' ?></p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px;">
  <?php foreach ($o['items'] as $i): ?>
  <tr><td style="<?= $cell ?>"><?= e($i['name']) ?><?= (int) $i['qty'] > 1 ? ' × ' . (int) $i['qty'] : '' ?><?= $i['kind'] !== 'main' ? ' <span style="color:#6b6e76;">(' . e($i['kind']) . ')</span>' : '' ?></td>
      <td align="right" style="<?= $cell ?>white-space:nowrap;"><?= e(money($i['total_minor'], $o['currency'])) ?></td></tr>
  <?php endforeach; ?>
  <tr><td style="padding:10px 0 0;font:800 17px/1.3 <?= $font ?>;color:#15161a;">Total</td>
      <td align="right" style="padding:10px 0 0;font:800 17px/1.3 <?= $font ?>;color:#15161a;"><?= e(money($o['total_minor'], $o['currency'])) ?></td></tr>
</table>

<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
  <tr><td style="<?= $label ?>">Status</td><td style="<?= $value ?>"><?= e($status) ?></td></tr>
  <?php if ($o['email'] !== ''): ?><tr><td style="<?= $label ?>">Email</td><td style="<?= $value ?>"><?= e($o['email']) ?></td></tr><?php endif; ?>
  <?php if ($o['phone'] !== ''): ?><tr><td style="<?= $label ?>">Phone</td><td style="<?= $value ?>"><?= e($o['phone']) ?></td></tr><?php endif; ?>
  <?php if ($addr !== ''): ?><tr><td style="<?= $label ?>">Deliver to</td><td style="<?= $value ?>"><?= e($addr) ?></td></tr><?php endif; ?>
  <?php if ($o['coupon'] !== ''): ?><tr><td style="<?= $label ?>">Code</td><td style="<?= $value ?>"><?= e($o['coupon']) ?></td></tr><?php endif; ?>
  <?php if ($source !== ''): ?><tr><td style="<?= $label ?>">From</td><td style="<?= $value ?>"><?= e($source) ?></td></tr><?php endif; ?>
</table>

<table role="presentation" cellpadding="0" cellspacing="0"><tr>
  <td style="border-radius:10px;background:#15161a;">
    <a href="<?= e(studio_url('orders/' . (int) $o['id'])) ?>" style="display:inline-block;padding:12px 20px;font:700 15px/1.2 <?= $font ?>;color:#ffffff;text-decoration:none;border-radius:10px;">Open the order</a>
  </td>
</tr></table>
<p style="margin:18px 0 0;font:13px/1.5 <?= $font ?>;color:#6b6e76;">Turn these emails off in Studio &gt; Settings &gt; Store.</p>
