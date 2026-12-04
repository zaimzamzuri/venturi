<?php
/** @var string $tab @var array $store */
use Venturi\Auth;
use Venturi\Controllers\Settings as C;
?>
<div class="page-head">
  <div class="t"><span class="label"><?= e($store['name']) ?></span><h1>Settings</h1></div>
</div>
<nav class="tabs" aria-label="Settings">
  <?php foreach (C::TABS as $k => [$label, $href, $role]): if (!Auth::can($role)) { continue; } ?>
    <a href="<?= e(studio_url($href)) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
