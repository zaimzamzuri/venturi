<?php
/** @var array $store @var array $list @var array $problems */
$order = ['Ads and tracking', 'Selling', 'Connect', 'More'];
$groups = [];
foreach ($list as $id => $p) {
    $groups[in_array($p['group'], $order, true) ? $p['group'] : 'More'][$id] = $p;
}
uksort($groups, fn($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
$on = count(array_filter($list, fn($p) => $p['enabled']));
?>
<div class="page-head">
  <div class="t"><span class="label"><?= $on ?> of <?= count($list) ?> on</span><h1>Modules</h1>
    <span class="muted small">Extra features, each off until you need it. A module that's off isn't even loaded, so it never slows a page.</span></div>
  <div class="actions"><button class="btn primary" type="button" data-open="upload-dlg"><?= icon('upload') ?>Upload a module</button></div>
</div>

<?php foreach ($problems as $folder => $msg): ?>
  <div class="notice bad"><?= icon('alert') ?><div><b><?= e($folder) ?>:</b> <?= e($msg) ?></div></div>
<?php endforeach; ?>

<?php foreach ($groups as $group => $items): ?>
<h2 class="h3 group-h"><?= e($group) ?></h2>
<div class="pkgs">
  <?php foreach ($items as $id => $p):
    $state = !$p['enabled'] ? null : ($p['ready'] !== null ? ['warn', 'Needs setup'] : ['ok', 'On']); ?>
    <article class="pkg<?= $p['enabled'] ? ' on' : '' ?>">
      <a class="stretch" href="<?= e(studio_url('modules/' . $id)) ?>" aria-label="<?= e($p['name']) ?> settings"></a>
      <div class="top"><span class="logo"><?= $p['icon'] ?></span>
        <div><div class="name"><?= e($p['name']) ?></div><div class="by"><?= $p['builtin'] ? 'Built in' : 'Uploaded · ' . e($p['author'] ?: 'v' . $p['version']) ?></div></div></div>
      <p><?= e($p['description']) ?></p>
      <div class="foot">
        <?php if ($state): ?><span class="pill <?= e($state[0]) ?>"><?= e($state[1]) ?></span><?php else: ?><span class="small muted">Off</span><?php endif; ?>
        <form method="post" action="<?= e(studio_url('packages/' . $id . '/toggle')) ?>" data-fetch data-reload><?= csrf_field() ?>
          <label class="switch" title="<?= $p['enabled'] ? 'Turn off' : 'Turn on' ?>"><input type="checkbox" name="on" value="1"<?= $p['enabled'] ? ' checked' : '' ?> data-autosubmit aria-label="<?= e($p['name']) ?> on or off"><span class="track"></span></label>
        </form>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php endforeach; ?>

<div class="pkgs" style="margin-top:14px">
  <button class="pkg add" type="button" data-open="upload-dlg">
    <span class="logo"><?= icon('upload') ?></span>
    <span class="name">Your own module</span>
    <span class="small muted">A zip with venturi.json, module.php and icon.svg. docs/MODULES.md lists every hook it can use.</span>
  </button>
</div>

<dialog id="upload-dlg" aria-labelledby="up-h">
  <form class="dlg" method="post" action="<?= e(studio_url('packages/upload')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
    <input type="hidden" name="type" value="module">
    <div class="dlg-head"><div><h2 id="up-h">Upload a module</h2><p>It's checked before anything is installed, and starts switched off.</p></div>
      <button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <label class="drop"><input type="file" name="package" accept=".zip,application/zip" required><?= icon('upload', 'lg') ?><span data-file-name><b>Drop the .zip here</b> or click to choose</span></label>
      <p class="small muted">Uploading the same id again updates it and keeps its settings. Only upload modules you trust: they run on your server.</p>
    </div>
    <div class="dlg-foot"><button type="button" class="btn" data-close>Cancel</button><button class="btn primary" type="submit"><?= icon('upload') ?>Check and install</button></div>
  </form>
</dialog>
