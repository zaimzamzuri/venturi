<?php
/**
 * One order: what was bought, how it was paid, where it goes, where the buyer came from.
 * @var array $store @var array $o @var array $payments @var ?array $customer @var ?array $flow @var array $log
 * @var bool $canRefund @var string $wa @var array $others @var array $history @var bool $asksToConfirm @var string $cards
 */
use Venturi\Countries;
use Venturi\Orders as O;
use Venturi\Packages;
use Venturi\Words;

$tz = new DateTimeZone($store['timezone'] ?: 'UTC');
$at = fn(?string $d) => $d ? (new DateTimeImmutable($d, new DateTimeZone('UTC')))->setTimezone($tz) : null;
$m = fn($v) => e(money((int) $v, $o['currency']));
[$sl, $tone] = O::STATUSES[$o['status']] ?? [$o['status'], 'plain'];
$unpaid = in_array($o['status'], ['awaiting', 'pending', 'failed', 'abandoned'], true);
$closed = in_array($o['status'], ['cancelled', 'refunded'], true);
$canSend = in_array($o['status'], ['awaiting', 'paid'], true) && $o['fulfillment'] !== 'fulfilled';
$a = is_array($o['address']) ? $o['address'] : [];
$addrLines = array_values(array_filter([trim((string) ($a['line1'] ?? '')), trim((string) ($a['line2'] ?? '')),
    trim(trim((string) ($a['postcode'] ?? '')) . ' ' . trim((string) ($a['city'] ?? ''))), trim((string) ($a['state'] ?? '')),
    ($a['country'] ?? '') !== '' ? Countries::name((string) $a['country']) : ''], fn($l) => $l !== ''));
$courier = implode("\n", array_merge([$o['name']], $addrLines, $o['phone'] !== '' ? [$o['phone']] : []));
$t = \Venturi\Orders::sourceNames(is_array($o['attribution']) ? $o['attribution'] : []);
$unfinished = in_array($o['status'], O::UNFINISHED, true);
$past = $history['returned'] + $history['refused'];
// Confirming before sending: when Payments > Cash on delivery asks for it, and always for a number with parcels sent back.
$toConfirm = O::needsConfirming($o) && ($asksToConfirm || $past > 0);
// The WhatsApp message: finish paying (with the link to do it), confirm a cash-on-delivery order (with its link), or about the order.
$finishLink = $unfinished ? O::finishUrl($o, $store) : '';
$confirmLink = $toConfirm ? O::confirmUrl($o, $store) : '';
$waText = Words::get($store, $unfinished ? 'whatsapp.unfinished' : ($toConfirm ? 'whatsapp.confirm' : 'whatsapp.order'),
    ['name' => strtok($o['name'], ' ') ?: $o['name'], 'order' => $o['number'], 'store' => $store['name'], 'total' => money($o['total_minor'], $o['currency']),
        'link' => $unfinished ? $finishLink : $confirmLink]);
