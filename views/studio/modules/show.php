<?php
/** @var array $store @var array $p @var array $fields @var array $saved @var bool $perStore @var ?string $ready @var string $icon @var string $panel @var string $readme */
?>
<div class="page-head">
  <div class="t">
    <a class="crumb" href="<?= e(studio_url('modules')) ?>"><?= icon('arrow-left', 'sm') ?>Modules</a>
    <div class="row" style="gap:14px"><span class="pkg-logo"><?= $icon ?></span><div><h1><?= e($p['name']) ?></h1>
      <span class="muted small"><?= $p['builtin'] ? 'Built in' : 'Uploaded' ?> · version <?= e($p['version']) ?><?= $p['author'] && !$p['builtin'] ? ' · by ' . e($p['author']) : '' ?></span></div></div>
  </div>
  <div class="actions">
    <form method="post" action="<?= e(studio_url('packages/' . $p['id'] . '/toggle')) ?>"><?= csrf_field() ?>
      <?php if ($p['enabled']): ?><button class="btn" type="submit"><?= icon('pause') ?>Turn off</button>
      <?php else: ?><input type="hidden" name="on" value="1"><button class="btn hot" type="submit"><?= icon('play') ?>Turn on</button><?php endif; ?>
    </form>
  </div>
</div>

<?php if ($p['enabled'] && $ready !== null): ?>
  <div class="notice warn"><?= icon('alert') ?><div><b>Not working yet.</b> <?= e($ready) ?></div></div>
<?php elseif ($p['enabled']): ?>
  <div class="notice ok"><?= icon('check-circle') ?><div><b>On.</b> <?= $perStore ? 'Set up and working for ' . e($store['name']) . '.' : 'Set up and working.' ?></div></div>
<?php endif; ?>

<div class="grid side-r">
  <div class="stack">
    <?php if ($fields): ?>
    <form class="card" method="post" action="<?= e(studio_url('modules/' . $p['id'])) ?>" autocomplete="off" data-dirty><?= csrf_field() ?>
      <div class="card-head"><div><h2 class="h3">Settings<?= $perStore ? ' for ' . e($store['name']) : '' ?></h2><div class="sub"><?= $perStore ? 'Each store keeps its own: switch stores at the top left to set another. ' : '' ?><?= array_filter($fields, fn($f) => ($f['type'] ?? '') === 'secret') ? 'Keys are stored encrypted and never shown again.' : '' ?></div></div></div>
      <div class="card-body stack"><?= render('partials/pkg-fields', ['fields' => $fields, 'saved' => $saved]) ?></div>
      <div class="card-foot"><span class="small muted" data-dirty-note hidden>Unsaved changes</span><button class="btn primary" type="submit"><?= icon('check') ?>Save</button></div>
    </form>
    <?php endif; ?>
    <?= $panel ?>
    <?php if (!$p['enabled'] && !$fields): ?>
      <div class="card card-body"><p class="muted">Nothing to set up. Turn it on to use it.</p></div>
    <?php endif; ?>
  </div>

  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2 class="h3">What it does</h2></div>
      <div class="card-body stack tight"><p class="small"><?= e($p['description']) ?></p>
        <?php if ($p['homepage']): ?><a class="linkish small" href="<?= e($p['homepage']) ?>" target="_blank" rel="noopener"><?= e(parse_url($p['homepage'], PHP_URL_HOST) ?: $p['homepage']) ?></a><?php endif; ?></div>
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
