<?php
/**
 * @var array $store @var array $p @var \Venturi\PaymentGateway $g @var array $fields @var array $saved @var array $wording
 * @var ?string $ready @var string $note what the last save has to say @var ?bool $here buyers pay right on the order form (null: this method can't) @var string $icon @var string $readme @var string $notify @var string $returnTo
 */
$fits = !$p['currencies'] || in_array($store['currency'], $p['currencies'], true);
$caps = ['redirect' => 'Buyers pay on its own page', 'on_page' => 'Or right on your order form, if you pick that', 'webhook' => 'Confirms payments server to server', 'one_click' => 'One-click upsells (charges the saved card again)', 'refund' => 'Refunds from Studio'];
?>
<div class="page-head">
  <div class="t">
    <a class="crumb" href="<?= e(studio_url('payments')) ?>"><?= icon('arrow-left', 'sm') ?>Payments</a>
    <div class="row" style="gap:14px"><span class="pkg-logo"><?= $icon ?></span><div><h1><?= e($p['name']) ?></h1>
      <span class="muted small"><?= $p['builtin'] ? 'Built in' : 'Uploaded' ?> · version <?= e($p['version']) ?><?= $p['author'] && !$p['builtin'] ? ' · by ' . e($p['author']) : '' ?></span></div></div>
  </div>
  <div class="actions">
    <form method="post" action="<?= e(studio_url('packages/' . $p['id'] . '/toggle')) ?>"><?= csrf_field() ?>
      <?php if ($p['enabled']): ?><button class="btn" type="submit"><?= icon('pause') ?>Turn off</button>
      <?php else: ?><input type="hidden" name="on" value="1"><button class="btn hot" type="submit"<?= $ready !== null ? ' title="Fill in the settings first"' : '' ?>><?= icon('play') ?>Turn on</button><?php endif; ?>
    </form>
  </div>
</div>

<?php if (!$fits): ?>
  <div class="notice warn"><?= icon('alert') ?><div><b><?= e($p['name']) ?> doesn't take <?= e($store['currency']) ?>,</b> this store's currency, so it won't show at this store's checkout. It takes <?= e(implode(', ', $p['currencies'])) ?>.</div></div>
<?php elseif ($p['enabled'] && $ready !== null): ?>
  <div class="notice warn"><?= icon('alert') ?><div><b>Not at checkout yet.</b> <?= e($ready) ?></div></div>
<?php elseif ($p['enabled']): ?>
  <div class="notice ok"><?= icon('check-circle') ?><div><b>On.</b> Buyers see it on every order form in <?= e($store['currency']) ?><?= $g->isTest() || $p['id'] === 'test-pay' ? ', in test mode: no real money moves' : '' ?>.<?= $here === null ? '' : ($here ? ' They pay right there.' : ' They pay on ' . e($p['name']) . '\'s own page.') ?></div></div>
<?php endif; ?>
<?php if ($note !== '' && $ready === null): ?>
  <div class="notice warn"><?= icon('alert') ?><div><b>From your last save.</b> <?= e($note) ?></div></div>
<?php endif; ?>

