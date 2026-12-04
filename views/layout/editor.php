<?php
/** @var array $boot @var array $variants @var array $step @var array $flow @var array $variant */
$nonce = csp_nonce();
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; media-src 'self' https:; frame-src 'self' https://www.youtube-nocookie.com https://player.vimeo.com; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'self'");
?><!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<meta name="base" content="<?= e(base_path()) ?>">
<title><?= e($title) ?> · Venturi</title>
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('studio.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('editor.css')) ?>">
<script nonce="<?= $nonce ?>">(function(){try{var t=localStorage.getItem('vt-theme');if(!t)t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';document.documentElement.dataset.theme=t;}catch(e){}})();</script>
</head>
<body class="ed">
<header class="ed-top">
  <a class="btn ghost icon" href="<?= e(studio_url('flows/' . $flow['id'])) ?>" aria-label="Back to the flow" title="Back to the flow"><?= icon('arrow-left') ?></a>
  <div class="ed-title">
    <span class="t"><?= e($step['name']) ?></span>
    <span class="s"><?= e($flow['name']) ?>
      <?php if (count($variants) > 1): ?> ·
        <span class="vers"><?php foreach ($variants as $v): ?><a href="<?= e(studio_url('steps/' . $step['id'] . '/edit?v=' . $v['id'])) ?>"<?= (int) $v['id'] === (int) $variant['id'] ? ' aria-current="page"' : '' ?>><?= e($v['name']) ?></a><?php endforeach; ?></span>
      <?php endif; ?></span>
  </div>
  <span class="spacer"></span>
  <div class="seg" role="group" aria-label="Preview size">
    <button type="button" data-device="desktop" aria-pressed="true" title="Computer"><?= icon('desktop', 'sm') ?></button>
    <button type="button" data-device="phone" aria-pressed="false" title="Phone"><?= icon('phone', 'sm') ?></button>
  </div>
  <div class="ed-hist">
    <button class="btn ghost icon sm" type="button" data-undo disabled aria-label="Undo" title="Undo (Ctrl+Z)"><?= icon('undo', 'sm') ?></button>
    <button class="btn ghost icon sm" type="button" data-redo disabled aria-label="Redo" title="Redo (Ctrl+Shift+Z)"><?= icon('redo', 'sm') ?></button>
  </div>
  <span class="ed-state" data-state aria-live="polite"><?= icon('check-circle', 'sm') ?><span>Saved</span></span>
  <a class="btn ghost sm" href="<?= e($boot['urls']['preview']) ?>" target="_blank" rel="noopener" data-preview-link><?= icon('eye', 'sm') ?><span class="hide-sm">Preview</span></a>
  <button class="btn hot sm" type="button" data-publish><?= icon($boot['flow']['live'] ? 'refresh' : 'check', 'sm') ?><span><?= $boot['flow']['live'] ? 'Publish' : 'Ready' ?></span></button>
</header>

<div class="ed-body">
  <aside class="ed-left" aria-label="Page">
    <div class="ed-tabs" role="tablist">
      <button type="button" role="tab" aria-selected="true" data-tab="blocks">Blocks</button>
      <button type="button" role="tab" aria-selected="false" data-tab="page">Page &amp; look</button>
    </div>
    <div class="ed-pane" data-pane="blocks">
      <ol class="outline" data-outline aria-label="Blocks on this page"></ol>
      <button type="button" class="btn block add-block" data-add-block><?= icon('plus', 'sm') ?>Add a block</button>
      <p class="small faint ed-tip">Click a block in the preview to edit it. Drag blocks in this list to reorder.</p>
    </div>
    <div class="ed-pane" data-pane="page" hidden></div>
  </aside>

  <main class="ed-canvas" data-canvas>
    <div class="ed-frame" data-frame><iframe title="Preview of the page" data-preview></iframe></div>
  </main>

  <aside class="ed-right" aria-label="Selected block" data-inspector></aside>
</div>

<dialog id="block-palette" aria-labelledby="bp-h">
  <div class="dlg wide">
    <div class="dlg-head"><div><h2 id="bp-h">Add a block</h2><p>It goes after the selected block.</p></div><button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body" data-palette-body></div>
  </div>
</dialog>

<dialog id="media-lib" aria-labelledby="ml-h">
  <div class="dlg wide">
    <div class="dlg-head"><div><h2 id="ml-h">Pictures</h2><p>Pick one, or drop a new one here.</p></div><button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <label class="drop compact"><input type="file" accept="image/*" data-lib-upload><?= icon('upload') ?><span><b>Upload a picture</b> JPG, PNG, WebP or GIF</span></label>
      <div class="lib" data-lib></div>
    </div>
  </div>
</dialog>

<div class="toasts" id="toasts" role="status" aria-live="polite"></div>
<script type="application/json" id="flashes">[]</script>
<script type="application/json" id="ed-boot"><?= js_json($boot) ?></script>
<script src="<?= e(asset('studio.js')) ?>" defer></script>
<script src="<?= e(asset('editor.js')) ?>" defer></script>
</body>
</html>
