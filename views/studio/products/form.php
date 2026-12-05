<?php
/** @var array $store @var array $p @var array $usedIn */
use Venturi\Media;
use Venturi\Money;

$cur = $store['currency'];
$v = fn(string $k, $d = '') => old($k, $d);
$price = $p['id'] ? Money::major((int) $p['price_minor'], $cur) : '';
$compare = $p['compare_minor'] ? Money::major((int) $p['compare_minor'], $cur) : '';
$kind = $v('kind', $p['kind']);
$tax = \Venturi\Tax::of($store);
$own = $p['tax_bp'] ?? null;
$taxPick = $v('tax', $own === null ? 'store' : ((int) $own === 0 ? 'none' : 'own'));
?>
<div class="page-head">
  <div class="t">
    <a class="crumb" href="<?= e(studio_url('products')) ?>"><?= icon('arrow-left', 'sm') ?>Products</a>
    <h1><?= e($p['id'] ? $p['name'] : 'New product') ?></h1>
  </div>
  <?php if ($p['id']): ?>
  <div class="actions">
    <form method="post" action="<?= e(studio_url('products/' . $p['id'] . '/delete')) ?>" data-confirm="Remove <?= e($p['name']) ?>? Pages that sell it stop showing it. Past orders keep their details." data-confirm-ok="Remove">
      <?= csrf_field() ?><button class="btn ghost danger" type="submit"><?= icon('trash', 'sm') ?>Remove</button></form>
  </div>
  <?php endif; ?>
</div>

