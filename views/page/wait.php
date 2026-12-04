<?php
/**
 * "Confirming your payment": shown while the payment service hasn't told us yet. Checks again by
 * itself every 3 seconds (a Refresh header, no script needed). In the store's own colours and words.
 * @var array $store @var array $order @var bool $slow @var string $thanks
 */
use Venturi\Theme;
use Venturi\Words;

$t = Theme::merge(is_array($store['theme'] ?? null) ? $store['theme'] : json_col($store['theme'] ?? null));
?><!doctype html>
<html lang="<?= e($store['locale'] ?: 'en') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e(Words::get($store, 'page.wait.title')) ?> · <?= e($store['name']) ?></title>
<style>
  :root { <?= Theme::vars(['font' => 'system'] + $t) ?> }
  * { box-sizing: border-box; }
  body { margin: 0; min-height: 100dvh; display: grid; place-items: center; padding: 24px; background: var(--bg); color: var(--text);
    font: 17px/1.55 var(--font); -webkit-font-smoothing: antialiased; }
  main { width: 100%; max-width: 420px; text-align: center; }
  .ring { width: 64px; height: 64px; margin: 0 auto 26px; position: relative; }
  .ring::before, .ring::after { content: ""; position: absolute; inset: 0; border-radius: 50%; border: 3px solid var(--line); }
  .ring::after { border-color: var(--accent) transparent transparent; animation: spin 0.9s cubic-bezier(.5,.1,.5,.9) infinite; }
  .slow .ring::after { animation: none; border-color: var(--accent); }
  .slow .ring::before { display: none; }
  @keyframes spin { to { transform: rotate(360deg); } }
  @media (prefers-reduced-motion: reduce) { .ring::after { animation-duration: 3s; } }
  .store { font-size: 13px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--muted); margin: 0 0 8px; }
  h1 { font-size: clamp(24px, 6vw, 30px); line-height: 1.15; letter-spacing: -.02em; margin: 0 0 10px; }
  p { margin: 0; color: var(--muted); }
  .num { margin-top: 22px; display: inline-block; padding: 6px 12px; border: 1px solid var(--line); border-radius: 999px; font-size: 14px; color: var(--text); }
  a.go { display: inline-block; margin-top: 26px; padding: 14px 22px; border-radius: var(--radius); background: var(--accent); color: var(--accent-ink);
    font-weight: 700; text-decoration: none; }
  a.go:focus-visible { outline: 3px solid var(--accent-text); outline-offset: 3px; }
</style>
</head>
<body<?= $slow ? ' class="slow"' : '' ?>>
<main role="status" aria-live="polite">
  <div class="ring" aria-hidden="true"></div>
  <p class="store"><?= e($store['name']) ?></p>
  <h1><?= e(Words::get($store, 'page.wait.title')) ?></h1>
  <p><?= e(Words::get($store, $slow ? 'page.wait.slow' : 'page.wait.text')) ?></p>
  <span class="num"><?= e(\Venturi\Lang::t('Order', $store)) ?> #<?= e($order['number']) ?></span>
  <?php if ($slow && $thanks !== ''): ?>
    <div><a class="go" href="<?= e($thanks) ?>"><?= e(\Venturi\Lang::t('Continue', $store)) ?></a></div>
  <?php endif; ?>
</main>
</body>
</html>
