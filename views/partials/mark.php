<?php
// The Venturi mark: a venturi tube (two walls pinching into a throat) with the flow running through,
// cool blue at the wide end turning hot coral where it speeds up. The tile follows the theme.
$gid = 'vg' . substr(md5((string) mt_rand()), 0, 6);
?>
<svg class="mark" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
  <defs><linearGradient id="<?= $gid ?>" x1="5" y1="0" x2="27" y2="0" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#3d7bff"/><stop offset=".5" stop-color="#ff5a36"/><stop offset="1" stop-color="#ffb39c"/></linearGradient></defs>
  <rect width="32" height="32" rx="9" style="fill:var(--ink)"/>
  <path d="M4.5 8.2c6.8 0 7.9 5.4 11.5 5.4s4.7-5.4 11.5-5.4M4.5 23.8c6.8 0 7.9-5.4 11.5-5.4s4.7 5.4 11.5 5.4" fill="none" style="stroke:var(--on-ink)" stroke-width="2.3" stroke-linecap="round"/>
  <path d="M7 16h18" stroke="url(#<?= $gid ?>)" stroke-width="2.3" stroke-linecap="round"/>
</svg>
