<?php
/** The sign-in and installer frame: the live stream on the left, a form on the right. @var string $content */
$nonce = csp_nonce();
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');
?><!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'Venturi') ?></title>
<link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('studio.css')) ?>">
<script nonce="<?= $nonce ?>">(function(){try{var t=localStorage.getItem('vt-theme');if(!t)t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';document.documentElement.dataset.theme=t;}catch(e){}})();</script>
</head>
<body>
<div class="gate">
  <section class="art" aria-hidden="true">
    <canvas class="stream" data-stream data-throat="0.6" style="position:absolute;inset:0;width:100%;height:100%"></canvas>
    <div class="brand" style="--ink:#f2f1ed;--on-ink:#111216"><?= render('partials/mark') ?><span class="word">venturi</span></div>
    <div class="pitch">
      <h2>Narrow the path.<br>Speed up the sale.</h2>
      <p>Sales pages, checkout, upsells and orders in one fast, open-source place you own.</p>
    </div>
    <div class="foot">Open source · AGPL-3.0 · v<?= e(VENTURI_VERSION) ?></div>
  </section>
  <section class="form">
    <div class="box"><?= $content ?></div>
  </section>
</div>
<div class="toasts" id="toasts" role="status" aria-live="polite"></div>
<script type="application/json" id="flashes"><?= js_json(INSTALLED ? flashes() : []) ?></script>
<script src="<?= e(asset('stream.js')) ?>" defer></script>
<script src="<?= e(asset('studio.js')) ?>" defer></script>
</body>
</html>
