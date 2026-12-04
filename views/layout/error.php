<?php /** @var int $status @var string $title @var string $text @var string $detail */ ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title) ?></title>
<style>
  :root { color-scheme: light dark; --bg: #f6f5f1; --ink: #111216; --muted: #5f636c; --line: #e4e1d8; }
  @media (prefers-color-scheme: dark) { :root { --bg: #0c0d10; --ink: #f2f1ed; --muted: #9a9ea8; --line: #24262e; } }
  body { margin: 0; min-height: 100dvh; display: grid; place-items: center; background: var(--bg); color: var(--ink);
    font: 16px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; padding: 24px; box-sizing: border-box; }
  main { max-width: 460px; text-align: center; }
  .code { font-size: 13px; font-weight: 700; letter-spacing: .12em; color: #b9300f; }
  @media (prefers-color-scheme: dark) { .code { color: #ff8f74; } }
  h1 { font-size: 28px; line-height: 1.15; margin: 10px 0 10px; letter-spacing: -.02em; }
  p { color: var(--muted); margin: 0; }
  .detail { margin-top: 18px; font: 12px/1.5 ui-monospace, monospace; text-align: left; padding: 12px; border: 1px solid var(--line); border-radius: 10px; word-break: break-word; }
  svg { width: 120px; height: 48px; margin: 0 auto 18px; display: block; }
</style>
</head>
<body>
<main>
  <svg viewBox="0 0 120 48" aria-hidden="true"><path d="M4 8c26 0 30 13 56 13s30-13 56-13M4 40c26 0 30-13 56-13s30 13 56 13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" opacity=".5"/><path d="M14 24h92" stroke="#ff5a36" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="3 7"/></svg>
  <div class="code"><?= (int) $status ?></div>
  <h1><?= e($title) ?></h1>
  <?php if ($text !== ''): ?><p><?= e($text) ?></p><?php endif; ?>
  <?php if ($detail !== ''): ?><div class="detail"><?= $detail ?></div><?php endif; ?>
</main>
</body>
</html>
