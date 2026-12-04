<?php
/**
 * The frame of every email a store sends: its logo or name, a thin bar in its accent colour, the
 * title, the body, a quiet footer. Tables and inline styles, because that is what mail apps read.
 * @var array $store @var array $theme @var string $title @var string $body @var string $footer
 */
use Venturi\Media;
use Venturi\Publisher;
use Venturi\Theme;

$accent = $theme['accent'];
$accentText = Theme::contrast($accent, '#ffffff') >= 4.5 ? $accent : Theme::mix($accent, '#000000', 0.35);
$logo = ($store['logo'] ?? '') !== '' ? Publisher::origin($store) . Media::url($store['logo'], 480) : '';
$font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
$footer = $footer !== '' ? $footer : e($store['name']) . (($store['email'] ?? '') !== '' ? ' · ' . e($store['email']) : '');
?><!doctype html>
<html lang="<?= e($store['locale'] ?: 'en') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title><?= e(strip_tags($title)) ?></title>
<style>
  a { color: <?= e($accentText) ?>; }
  .vt-btn a { color: <?= e(Theme::readableOn($accent)) ?> !important; text-decoration: none; }
  @media (max-width: 620px) { .vt-pad { padding-left: 22px !important; padding-right: 22px !important; } .vt-h1 { font-size: 24px !important; } }
</style>
</head>
<body style="margin:0;padding:0;background:#f3f2ee;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;"><?= e(strip_tags($title)) ?></div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f2ee;">
  <tr><td align="center" style="padding:32px 12px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;">
      <tr><td style="padding:0 6px 18px;font:700 15px/1.3 <?= $font ?>;color:#15161a;">
        <?php if ($logo !== ''): ?>
          <img src="<?= e($logo) ?>" alt="<?= e($store['name']) ?>" height="36" style="height:36px;width:auto;border:0;display:block;">
        <?php else: ?>
          <?= e($store['name']) ?>
        <?php endif; ?>
      </td></tr>
      <tr><td style="background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e6e3da;">
        <div style="height:4px;background:<?= e($accent) ?>;line-height:4px;font-size:0;">&nbsp;</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
          <tr><td class="vt-pad" style="padding:34px 40px 8px;">
            <h1 class="vt-h1" style="margin:0;font:800 28px/1.2 <?= $font ?>;letter-spacing:-0.02em;color:#15161a;"><?= e($title) ?></h1>
          </td></tr>
          <tr><td class="vt-pad" style="padding:8px 40px 36px;font:16px/1.6 <?= $font ?>;color:#33353b;">
            <?= $body ?>
          </td></tr>
        </table>
      </td></tr>
      <tr><td style="padding:18px 6px 0;font:13px/1.5 <?= $font ?>;color:#6b6e76;"><?= $footer ?></td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