$kinds = ['main' => '', 'bump' => 'Bump', 'upsell' => 'Upsell', 'downsell' => 'Downsell'];
$payKinds = ['initial' => 'Checkout', 'upsell' => 'Upsell'];
$payTone = ['paid' => 'ok', 'pending' => 'plain', 'failed' => 'bad', 'cancelled' => 'plain', 'refunded' => 'plain', 'review' => 'warn'];
$payLabel = ['paid' => 'Paid', 'pending' => 'Not paid', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded', 'review' => 'Check by hand'];
$created = $at($o['created_at']);

// The timeline: placed, each payment, each thing the team did.
$events = [['t' => $o['created_at'], 'i' => 'cart', 'text' => 'Order placed' . ($flow ? ' in ' . $flow['name'] : '')]];
if (!empty($o['confirmed_at']) && $o['confirmed_by'] === 'buyer') {
    $events[] = ['t' => $o['confirmed_at'], 'i' => 'check-circle', 'text' => 'Confirmed by the buyer'];
}
foreach ($payments as $p) {
    if ($p['paid_at']) {
        $events[] = ['t' => $p['paid_at'], 'i' => 'check-circle', 'text' => ($p['kind'] === 'upsell' ? 'Upsell paid' : 'Paid') . ' · ' . money($p['amount_minor'], $p['currency'])
            . (($p['reference'] ?? '') === 'manual' ? ' (marked by hand)' : '')];
    } elseif (in_array($p['status'], ['failed', 'cancelled'], true)) {
        $events[] = ['t' => $p['updated_at'], 'i' => 'x-circle', 'text' => 'Payment ' . ($p['status'] === 'failed' ? 'failed' : 'cancelled') . ' · ' . money($p['amount_minor'], $p['currency'])];
    } elseif ($p['status'] === 'review') {
        $events[] = ['t' => $p['updated_at'], 'i' => 'alert', 'text' => 'The payment service confirmed a different amount: check it in its dashboard'];
    }
}
$acts = ['order.paid' => ['cash', 'Marked paid'], 'order.sent' => ['truck', 'Marked sent'], 'order.unsent' => ['undo', 'Marked not sent'],
    'order.cancelled' => ['x-circle', 'Cancelled'], 'order.refunded' => ['undo', 'Refunded'], 'order.receipt' => ['mail', 'Receipt sent again'],
    'order.confirmed' => ['check-circle', 'Marked confirmed'], 'order.returned' => ['undo', 'Marked returned (the parcel came back)'],
    'order.booked' => ['truck', 'Courier booked']];
foreach ($log as $l) {
    $d = json_col($l['data']);
    [$ic, $tx] = $acts[$l['action']] ?? ['info', $l['action']];
    $events[] = ['t' => $l['created_at'], 'i' => $ic, 'text' => $tx . (isset($d['courier']) ? ' · ' . $d['courier'] : '') . (isset($d['tracking']) ? ' · ' . $d['tracking'] : '') . (isset($d['to']) ? ' to ' . $d['to'] : ''),
        'by' => $l['user_name'] ?: (is_string($d['by'] ?? null) && $d['by'] !== 'hand' ? $d['by'] : null)];
}
usort($events, fn($x, $y) => strcmp($x['t'], $y['t']));
?>
<div class="page-head">
  <div class="t">
    <a class="crumb" href="<?= e(studio_url('orders')) ?>"><?= icon('arrow-left', 'sm') ?>Orders</a>
    <h1 class="row wraps" style="gap:12px">Order #<?= (int) $o['number'] ?> <span class="pill <?= e($tone) ?>"><?= e($sl) ?></span>
      <?php if ($o['fulfillment'] === 'fulfilled' && $o['status'] !== 'fulfilled'): ?><span class="pill info">Sent</span><?php endif; ?>
      <?php if (!empty($o['confirmed_at']) && $o['status'] === 'awaiting'): ?><span class="pill ok">Confirmed</span><?php endif; ?></h1>
    <span class="muted small"><?= e($created->format('j M Y, H:i')) ?> · <?= e($o['method_name']) ?><?= $flow ? ' · <a class="linkish" href="' . e(studio_url('flows/' . $flow['id'])) . '">' . e($flow['name']) . '</a>' : '' ?></span>
  </div>
  <div class="actions">
    <?php if ($unpaid && !$closed): ?>
      <form method="post" action="<?= e(studio_url('orders/' . $o['id'] . '/paid')) ?>" data-confirm="Mark order #<?= (int) $o['number'] ?> paid (<?= $m(max(0, $o['total_minor'] - $o['paid_minor'])) ?>)?" data-confirm-ok="Yes, it's paid">
        <?= csrf_field() ?><button class="btn hot" type="submit"><?= icon('cash') ?>Mark paid</button></form>
    <?php endif; ?>
    <?php if ($canSend): ?>
      <button class="btn<?= $unpaid ? '' : ' hot' ?>" type="button" data-open="send-dlg"><?= icon('truck') ?>Mark sent</button>
    <?php endif; ?>
    <div style="position:relative">
      <button class="btn icon" type="button" data-menu="order-more" aria-haspopup="true" aria-expanded="false" aria-label="More"><?= icon('more') ?></button>
      <div class="menu hide" id="order-more" style="right:0;top:calc(100% + 6px)">
        <button type="button" data-open="resend-dlg"><?= icon('mail', 'sm') ?>Send the receipt again</button>
        <a href="<?= e(\Venturi\Publisher::origin($store) . site_path('_v/pay/wait/' . $o['token'])) ?>" target="_blank" rel="noopener"><?= icon('external', 'sm') ?>The buyer's order page</a>
        <?php if ($o['fulfillment'] === 'fulfilled' && !$closed): ?>
          <form method="post" action="<?= e(studio_url('orders/' . $o['id'] . '/fulfil')) ?>"><?= csrf_field() ?><input type="hidden" name="undo" value="1">
            <button type="submit"><?= icon('undo', 'sm') ?>Mark not sent</button></form>
        <?php endif; ?>
        <?php if ($toConfirm): ?>
          <form method="post" action="<?= e(studio_url('orders/' . $o['id'] . '/confirmed')) ?>"><?= csrf_field() ?>
            <button type="submit"><?= icon('check-circle', 'sm') ?>Mark confirmed</button></form>
        <?php endif; ?>
        <?php if ($o['status'] === 'awaiting' && (int) $o['paid_minor'] === 0): ?>
          <form method="post" action="<?= e(studio_url('orders/' . $o['id'] . '/returned')) ?>" data-confirm="Mark order #<?= (int) $o['number'] ?> returned? Use this when the buyer didn't take the parcel or pay for it. Its items go back in stock, and new orders from <?= e($o['phone'] ?: 'this buyer') ?> will show a warning." data-confirm-ok="Mark returned"><?= csrf_field() ?>
            <button type="submit"><?= icon('undo', 'sm') ?>Mark returned</button></form>
        <?php endif; ?>
        <?php if ((int) $o['paid_minor'] > 0 && !$closed): ?>
          <div class="sep"></div>
          <form method="post" action="<?= e(studio_url('orders/' . $o['id'] . '/refund')) ?>"
            data-confirm="<?= e($canRefund ? 'Refund ' . money($o['paid_minor'], $o['currency']) . ' through ' . $o['method_name'] . '? The money goes back to the buyer.' : 'Mark ' . money($o['paid_minor'], $o['currency']) . ' refunded? Venturi can\'t send money back through ' . $o['method_name'] . ': do that yourself first.') ?>"
            data-confirm-ok="<?= $canRefund ? 'Refund' : 'Mark refunded' ?>"><?= csrf_field() ?>
            <button type="submit" class="danger"><?= icon('undo', 'sm') ?><?= $canRefund ? 'Refund' : 'Mark refunded' ?></button></form>
        <?php elseif (!$closed): ?>
          <div class="sep"></div>
          <form method="post" action="<?= e(studio_url('orders/' . $o['id'] . '/cancel')) ?>" data-confirm="Cancel order #<?= (int) $o['number'] ?>? Its items go back in stock." data-confirm-ok="Cancel the order"><?= csrf_field() ?>
            <button type="submit" class="danger"><?= icon('x-circle', 'sm') ?>Cancel the order</button></form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if ($past > 0): ?>
  <div class="notice bad"><?= icon('alert') ?><div><b>This phone number sent parcels back before.</b>
    <?= $history['returned'] ? $history['returned'] . ' returned' : '' ?><?= $history['returned'] && $history['refused'] ? ' and ' : '' ?><?= $history['refused'] ? $history['refused'] . ' cancelled before payment' : '' ?>:
    <?php foreach ($history['orders'] as $i => $h): ?><?= $i ? ', ' : '' ?><?php if ((int) $h['store_id'] === (int) $store['id']): ?><a class="linkish" href="<?= e(studio_url('orders/' . $h['id'])) ?>">#<?= (int) $h['number'] ?></a><?php else: ?>#<?= (int) $h['number'] ?> (another store)<?php endif; ?><?php endforeach; ?>.
    <?= $toConfirm || $o['status'] === 'awaiting' ? 'Confirm with the buyer before you send.' : '' ?></div></div>
<?php endif; ?>
<?php if ($toConfirm): ?>
  <div class="notice warn"><?= icon('chat') ?><div><b>Not confirmed yet.</b> <?= $wa !== '' ? 'Send the WhatsApp message on the right: it has a link where ' . e(strtok($o['name'], ' ') ?: 'the buyer') . ' taps Confirm or Cancel.' : 'Call the buyer, or send them the link to confirm.' ?> Or press <i>Mark confirmed</i> in the menu after a call.
    <span class="row" style="margin-top:8px;gap:8px"><button class="btn sm" type="button" data-copy="#confirm-link" data-copied="Link copied"><?= icon('copy', 'sm') ?>Copy the link to confirm</button></span>
    <textarea id="confirm-link" hidden readonly><?= e($confirmLink) ?></textarea></div></div>
<?php elseif ($o['status'] === 'awaiting'): ?>
  <div class="notice warn"><?= icon('clock') ?><div><b>Waiting for the money.</b> <?= e($o['name']) ?> pays with <?= e($o['method_name']) ?>. When it's in, press Mark paid: the buyer gets their receipt.<?= $o['payment_method'] === 'cod' ? ' If the parcel comes back, mark it returned (in the menu).' : '' ?></div></div>
<?php elseif ($unfinished): ?>
  <div class="notice"><?= icon('info') ?><div><b>Not paid yet.</b> <?= e($o['name'] ?: 'The buyer') ?> filled in the order form but didn't finish paying.<?= $wa !== '' ? ' A short WhatsApp message often brings them back: it has a link to their order, ready to pay.' : ' Send them the link to their order, ready to pay.' ?>
    <span class="row" style="margin-top:8px;gap:8px"><button class="btn sm" type="button" data-copy="#finish-link" data-copied="Link copied"><?= icon('copy', 'sm') ?>Copy the link to pay</button></span>
    <textarea id="finish-link" hidden readonly><?= e($finishLink) ?></textarea></div></div>
<?php elseif ($o['status'] === 'returned'): ?>
  <div class="notice"><?= icon('undo') ?><div><b>Returned.</b> The parcel came back and wasn't paid for. Its items are back in stock.</div></div>
<?php endif; ?>
<?php foreach ($payments as $p): if ($p['status'] !== 'review') continue; ?>
  <div class="notice bad"><?= icon('alert') ?><div><b>Check this payment by hand.</b> <?= e(Packages::get($p['gateway'])['name'] ?? $p['gateway']) ?> confirmed a different amount than <?= $m($p['amount_minor']) ?>. Look it up in its dashboard<?= $p['reference'] ? ' (reference <span class="mono">' . e($p['reference']) . '</span>)' : '' ?>, then mark the order paid or cancel it.</div></div>
<?php endforeach; ?>

<div class="grid side-r order-grid">
  <div class="stack">
    <section class="card">
      <div class="card-head"><h2 class="h3">Items</h2><span class="muted small"><?= count($o['items']) ?> <?= count($o['items']) === 1 ? 'item' : 'items' ?></span></div>
      <div class="rows">
        <?php foreach ($o['items'] as $i): ?>
          <div class="r"><span class="grow"><span class="title"><?= e($i['name']) ?><?= (int) $i['qty'] > 1 ? ' <span class="muted">× ' . (int) $i['qty'] . '</span>' : '' ?></span>
            <?php if ($kinds[$i['kind']] ?? ''): ?><span class="sub"><?= e($kinds[$i['kind']]) ?></span><?php endif; ?></span>
            <span class="num"><?= $m($i['total_minor']) ?></span></div>
        <?php endforeach; ?>
      </div>
      <div class="sums">
        <?php if ((int) $o['shipping_minor'] || (int) $o['discount_minor'] || (int) $o['tax_minor']): ?>
          <div><span>Subtotal</span><span class="num"><?= $m($o['subtotal_minor']) ?></span></div>
          <?php if ((int) $o['shipping_minor']): ?><div><span>Delivery</span><span class="num"><?= $m($o['shipping_minor']) ?></span></div><?php endif; ?>
          <?php if ((int) $o['discount_minor']): ?><div><span>Discount<?= $o['coupon'] !== '' ? ' <span class="tag">' . e($o['coupon']) . '</span>' : '' ?></span><span class="num">−<?= $m($o['discount_minor']) ?></span></div><?php endif; ?>
          <?php if ((int) $o['tax_minor']): ?><div><span><?= e(\Venturi\Tax::label(json_col($o['tax']), [])) ?></span><span class="num"><?= $m($o['tax_minor']) ?></span></div><?php endif; ?>
        <?php endif; ?>
        <div class="tot"><span>Total</span><span class="num"><?= $m($o['total_minor']) ?></span></div>
        <div class="muted"><span><?= $o['status'] === 'refunded' ? 'Paid, then refunded' : 'Paid' ?></span><span class="num"><?= $m($o['paid_minor']) ?></span></div>
      </div>
    </section>

    <?php if ($o['instructions'] !== ''): ?>
    <section class="card">
      <div class="card-head"><div><h2 class="h3">What the buyer was told</h2><div class="sub">On their thank-you page and in their email. Change it in Payments.</div></div></div>
      <div class="card-body"><p class="pre"><?= e($o['instructions']) ?></p></div>
    </section>
    <?php endif; ?>

    <section class="card">
      <div class="card-head"><h2 class="h3">Payments</h2></div>
      <div class="rows">
        <?php foreach ($payments as $p): $pd = $at($p['paid_at'] ?: $p['created_at']); ?>
          <div class="r">
            <span class="grow"><span class="title"><?= e($payKinds[$p['kind']] ?? ucfirst($p['kind'])) ?> · <?= e(Packages::get($p['gateway'])['name'] ?? ($p['gateway'] === 'free' ? 'Free' : $p['gateway'])) ?></span>
              <span class="sub"><?= e($pd->format('j M, H:i')) ?><?= $p['reference'] && $p['reference'] !== 'manual' ? ' · <span class="mono">' . e($p['reference']) . '</span>' : '' ?></span></span>
            <span class="pill <?= e($payTone[$p['status']] ?? 'plain') ?>"><?= e($payLabel[$p['status']] ?? $p['status']) ?></span>
            <span class="num"><?= $m($p['amount_minor']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2 class="h3">What happened</h2></div>
      <ol class="timeline">
        <?php foreach ($events as $ev): ?>
          <li><span class="dot"><?= icon($ev['i'], 'sm') ?></span><span class="what"><?= e($ev['text']) ?><?= !empty($ev['by']) ? ' <span class="muted">by ' . e($ev['by']) . '</span>' : '' ?></span>
            <time class="muted small" datetime="<?= e($ev['t']) ?>Z"><?= e($at($ev['t'])->format('j M, H:i')) ?></time></li>
        <?php endforeach; ?>
      </ol>
    </section>
  </div>

  <aside class="stack">
    <?php if (!empty($subs)): ?>
    <section class="card">
      <div class="card-head"><h2 class="h3"><?= !empty($o['subscription_id']) ? 'Renewal of' : 'Started' ?></h2></div>
      <div class="rows">
        <?php foreach ($subs as $sb): [$sl, $tone] = \Venturi\Subscriptions::STATUSES[$sb['status']] ?? [$sb['status'], 'plain']; ?>
          <a class="r" href="<?= e(studio_url('subscriptions/' . $sb['id'])) ?>"><span class="thumb"><?= icon('refresh', 'sm') ?></span>
            <span class="grow"><span class="title"><?= e($sb['name']) ?></span><span class="sub"><?= e(\Venturi\Subscriptions::label($sb)) ?> · <?= e(money((int) $sb['amount_minor'] * max(1, (int) $sb['qty']), $sb['currency'])) ?></span></span>
            <span class="pill <?= e($tone) ?>"><?= e($sl) ?></span></a>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>
    <section class="card">
      <div class="card-head"><h2 class="h3">Buyer</h2><?php if ($customer): ?><a class="btn sm ghost" href="<?= e(studio_url('contacts/' . $customer['id'])) ?>">Contact<?= icon('chevron-right', 'sm') ?></a><?php endif; ?></div>
      <div class="card-body stack tight">
        <b style="font-size:16px"><?= e($o['name'] ?: 'No name') ?></b>
        <?php if ($o['email'] !== ''): ?><a class="linkish row" href="mailto:<?= e($o['email']) ?>"><?= icon('mail', 'sm') ?><?= e($o['email']) ?></a><?php endif; ?>
        <?php if ($o['phone'] !== ''): ?><a class="linkish row" href="tel:<?= e($o['phone']) ?>"><?= icon('phone', 'sm') ?><?= e($o['phone']) ?></a><?php endif; ?>
        <?php if ($wa !== ''): ?>
          <a class="btn wa block" href="https://wa.me/<?= e($wa) ?>?text=<?= e(rawurlencode($waText)) ?>" target="_blank" rel="noopener"><?= icon('chat') ?>Message on WhatsApp</a>
        <?php endif; ?>
        <?php if ($customer && (int) $customer['orders_count'] > 1): ?>
          <p class="small muted"><?= (int) $customer['orders_count'] ?> orders · <?= e(money($customer['total_minor'], $o['currency'])) ?> in all</p>
        <?php endif; ?>
      </div>
    </section>

    <?php if ($addrLines): ?>
    <section class="card">
      <div class="card-head"><h2 class="h3">Deliver to</h2>
        <button class="btn sm" type="button" data-copy="#courier" data-copied="Address copied"><?= icon('copy', 'sm') ?>Copy</button></div>
      <div class="card-body"><p class="pre"><?= e(implode("\n", $addrLines)) ?></p>
        <textarea id="courier" hidden readonly><?= e($courier) ?></textarea>
        <?php if ($o['tracking'] !== ''): ?><p class="small row" style="margin-top:12px;gap:6px"><?= icon('truck', 'sm') ?><span>Tracking <span class="mono"><?= e($o['tracking']) ?></span></span></p><?php endif; ?></div>
    </section>
    <?php endif; ?>

    <?= $cards /* modules' cards (studio.order), like booking a courier: HTML the module escaped */ ?>

    <section class="card">
      <div class="card-head"><h2 class="h3">Where they came from</h2></div>
      <div class="card-body">
        <?php $src = array_filter(['Source' => $t['utm_source'] ?? '', 'Medium' => $t['utm_medium'] ?? '', 'Campaign' => $t['utm_campaign'] ?? '', 'Campaign ID' => $t['utm_id'] ?? '', 'Ad' => $t['utm_content'] ?? '', 'Keyword' => $t['utm_term'] ?? ''], fn($v) => $v !== '');
          $clicks = array_keys(array_filter(['Meta ad' => $t['fbc'] ?? '', 'Google ad' => $t['gclid'] ?? '', 'TikTok ad' => $t['ttclid'] ?? ''])); ?>
        <?php if (!$src && !$clicks): ?>
          <p class="muted small">No ad or campaign link. They came straight to the page, or from a link without UTM tags.</p>
        <?php else: ?>
          <dl class="kv">
            <?php foreach ($src as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd><?php endforeach; ?>
            <?php if ($clicks): ?><dt>Click</dt><dd><?= e(implode(', ', $clicks)) ?></dd><?php endif; ?>
          </dl>
        <?php endif; ?>
      </div>
    </section>

    <section class="card">
      <form method="post" action="<?= e(studio_url('orders/' . $o['id'] . '/note')) ?>" data-fetch>
        <?= csrf_field() ?>
        <div class="card-head"><h2 class="h3">Note</h2><button class="btn sm" type="submit">Save</button></div>
        <div class="card-body"><textarea class="textarea" name="notes" rows="3" placeholder="Only your team sees this" aria-label="Note"><?= e((string) $o['notes']) ?></textarea></div>
      </form>
    </section>

    <?php if ($others): ?>
    <section class="card">
      <div class="card-head"><h2 class="h3">Their other orders</h2></div>
      <div class="rows">
        <?php foreach ($others as $x): [$xl, $xt] = O::STATUSES[$x['status']] ?? [$x['status'], 'plain']; ?>
          <a class="r" href="<?= e(studio_url('orders/' . $x['id'])) ?>"><span class="grow"><span class="title">#<?= (int) $x['number'] ?></span><span class="sub"><?= e($at($x['created_at'])->format('j M Y')) ?></span></span>
            <span class="pill <?= e($xt) ?>"><?= e($xl) ?></span><span class="num"><?= $m($x['total_minor']) ?></span></a>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>
  </aside>
</div>

<?php if ($canSend): ?>
<dialog id="send-dlg" aria-labelledby="send-h">
  <form class="dlg" method="post" action="<?= e(studio_url('orders/' . $o['id'] . '/fulfil')) ?>"><?= csrf_field() ?>
    <div class="dlg-head"><div><h2 id="send-h">Mark order #<?= (int) $o['number'] ?> sent</h2><p>Add the courier's tracking number if there is one. You can copy the address from the order.</p></div>
      <button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body"><div class="field"><label for="trk">Tracking number <span class="muted">(optional)</span></label>
      <input class="input mono" id="trk" name="tracking" maxlength="120" autocomplete="off" placeholder="EP123456789MY"></div></div>
    <div class="dlg-foot"><button type="button" class="btn" data-close>Cancel</button><button class="btn primary" type="submit"><?= icon('truck') ?>Mark sent</button></div>
  </form>
</dialog>
<?php endif; ?>

<dialog id="resend-dlg" aria-labelledby="resend-h">
  <form class="dlg" method="post" action="<?= e(studio_url('orders/' . $o['id'] . '/resend')) ?>"><?= csrf_field() ?>
    <div class="dlg-head"><div><h2 id="resend-h">Send the receipt again</h2><p>Fix the address here if the buyer typed it wrong: the order keeps the new one.</p></div>
      <button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body"><div class="field"><label for="rs-email">Email</label><input class="input" id="rs-email" type="email" name="email" required value="<?= e($o['email']) ?>"></div></div>
    <div class="dlg-foot"><button type="button" class="btn" data-close>Cancel</button><button class="btn primary" type="submit"><?= icon('mail') ?>Send</button></div>
  </form>
</dialog>
