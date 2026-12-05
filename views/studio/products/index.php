<?php
/** @var array $store @var array $products @var string $q */
use Venturi\Media;

$cur = $store['currency'];
$kinds = ['physical' => ['truck', 'Shipped'], 'digital' => ['download', 'Download'], 'service' => ['calendar', 'Service']];
?>
<div class="page-head">
  <div class="t"><span class="label"><?= e($store['name']) ?></span><h1>Products</h1></div>
  <div class="actions">
    <?php if ($products || $q !== ''): ?>
      <form method="get" class="search-box" role="search"><?= icon('search', 'sm') ?><input class="input" name="q" value="<?= e($q) ?>" placeholder="Find a product" aria-label="Find a product"></form>
    <?php endif; ?>
    <a class="btn hot" href="<?= e(studio_url('products/new')) ?>"><?= icon('plus') ?>New product</a>
  </div>
</div>

<?php if (!$products && $q === ''): ?>
  <div class="card">
    <div class="empty">
      <svg class="art" viewBox="0 0 180 96" aria-hidden="true">
        <rect x="18" y="22" width="52" height="62" rx="10" fill="var(--blue-wash)" stroke="var(--blue)" stroke-width="1.5"/>
        <rect x="64" y="12" width="52" height="72" rx="10" fill="var(--surface)" stroke="var(--line-2)" stroke-width="1.5"/>
        <rect x="110" y="26" width="52" height="58" rx="10" fill="var(--coral-wash)" stroke="var(--coral)" stroke-width="1.5"/>
        <circle cx="90" cy="40" r="11" fill="none" stroke="var(--ink)" stroke-width="1.5"/><path d="M76 70h28" stroke="var(--ink)" stroke-width="1.5" stroke-linecap="round"/>
      </svg>
      <h3>Add what you sell</h3>
      <p>A product is a name, a price and a picture. Shipped goods, downloads or services. Use it in any flow: as the main offer, a bump or an upsell.</p>
      <a class="btn hot" href="<?= e(studio_url('products/new')) ?>"><?= icon('plus') ?>Add your first product</a>
    </div>
  </div>
<?php elseif (!$products): ?>
  <div class="card"><div class="empty compact"><p>Nothing matches “<?= e($q) ?>”.</p><a class="btn sm" href="<?= e(studio_url('products')) ?>">Show all</a></div></div>
<?php else: ?>
  <div class="prods">
    <?php foreach ($products as $p): [$ki, $kt] = $kinds[$p['kind']] ?? $kinds['physical']; ?>
      <a class="prod<?= $p['active'] ? '' : ' off' ?>" href="<?= e(studio_url('products/' . $p['id'])) ?>">
        <span class="pic"><?php if ($p['image']): ?><img src="<?= e(Media::url($p['image'], 480)) ?>" alt="" loading="lazy"><?php else: ?><?= icon('image', 'lg') ?><?php endif; ?>
          <?php if (!$p['active']): ?><span class="pill plain flag">Hidden</span><?php elseif ($p['stock'] !== null && (int) $p['stock'] <= 0): ?><span class="pill bad flag">Sold out</span><?php endif; ?></span>
        <span class="body">
          <b class="name"><?= e($p['name']) ?></b>
          <span class="price"><span class="num"><?= e(money($p['price_minor'], $cur)) ?></span><?php if ($p['compare_minor']): ?><s class="faint num"><?= e(money($p['compare_minor'], $cur)) ?></s><?php endif; ?><?php if (\Venturi\Subscriptions::repeats($p)): ?><span class="small muted"> · <?= e(\Venturi\Subscriptions::label($p)) ?></span><?php endif; ?></span>
          <span class="meta"><span><?= icon($ki, 'sm') ?><?= e($kt) ?></span>
            <?php if ($p['stock'] !== null): ?><span><?= (int) $p['stock'] ?> in stock</span><?php endif; ?>
            <span><?= (int) $p['sold'] ?> sold</span></span>
        </span>
      </a>
    <?php endforeach; ?>
    <a class="prod new" href="<?= e(studio_url('products/new')) ?>"><span class="plus"><?= icon('plus') ?></span><b>New product</b></a>
  </div>
<?php endif; ?>