<form method="post" action="<?= e(studio_url('products' . ($p['id'] ? '/' . $p['id'] : ''))) ?>" enctype="multipart/form-data" class="grid side-r" data-guard>
  <?= csrf_field() ?>
  <div class="stack">
    <section class="card pad stack">
      <div class="field"><label for="name">Name</label><input class="input big" id="name" name="name" value="<?= e($v('name', $p['name'])) ?>" maxlength="160" required placeholder="Glow Serum 30 ml" autofocus></div>
      <div class="form-grid">
        <div class="field"><label for="price">Price</label>
          <div class="affix"><span><?= e(Money::symbol($cur)) ?></span><input class="input num" id="price" name="price" inputmode="decimal" value="<?= e($v('price', $price)) ?>" placeholder="<?= e(Money::major(4990, $cur)) ?>" required></div></div>
        <div class="field"><label for="compare">Was <span class="faint">(optional)</span></label>
          <div class="affix"><span><?= e(Money::symbol($cur)) ?></span><input class="input num" id="compare" name="compare" inputmode="decimal" value="<?= e($v('compare', $compare)) ?>" placeholder="<?= e(Money::major(6990, $cur)) ?>"></div>
          <span class="help">Shown crossed out next to the price.</span></div>
      </div>
      <?php if ($tax['on'] || $own !== null): ?>
      <div class="form-grid">
        <div class="field"><label for="tax"><?= e($tax['name']) ?></label><select class="select" id="tax" name="tax" data-show-when="tax">
          <option value="store"<?= $taxPick === 'store' ? ' selected' : '' ?>>The store's rate (<?= e(\Venturi\Tax::pct($tax['rate'])) ?>)</option>
          <option value="none"<?= $taxPick === 'none' ? ' selected' : '' ?>>No tax on this product</option>
          <option value="own"<?= $taxPick === 'own' ? ' selected' : '' ?>>Its own rate</option></select>
          <span class="help"><?= $tax['included'] ? 'The price includes it.' : 'Added to the price at checkout.' ?> Change it in Settings › Store.</span></div>
        <div class="field" data-when="tax=own"><label for="tax_rate">Its rate</label><div class="affix"><input class="input num" id="tax_rate" name="tax_rate" inputmode="decimal" value="<?= e($v('tax_rate', $own ? rtrim(\Venturi\Tax::pct((int) $own), '%') : '')) ?>" placeholder="5"><span>%</span></div></div>
      </div>
      <?php endif; ?>
      <div class="field"><label for="description">Description <span class="faint">(optional)</span></label>
        <textarea class="textarea" id="description" name="description" rows="4" maxlength="5000" placeholder="One or two lines: what it is and why it helps. Shown at checkout and in emails."><?= e($v('description', (string) $p['description'])) ?></textarea></div>
    </section>

    <section class="card pad stack">
      <h3>What kind of product</h3>
      <div class="choices cols-3" role="radiogroup">
        <?php foreach (['physical' => ['truck', 'Shipped', 'Asks for an address'], 'digital' => ['download', 'Download', 'Sends a download link'], 'service' => ['calendar', 'Service', 'Coaching, classes, bookings']] as $k => [$ic, $t, $s]): ?>
          <label class="choice"><input type="radio" name="kind" value="<?= $k ?>"<?= $kind === $k ? ' checked' : '' ?> data-show-when="kind"><span class="ic"><?= icon($ic) ?></span><span class="txt"><b><?= $t ?></b><span><?= $s ?></span></span></label>
        <?php endforeach; ?>
      </div>
      <div class="form-grid" data-when="kind=physical">
        <div class="field"><label for="weight">Weight <span class="faint">(grams, optional)</span></label><input class="input num" id="weight" name="weight" inputmode="numeric" value="<?= e($v('weight', $p['weight_g'] ?? '')) ?>" placeholder="250"><span class="help">Goes to your other tools through the API. The delivery fee is set in Settings › Store.</span></div>
        <div class="field"><label for="sku">SKU <span class="faint">(optional)</span></label><input class="input mono" id="sku" name="sku" value="<?= e($v('sku', $p['sku'])) ?>" maxlength="64"></div>
      </div>
      <div class="stack tight" data-when="kind=digital">
        <?php if ($p['file']): ?>
          <div class="file-row"><?= icon('package') ?><div class="grow"><b><?= e(preg_replace('/^files\/[a-z0-9_-]{11,12}-/', '', $p['file'])) ?></b><span class="small muted">Buyers get a link to this after paying.</span></div>
            <label class="btn ghost sm"><input type="checkbox" name="remove_file" value="1" class="sr">Remove</label></div>
        <?php endif; ?>
        <label class="drop compact"><input type="file" name="file"><?= icon('upload') ?><span><b><?= $p['file'] ? 'Replace the file' : 'Add the file to sell' ?></b> PDF, ZIP, video, audio, e-book…</span></label>
      </div>
    </section>
  </div>

  <aside class="stack">
    <section class="card pad stack tight">
      <h3>Picture</h3>
      <div class="image-field" data-image-field>
        <input type="hidden" name="image" value="<?= e($v('image', $p['image'])) ?>">
        <div class="preview"<?= $p['image'] ? '' : ' hidden' ?>><img src="<?= e(Media::url($p['image'], 960)) ?>" alt=""><button type="button" class="btn icon sm" data-clear aria-label="Remove the picture"><?= icon('x', 'sm') ?></button></div>
        <label class="drop"<?= $p['image'] ? ' hidden' : '' ?>><input type="file" accept="image/*"><?= icon('image', 'lg') ?><span><b>Drop a picture</b> or click to choose. Square works best.</span></label>
      </div>
    </section>
    <section class="card pad stack tight">
      <label class="row between"><span><b>On sale</b><br><span class="small muted">Hidden products can't be bought.</span></span>
        <span class="switch"><input type="checkbox" name="active" value="1"<?= $v('active', $p['active']) ? ' checked' : '' ?>><span class="track"></span></span></label>
      <div class="sep-line"></div>
      <label class="row between"><span><b>Count stock</b><br><span class="small muted">Sells out at zero.</span></span>
        <span class="switch"><input type="checkbox" name="track_stock" value="1" data-show-when="stock"<?= $p['stock'] !== null ? ' checked' : '' ?>><span class="track"></span></span></label>
      <div class="field" data-when="stock"><label for="stock">In stock</label><input class="input num" id="stock" name="stock" inputmode="numeric" value="<?= e($v('stock', $p['stock'] ?? '')) ?>"></div>
    </section>
    <?php if ($usedIn): ?>
      <section class="card pad stack tight"><h3>Sold in</h3>
        <?php foreach ($usedIn as $f): ?><a class="row small" href="<?= e(studio_url('flows/' . $f['id'])) ?>"><?= icon('flows', 'sm') ?><?= e($f['name']) ?></a><?php endforeach; ?>
      </section>
    <?php endif; ?>
    <div class="stack tight sticky-actions">
      <button class="btn primary lg block" type="submit"><?= icon('check') ?><?= $p['id'] ? 'Save' : 'Add product' ?></button>
      <?php if (!$p['id']): ?><button class="btn ghost block" type="submit" name="then" value="new">Add, then another</button><?php endif; ?>
    </div>
  </aside>
</form>
