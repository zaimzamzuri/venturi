<?php
/** @var array $store @var array $flows @var array $steps @var array $stats @var array $sales @var int $range @var array $products */
use Venturi\Flow;
use Venturi\Stats;

$cur = $store['currency'];
$pill = ['live' => '<span class="pill ok">Live</span>', 'paused' => '<span class="pill warn">Paused</span>', 'draft' => '<span class="pill plain">Draft</span>'];
?>
<div class="page-head">
  <div class="t"><span class="label"><?= e($store['name']) ?></span><h1>Flows</h1></div>
  <div class="actions">
    <?php if ($flows): ?>
      <div class="seg" role="group" aria-label="Period">
        <?php foreach ([7 => '7 days', 30 => '30 days', 90 => '90 days'] as $r => $t): ?><a href="<?= e(studio_url('flows?range=' . $r)) ?>"<?= $range === $r ? ' aria-current="page"' : '' ?>><?= $t ?></a><?php endforeach; ?>
      </div>
    <?php endif; ?>
    <button class="btn hot" type="button" data-open="new-flow"><?= icon('plus') ?>New flow</button>
  </div>
</div>

<?php if (!$flows): ?>
  <section class="card hero-empty">
    <div class="he-copy">
      <span class="label">Start here</span>
      <h2>Build a flow: the path from an ad to a sale</h2>
      <p class="muted">A flow is your pages in order. Visitors land, read, order, get one more offer, and say thank you. Pick a template: every page comes linked and ready to edit.</p>
      <button class="btn hot lg" type="button" data-open="new-flow"><?= icon('plus') ?>Build your first flow</button>
    </div>
    <div class="art"><?= render('partials/stream', ['counts' => [100, 64, 30, 22], 'w' => 520, 'h' => 200, 'dots' => true]) ?>
      <div class="kinds"><?php foreach (['landing', 'checkout', 'upsell', 'thankyou'] as $k): ?><span><?= icon(Flow::KINDS[$k][1], 'sm') ?><?= e(Flow::KINDS[$k][0]) ?></span><?php endforeach; ?></div></div>
  </section>
<?php else: ?>
  <div class="flows">
    <?php foreach ($flows as $f):
      $st = $steps[$f['id']] ?? [];
      $counts = array_map(fn($s) => (int) ($stats[$f['id']][$s['id']]['uniques'] ?? 0), $st);
      $visitors = $counts[0] ?? 0;
      $n = (int) $sales[$f['id']]['n']; ?>
      <a class="flow-card" href="<?= e(studio_url('flows/' . $f['id'])) ?>">
        <div class="viz"><?= render('partials/stream', ['counts' => $counts ?: [0, 0], 'w' => 400, 'h' => 110]) ?>
          <div class="kinds-row"><?php foreach (array_slice($st, 0, 6) as $s): ?><span title="<?= e($s['name']) ?>"><?= icon(Flow::KINDS[$s['kind']][1] ?? 'page', 'sm') ?></span><?php endforeach; ?></div></div>
        <div class="body">
          <div class="row between"><span class="name"><?= e($f['name']) ?></span><?= $pill[$f['status']] ?? '' ?></div>
          <div class="meta">
            <span><b><?= e(Stats::short($visitors)) ?></b> visitors</span>
            <span><b><?= number_format($n) ?></b> sales</span>
            <span><b><?= e(money($sales[$f['id']]['s'], $cur)) ?></b></span>
            <?php if ($visitors > 0): ?><span><b><?= e(number_format($n / $visitors * 100, 1)) ?>%</b> convert</span><?php endif; ?>
          </div>
        </div>
      </a>
    <?php endforeach; ?>
    <button class="flow-new" type="button" data-open="new-flow"><span><span class="plus"><?= icon('plus') ?></span><b>New flow</b><br><span class="small">From a template</span></span></button>
  </div>
<?php endif; ?>

<dialog id="new-flow" data-hash="new" aria-labelledby="nf-h">
  <form method="post" action="<?= e(studio_url('flows')) ?>" class="dlg wide">
    <?= csrf_field() ?>
    <div class="dlg-head"><div><h2 id="nf-h">New flow</h2><p>Pick a starting point. You can add, remove and reorder pages after.</p></div>
      <button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <div class="templates" role="radiogroup" aria-label="Template">
        <?php $first = true; foreach (Flow::TEMPLATES as $id => [$name, $desc, $kinds]): ?>
          <label class="tpl"><input type="radio" name="template" value="<?= e($id) ?>"<?= $first ? ' checked' : '' ?>>
            <span class="chain"><?php foreach ($kinds as $i => $k): ?><?= $i ? '<i></i>' : '' ?><span title="<?= e(Flow::KINDS[$k][0]) ?>"><?= icon(Flow::KINDS[$k][1], 'sm') ?></span><?php endforeach; ?></span>
            <b><?= e($name) ?></b><span><?= e($desc) ?></span></label>
        <?php $first = false; endforeach; ?>
      </div>
      <div class="form-grid">
        <div class="field"><label for="nf-name">Name</label><input class="input" id="nf-name" name="name" required maxlength="120" placeholder="Glow Serum launch"></div>
        <div class="field"><label for="nf-product">Main product</label>
          <select class="select" id="nf-product" name="product">
            <option value="">Choose later</option>
            <?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?> · <?= e(money($p['price_minor'], $cur)) ?></option><?php endforeach; ?>
          </select>
          <?php if (!$products): ?><span class="help">No products yet: <a class="linkish" href="<?= e(studio_url('products/new')) ?>">add one</a>, or pick it later.</span><?php endif; ?></div>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn ghost" data-close>Cancel</button><button type="submit" class="btn hot"><?= icon('sparkle') ?>Create flow</button></div>
  </form>
</dialog>