<div class="grid side-r">
  <form class="card" method="post" action="<?= e(studio_url('payments/' . $p['id'])) ?>" autocomplete="off"><?= csrf_field() ?>
    <div class="card-head"><div><h2 class="h3">Settings</h2><div class="sub">Keys are stored encrypted and never shown again.</div></div></div>
    <div class="card-body stack">
      <?php if (!$fields): ?><p class="muted">Nothing to set up.</p><?php endif; ?>
      <?= render('partials/pkg-fields', ['fields' => $fields, 'saved' => $saved]) ?>
      <div class="sep-line"></div>
      <div><h3>On the order form</h3><p class="small muted" style="margin-top:4px">Leave empty to use the standard words in the store's language.</p></div>
      <?php foreach ($wording as $k => [$label, $default, $help]): ?>
        <div class="field"><label for="w-<?= e($k) ?>"><?= e($label) ?></label>
          <input class="input" id="w-<?= e($k) ?>" name="<?= e($k) ?>" value="<?= e((string) ($saved[$k] ?? '')) ?>" placeholder="<?= e($default) ?>" maxlength="<?= $k === 'label' ? 60 : 120 ?>">
          <span class="help"><?= e($help) ?></span></div>
      <?php endforeach; ?>
    </div>
    <div class="card-foot"><button class="btn primary" type="submit"><?= icon('check') ?>Save</button></div>
  </form>

  <aside class="stack">
    <?php if (in_array('fixed_return', $p['capabilities'], true)): ?>
    <section class="card">
      <div class="card-head"><div><h2 class="h3">Return address</h2><div class="sub">Paste it in <?= e($p['name']) ?>'s dashboard as the return URL: buyers come back here after paying.</div></div></div>
      <div class="card-body"><div class="copy"><code id="return-url"><?= e($returnTo) ?></code><button class="btn sm ghost icon" type="button" data-copy="#return-url" data-copied="Address copied" aria-label="Copy"><?= icon('copy', 'sm') ?></button></div></div>
    </section>
    <?php endif; ?>
    <?php if (in_array('webhook', $p['capabilities'], true)): ?>
    <section class="card">
      <div class="card-head"><div><h2 class="h3">Notification address</h2><div class="sub">Paste it in <?= e($p['name']) ?>'s dashboard (webhooks or callback URL).</div></div></div>
      <div class="card-body"><div class="copy"><code id="notify-url"><?= e($notify) ?></code><button class="btn sm ghost icon" type="button" data-copy="#notify-url" data-copied="Address copied" aria-label="Copy"><?= icon('copy', 'sm') ?></button></div>
        <p class="small muted" style="margin-top:10px">It confirms payments even when a buyer closes the page before coming back.</p></div>
    </section>
    <?php endif; ?>

    <section class="card">
      <div class="card-head"><h2 class="h3">What it does</h2></div>
      <div class="card-body stack tight">
        <p class="small"><?= e($p['description']) ?></p>
        <ul class="ticks">
          <?php if ($p['offline']): ?><li><?= icon('check', 'sm') ?>Order is placed as "To be paid"; you mark it paid</li><?php endif; ?>
          <?php foreach ($caps as $c => $label): if (in_array($c, $p['capabilities'], true)): ?><li><?= icon('check', 'sm') ?><?= e($label) ?></li><?php endif; endforeach; ?>
          <li><?= icon('globe', 'sm') ?><?= $p['currencies'] ? e(implode(', ', $p['currencies'])) : 'Any currency' ?></li>
        </ul>
        <?php if ($p['homepage']): ?><a class="linkish small" href="<?= e($p['homepage']) ?>" target="_blank" rel="noopener"><?= e(parse_url($p['homepage'], PHP_URL_HOST) ?: $p['homepage']) ?></a><?php endif; ?>
      </div>
    </section>

    <?php if ($readme !== ''): ?>
    <section class="card">
      <div class="card-head"><h2 class="h3">How to set it up</h2></div>
      <div class="card-body"><div class="readme md small"><?= \Venturi\Markdown::html((string) preg_replace('/^\s*#\s[^\n]*\n/', '', $readme)) ?></div></div>
    </section>
    <?php endif; ?>

    <section class="card">
      <div class="card-body row wraps">
        <a class="btn sm" href="<?= e(studio_url('packages/' . $p['id'] . '/export')) ?>"><?= icon('download', 'sm') ?>Download as zip</a>
        <?php if (!$p['builtin']): ?>
          <form method="post" action="<?= e(studio_url('packages/' . $p['id'] . '/remove')) ?>" data-confirm="Remove <?= e($p['name']) ?>? Its settings are deleted too." data-confirm-ok="Remove"><?= csrf_field() ?>
            <button class="btn sm danger" type="submit"><?= icon('trash', 'sm') ?>Remove</button></form>
        <?php endif; ?>
      </div>
    </section>
  </aside>
</div>
