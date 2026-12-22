<?php
/** @var array $store @var array $list @var array $problems */
$caps = ['on_page' => 'On your order form', 'one_click' => 'One-click upsells', 'refund' => 'Refunds'];
$on = array_filter($list, fn($p) => $p['enabled']);
$offerable = array_filter($on, fn($p) => $p['fits'] && $p['ready'] === null);
$testing = array_filter($offerable, fn($p) => $p['id'] === 'test-pay' || $p['test']);
?>
<div class="page-head">
  <div class="t"><span class="label"><?= e($store['name']) ?> · <?= e($store['currency']) ?></span><h1>Payments</h1></div>
  <div class="actions">
    <a class="btn" href="<?= e(studio_url('payments/ai')) ?>"><?= icon('sparkle') ?>Make one with AI</a>
    <button class="btn primary" type="button" data-open="upload-dlg"><?= icon('upload') ?>Upload a payment method</button>
  </div>
</div>

<?php if (!$offerable): ?>
  <div class="notice warn"><?= icon('alert') ?><div><b>Buyers can't pay yet.</b> Turn on at least one method below that takes <?= e($store['currency']) ?>, and fill in its keys. Cash on delivery and bank transfer need no account anywhere.</div></div>
<?php elseif (count($testing) === count($offerable)): ?>
  <div class="notice warn"><?= icon('alert') ?><div><b>Only test payments are on.</b> No real money comes in until a method in live mode is on.</div></div>
<?php endif; ?>
<?php foreach ($problems as $folder => $msg): ?>
  <div class="notice bad"><?= icon('alert') ?><div><b><?= e($folder) ?>:</b> <?= e($msg) ?></div></div>
<?php endforeach; ?>

<?php
$other = array_filter($list, fn($p) => !$p['fits']);
$card = function (string $id, array $p) use ($store, $caps): void {
    $state = !$p['enabled'] ? null : (!$p['fits'] ? ['warn', 'Not for ' . $store['currency']] : ($p['ready'] !== null ? ['warn', 'Needs setup'] : ($p['test'] || $id === 'test-pay' ? ['hot', 'Test mode'] : ['ok', 'Taking payments']))); ?>
    <article class="pkg<?= $p['enabled'] ? ' on' : '' ?><?= !$p['fits'] ? ' dim' : '' ?>">
      <a class="stretch" href="<?= e(studio_url('payments/' . $id)) ?>" aria-label="<?= e($p['name']) ?> settings"></a>
      <div class="top"><span class="logo"><?= $p['icon'] ?></span>
        <div><div class="name"><?= e($p['name']) ?></div><div class="by"><?= $p['builtin'] ? 'Built in' : 'Uploaded · ' . e($p['author'] ?: 'v' . $p['version']) ?></div></div></div>
      <p><?= e($p['description']) ?></p>
      <div class="chips">
        <?php if ($p['offline']): ?><span class="tag">No online payment</span><?php endif; ?>
        <?php foreach ($caps as $c => $label): if (in_array($c, $p['capabilities'], true)): ?><span class="tag"><?= e($label) ?></span><?php endif; endforeach; ?>
        <span class="tag" title="<?= e($p['currencies'] ? implode(', ', $p['currencies']) : 'Any currency') ?>"><?= $p['currencies'] ? (count($p['currencies']) > 4 ? count($p['currencies']) . ' currencies' : e(implode(' ', $p['currencies']))) : 'Any currency' ?></span>
      </div>
      <div class="foot">
        <?php if ($state): ?><span class="pill <?= e($state[0]) ?>"><?= e($state[1]) ?></span><?php elseif (!$p['fits']): ?><span class="small muted">Not for <?= e($store['currency']) ?></span><?php else: ?><span class="small muted">Off</span><?php endif; ?>
        <form method="post" action="<?= e(studio_url('packages/' . $id . '/toggle')) ?>" data-fetch data-reload><?= csrf_field() ?>
          <label class="switch" title="<?= $p['enabled'] ? 'Turn off' : 'Turn on' ?>"><input type="checkbox" name="on" value="1"<?= $p['enabled'] ? ' checked' : '' ?> data-autosubmit aria-label="<?= e($p['name']) ?> on or off"><span class="track"></span></label>
        </form>
      </div>
    </article>
<?php }; ?>

<div class="pkgs">
  <?php foreach ($list as $id => $p) { if ($p['fits']) { $card($id, $p); } } ?>
  <button class="pkg add" type="button" data-open="upload-dlg">
    <span class="logo"><?= icon('upload') ?></span>
    <span class="name">Your own payment method</span>
    <span class="small muted">Any service with an API: upload it as a zip. No coding? Have an AI write it from the blueprint.</span>
  </button>
</div>

<?php if ($other): ?>
<h2 class="h3 group-h">For other currencies</h2>
<p class="small muted group-note">These don't take <?= e($store['currency']) ?>, so <?= e($store['name']) ?>'s buyers won't see them. They show in stores that sell in one of their currencies.</p>
<div class="pkgs">
  <?php foreach ($other as $id => $p) { $card($id, $p); } ?>
</div>
<?php endif; ?>

<dialog id="upload-dlg" aria-labelledby="up-h">
  <form class="dlg" method="post" action="<?= e(studio_url('packages/upload')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
    <input type="hidden" name="type" value="payment">
    <div class="dlg-head"><div><h2 id="up-h">Upload a payment method</h2><p>A .zip with venturi.json, gateway.php and icon.svg. It's checked before anything is installed, and starts switched off.</p></div>
      <button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <label class="drop"><input type="file" name="package" accept=".zip,application/zip" required><?= icon('upload', 'lg') ?><span data-file-name><b>Drop the .zip here</b> or click to choose</span></label>
      <p class="small muted">Uploading the same id again updates it and keeps its settings. Only upload packages you trust: they run on your server. <a class="linkish" href="<?= e(studio_url('payments/ai')) ?>">How to make one</a></p>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close>Cancel</button><button class="btn primary" type="submit"><?= icon('upload') ?>Check and install</button></div>
  </form>
</dialog>
