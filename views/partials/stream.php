<?php
/**
 * The flow drawn as a stream: its height at each step is the number of visitors who reached it.
 * Wide and blue where people arrive, narrow and hot where they pay. With no visitors yet, a faint
 * dashed outline shows the shape of the flow (no numbers are made up).
 *
 * @var array $counts  visitors per step, in order (ints; may be all 0)
 * @var int   $w, $h   drawing size (viewBox), defaults 600 × 120
 * @var bool  $dots    mark each step
 */
$w = $w ?? 600;
$h = $h ?? 120;
$n = max(1, count($counts));
$max = max(1, ...array_map('intval', $counts ?: [0]));
$ghost = array_sum($counts ?: [0]) === 0;
$pad = $pad ?? 14;
$mid = $h / 2;
$xs = [];
$hs = [];
for ($i = 0; $i < $n; $i++) {
    $xs[] = $n === 1 ? $w / 2 : $pad + $i * ($w - 2 * $pad) / ($n - 1);
    // Ghost: a gentle taper. Data: visitors, with a minimum so a step with few still shows.
    $hs[] = $ghost ? ($mid - 10) * (1 - 0.62 * ($n === 1 ? 0 : $i / ($n - 1))) : max(2.5, ($mid - 8) * ((int) ($counts[$i] ?? 0)) / $max);
}
// Extend to the edges so the stream flows in and out.
array_unshift($xs, 0);
array_unshift($hs, $hs[0]);
$xs[] = $w;
$hs[] = end($hs);
$top = 'M' . $xs[0] . ',' . round($mid - $hs[0], 2);
$bot = '';
for ($i = 1, $c = count($xs); $i < $c; $i++) {
    $cx = ($xs[$i - 1] + $xs[$i]) / 2;
    $top .= sprintf(' C%.1f,%.2f %.1f,%.2f %.1f,%.2f', $cx, $mid - $hs[$i - 1], $cx, $mid - $hs[$i], $xs[$i], $mid - $hs[$i]);
}
$bot = sprintf(' L%.1f,%.2f', $xs[$c - 1], $mid + $hs[$c - 1]);
for ($i = $c - 1; $i > 0; $i--) {
    $cx = ($xs[$i - 1] + $xs[$i]) / 2;
    $bot .= sprintf(' C%.1f,%.2f %.1f,%.2f %.1f,%.2f', $cx, $mid + $hs[$i], $cx, $mid + $hs[$i - 1], $xs[$i - 1], $mid + $hs[$i - 1]);
}
$gid = 'sg' . bin2hex(random_bytes(3));
?>
<svg class="stream-svg<?= isset($class) ? ' ' . e($class) : '' ?>"<?= isset($style) ? ' style="' . e($style) . '"' : '' ?> viewBox="0 0 <?= $w ?> <?= $h ?>" preserveAspectRatio="none" aria-hidden="true">
  <defs><linearGradient id="<?= $gid ?>" x1="0" x2="1"><stop offset="0" stop-color="var(--blue)"/><stop offset=".55" stop-color="#9b6bff"/><stop offset="1" stop-color="var(--coral)"/></linearGradient></defs>
  <?php if ($ghost): ?>
    <path d="<?= $top . $bot ?> Z" fill="none" stroke="var(--line-2)" stroke-width="1.5" stroke-dasharray="5 5" vector-effect="non-scaling-stroke"/>
  <?php else: ?>
    <path d="<?= $top . $bot ?> Z" fill="url(#<?= $gid ?>)" opacity=".9"/>
    <path d="<?= $top ?>" fill="none" stroke="rgba(255,255,255,.35)" stroke-width="1" vector-effect="non-scaling-stroke"/>
  <?php endif; ?>
  <?php if (!empty($dots)): foreach (array_slice($xs, 1, -1) as $x): ?>
    <line x1="<?= round($x, 1) ?>" x2="<?= round($x, 1) ?>" y1="6" y2="<?= $h - 6 ?>" stroke="var(--line-2)" stroke-width="1" stroke-dasharray="2 4" vector-effect="non-scaling-stroke"/>
  <?php endforeach; endif; ?>
</svg>
