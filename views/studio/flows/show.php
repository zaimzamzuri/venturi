<?php
/** @var array $store @var array $flow @var array $steps @var array $variants @var int $range @var array $stats @var array $vstats
 *  @var array $sales @var array $products @var array $gateways */
use Venturi\Flow;
use Venturi\Publisher;
use Venturi\Stats;

$cur = $store['currency'];
$n = count($steps);
$counts = array_map(fn($s) => (int) ($stats[$s['id']]['uniques'] ?? 0), $steps);
$visitors = $counts[0] ?? 0;
$changed = false;
foreach ($variants as $vs) {
    foreach ($vs as $v) {
        $changed = $changed || (int) $v['changed'] === 1;
    }
}
$live = $flow['status'] === 'live';
$laneW = 304 * max(1, $n) - 20 + 92;
$byId = array_column($steps, null, 'id');
$prodOpts = function (?int $sel, bool $none = true) use ($products, $cur) {
    $h = $none ? '<option value="">None</option>' : '';
    foreach ($products as $p) {
        $h .= '<option value="' . (int) $p['id'] . '"' . ($sel === (int) $p['id'] ? ' selected' : '') . '>' . e($p['name']) . ' · ' . e(money($p['price_minor'], $cur)) . '</option>';
    }
    return $h;
};
?>
<div class="page-head">
  <div class="t">
    <a class="crumb" href="<?= e(studio_url('flows')) ?>"><?= icon('arrow-left', 'sm') ?>Flows</a>
    <div class="row wraps" style="gap:12px"><h1><?= e($flow['name']) ?></h1>
      <?= $live ? '<span class="pill ok">Live</span>' : ($flow['status'] === 'paused' ? '<span class="pill warn">Paused</span>' : '<span class="pill plain">Draft</span>') ?>
      <?php if ($live && $changed): ?><span class="pill info" title="Some pages have edits that aren't live yet">Unpublished edits</span><?php endif; ?></div>
  </div>
  <div class="actions">
    <div class="seg" role="group" aria-label="Period">
      <?php foreach ([1 => 'Today', 7 => '7 d', 30 => '30 d', 90 => '90 d'] as $r => $t): ?><a href="<?= e(studio_url('flows/' . $flow['id'] . '?range=' . $r)) ?>"<?= $range === $r ? ' aria-current="page"' : '' ?>><?= $t ?></a><?php endforeach; ?>
    </div>
    <button class="btn icon" type="button" data-menu="flow-menu" aria-label="More" aria-haspopup="true" aria-expanded="false"><?= icon('more') ?></button>
    <div class="menu hide" id="flow-menu" style="right:0;top:calc(100% + 6px)">
      <button type="button" data-open="rename-flow"><?= icon('pencil', 'sm') ?>Rename</button>
      <form method="post" action="<?= e(studio_url('flows/' . $flow['id'] . '/duplicate')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('dup', 'sm') ?>Make a copy</button></form>
      <?php if ($live): ?><form method="post" action="<?= e(studio_url('flows/' . $flow['id'] . '/pause')) ?>" data-confirm="Pause <?= e($flow['name']) ?>? Its pages stop taking orders until you publish again." data-confirm-ok="Pause"><?= csrf_field() ?><button type="submit"><?= icon('pause', 'sm') ?>Pause</button></form><?php endif; ?>
      <div class="sep"></div>
      <form method="post" action="<?= e(studio_url('flows/' . $flow['id'] . '/delete')) ?>" data-confirm="Delete <?= e($flow['name']) ?> and its pages? Orders stay in Orders." data-confirm-ok="Delete"><?= csrf_field() ?><button type="submit" class="danger"><?= icon('trash', 'sm') ?>Delete</button></form>
    </div>
    <form method="post" action="<?= e(studio_url('flows/' . $flow['id'] . '/publish')) ?>"><?= csrf_field() ?>
      <button class="btn hot" type="submit"<?= $live && !$changed ? ' disabled title="Everything is live"' : '' ?>><?= icon($live ? 'refresh' : 'play') ?><?= $live ? ($changed ? 'Publish edits' : 'Live') : 'Publish' ?></button></form>
  </div>
</div>

<section class="kpis" aria-label="This flow, <?= $range ?> days">
  <div class="kpi"><span class="label">Visitors</span><span class="v"><?= e(Stats::short($visitors)) ?></span><span class="d">at the first page</span></div>
  <div class="kpi"><span class="label">Sales</span><span class="v"><?= number_format((int) $sales['n']) ?></span><span class="d"><?= $visitors > 0 ? e(number_format($sales['n'] / $visitors * 100, 1)) . '% of visitors' : 'no visitors yet' ?></span></div>
  <div class="kpi"><span class="label">Revenue</span><span class="v"><?= e(money($sales['s'], $cur)) ?></span><span class="d"><?= (int) $sales['n'] > 0 ? e(money(intdiv((int) $sales['s'], (int) $sales['n']), $cur)) . ' per order' : '&nbsp;' ?></span></div>
  <div class="kpi"><span class="label">Per visitor</span><span class="v"><?= $visitors > 0 ? e(money(intdiv((int) $sales['s'], $visitors), $cur)) : '—' ?></span><span class="d">what each visitor brings in</span></div>
</section>

<section class="flowmap" aria-label="The flow">
  <div class="scroller">
    <div class="lane" style="width:<?= $laneW ?>px">
      <?= render('partials/stream', ['counts' => $counts ?: [0], 'w' => $laneW - 92, 'h' => 380, 'pad' => 142, 'class' => 'stream', 'style' => 'width:' . ($laneW - 92) . 'px']) ?>
      <?php foreach ($steps as $i => $s):
        $vs = $variants[$s['id']] ?? [];
        $first = $vs[0] ?? null;
        $u = $counts[$i];
        $conv = (int) ($stats[$s['id']]['conversions'] ?? 0);
        $path = Publisher::path($store, $s['slug']);
        [$kl, $ki] = [Flow::KINDS[$s['kind']][0] ?? $s['kind'], Flow::KINDS[$s['kind']][1] ?? 'page']; ?>
        <article class="step" id="step-<?= (int) $s['id'] ?>">
          <a class="shot" href="<?= e(studio_url('steps/' . $s['id'] . '/edit')) ?>" aria-label="Edit <?= e($s['name']) ?>">
            <span class="kind"><?= icon($ki) ?><?= e($kl) ?><?php if (\Venturi\Members::isMembersPage($s)): ?><?= icon('lock') ?>Members only<?php endif; ?></span>
            <?php if (count($vs) > 1): ?><span class="ab"><?= icon('split', 'sm') ?><?= count($vs) ?> versions</span><?php endif; ?>
            <?php if ($first): ?><iframe src="<?= e(studio_url('variants/' . $first['id'] . '/preview?thumb=1')) ?>" loading="lazy" tabindex="-1" title="" aria-hidden="true"></iframe><?php endif; ?>
            <span class="veil"></span>
          </a>
          <?php $set = json_col($s['settings']);
          $missing = ($s['kind'] === 'checkout' && empty($set['products'])) ? 'No product to sell'
              : (in_array($s['kind'], ['upsell', 'downsell'], true) && empty($set['product']) ? 'No product to offer' : '');
          if ($missing !== ''): ?>
            <button type="button" class="pill warn step-fix" data-open="set-<?= (int) $s['id'] ?>" title="Open this step's settings"><?= $missing ?></button>
          <?php endif; ?>
          <div class="info"><span class="n"><?= e($s['name']) ?></span>
            <span class="s" title="<?= e($path) ?>"><?= e($path) ?></span></div>
          <div class="nums">
            <div><b><?= e(Stats::short($u)) ?></b><span>visitors</span></div>
            <div><b><?= in_array($s['kind'], ['checkout', 'upsell', 'downsell', 'optin'], true) ? number_format($conv) : ($i === 0 || !$counts[0] ? '—' : e(number_format($u / max(1, $counts[0]) * 100, 0)) . '%') ?></b>
              <span><?= ['checkout' => 'orders', 'upsell' => 'yes', 'downsell' => 'yes', 'optin' => 'sign-ups'][$s['kind']] ?? 'of first' ?></span></div>
          </div>
          <div class="acts">
            <a class="btn sm primary" href="<?= e(studio_url('steps/' . $s['id'] . '/edit')) ?>"><?= icon('pencil', 'sm') ?>Edit page</a>
            <button class="btn sm icon" type="button" data-open="set-<?= (int) $s['id'] ?>" aria-label="Settings for <?= e($s['name']) ?>"><?= icon('settings', 'sm') ?></button>
            <button class="btn sm icon" type="button" data-menu="m-<?= (int) $s['id'] ?>" aria-label="More for <?= e($s['name']) ?>" aria-haspopup="true" aria-expanded="false"><?= icon('more', 'sm') ?></button>
            <div class="menu hide" id="m-<?= (int) $s['id'] ?>" style="right:10px;bottom:46px">
              <?php if ($live): ?><a href="<?= e(Publisher::stepUrl($store, $s['slug'])) ?>" target="_blank" rel="noopener"><?= icon('external', 'sm') ?>Open live page</a>
                <button type="button" data-copy="<?= e(Publisher::stepUrl($store, $s['slug'])) ?>"><?= icon('link', 'sm') ?>Copy its address</button><?php endif; ?>
              <a href="<?= e(studio_url('variants/' . ($first['id'] ?? 0) . '/preview')) ?>" target="_blank" rel="noopener"><?= icon('eye', 'sm') ?>Preview</a>
              <?php if (count($vs) < 4): ?><form method="post" action="<?= e(studio_url('steps/' . $s['id'] . '/variants')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('split', 'sm') ?>Split test: add a version</button></form><?php endif; ?>
              <?php if (count($vs) > 1): ?><button type="button" data-open="ab-<?= (int) $s['id'] ?>"><?= icon('chart', 'sm') ?>Split test results</button><?php endif; ?>
              <div class="sep"></div>
              <?php if ($i > 0): ?><form method="post" action="<?= e(studio_url('steps/' . $s['id'] . '/move')) ?>"><?= csrf_field() ?><input type="hidden" name="dir" value="left"><button type="submit"><?= icon('arrow-left', 'sm') ?>Move earlier</button></form><?php endif; ?>
              <?php if ($i < $n - 1): ?><form method="post" action="<?= e(studio_url('steps/' . $s['id'] . '/move')) ?>"><?= csrf_field() ?><input type="hidden" name="dir" value="right"><button type="submit"><?= icon('arrow-right', 'sm') ?>Move later</button></form><?php endif; ?>
              <div class="sep"></div>
              <form method="post" action="<?= e(studio_url('steps/' . $s['id'] . '/delete')) ?>" data-confirm="Remove <?= e($s['name']) ?> from this flow?" data-confirm-ok="Remove"><?= csrf_field() ?><button type="submit" class="danger"><?= icon('trash', 'sm') ?>Remove step</button></form>
            </div>
          </div>
        </article>
        <div class="gap">
          <?php if ($i < $n - 1): $nextU = $counts[$i + 1]; ?>
            <?php if ($u > 0): ?><span class="rate" title="Visitors who went on to the next page"><?= e(number_format($nextU / $u * 100, $nextU / $u < 0.1 ? 1 : 0)) ?>%</span><?php endif; ?>
          <?php endif; ?>
          <button type="button" class="add" data-open="add-step" data-set='{"position":"<?= $i + 1 ?>"}' aria-label="Add a step after <?= e($s['name']) ?>" title="Add a step here"><?= icon('plus', 'sm') ?></button>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="flow-legend">
    <span><i style="background:linear-gradient(90deg,var(--blue),var(--coral))"></i>The stream is as wide as the visitors who reach each page (<?= $range === 1 ? 'today' : "last $range days" ?>).</span>
    <span>Steps flow left to right. A yes on an upsell skips the downsell after it.</span>
  </div>
</section>

<?php if (!$live): ?>
  <div class="notice"><?= icon('info') ?><div><b>This flow is a draft.</b> Edit the pages, then press Publish: each page gets its address and starts taking orders. Preview any page from its menu.</div></div>
<?php endif; ?>

<!-- Add a step -->
<dialog id="add-step" aria-labelledby="as-h">
  <form method="post" action="<?= e(studio_url('flows/' . $flow['id'] . '/steps')) ?>" class="dlg wide">
    <?= csrf_field() ?><input type="hidden" name="position" value="<?= $n ?>">
    <div class="dlg-head"><div><h2 id="as-h">Add a step</h2><p>It comes with a starting page you can change.</p></div><button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body">
      <div class="choices cols-2">
        <?php foreach (Flow::KINDS as $k => [$label, $ic, $help]): ?>
          <label class="choice"><input type="radio" name="kind" value="<?= e($k) ?>"<?= $k === 'upsell' ? ' checked' : '' ?>><span class="ic"><?= icon($ic) ?></span><span class="txt"><b><?= e($label) ?></b><span><?= e($help) ?></span></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" class="btn ghost" data-close>Cancel</button><button type="submit" class="btn" name="then" value="stay">Add</button><button type="submit" class="btn primary" name="then" value="edit">Add and edit its page</button></div>
  </form>
</dialog>

<!-- Rename -->
<dialog id="rename-flow" aria-labelledby="rf-h">
  <form method="post" action="<?= e(studio_url('flows/' . $flow['id'])) ?>" class="dlg" data-fetch data-reload>
    <?= csrf_field() ?>
    <div class="dlg-head"><h2 id="rf-h">Rename</h2><button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body"><div class="field"><label for="rf-name">Name</label><input class="input" id="rf-name" name="name" value="<?= e($flow['name']) ?>" maxlength="120" required></div></div>
    <div class="dlg-foot"><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn primary" type="submit">Save</button></div>
  </form>
</dialog>

<?php foreach ($steps as $i => $s): $set = json_col($s['settings']); $others = array_filter($steps, fn($o) => $o['id'] !== $s['id']); ?>
<dialog id="set-<?= (int) $s['id'] ?>" aria-labelledby="st-h-<?= (int) $s['id'] ?>">
  <form method="post" action="<?= e(studio_url('steps/' . $s['id'])) ?>" class="dlg wide">
    <?= csrf_field() ?>
    <div class="dlg-head"><div><h2 id="st-h-<?= (int) $s['id'] ?>"><?= e($s['name']) ?></h2><p><?= e(Flow::KINDS[$s['kind']][2] ?? '') ?></p></div><button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body stack">
      <div class="form-grid">
        <div class="field"><label for="sn-<?= (int) $s['id'] ?>">Name (only you see it)</label><input class="input" id="sn-<?= (int) $s['id'] ?>" name="name" value="<?= e($s['name']) ?>" maxlength="120"></div>
        <div class="field"><label for="ss-<?= (int) $s['id'] ?>">Address</label>
          <div class="affix"><span><?= e(rtrim(Publisher::path($store, ''), '/')) ?>/</span><input class="input mono" id="ss-<?= (int) $s['id'] ?>" name="slug" value="<?= e($s['slug']) ?>" maxlength="80" pattern="[a-z0-9\-]+" title="Lowercase letters, numbers and dashes"></div>
          <?php if ($live): ?><span class="help">Changing it breaks links already shared (and running ads).</span><?php endif; ?></div>
      </div>

      <?php if ($s['kind'] === 'checkout'): $sel = array_map('intval', (array) ($set['products'] ?? [])); ?>
        <div class="field"><span class="flabel">Products on the form</span>
          <?php if (!$products): ?><p class="small muted">No products yet. <a class="linkish" href="<?= e(studio_url('products/new')) ?>">Add one</a>.</p><?php endif; ?>
          <div class="checks"><?php foreach ($products as $p): ?><label class="check"><input type="checkbox" name="products[]" value="<?= (int) $p['id'] ?>"<?= in_array((int) $p['id'], $sel, true) ? ' checked' : '' ?>><span><?= e($p['name']) ?></span><span class="faint num"><?= e(money($p['price_minor'], $cur)) ?></span></label><?php endforeach; ?></div>
          <span class="help">Pick one, or several to let buyers choose (sizes, bundles, 1 or 3 bottles).</span></div>
        <div class="form-grid">
          <div class="field"><label for="bump-<?= (int) $s['id'] ?>">Extra offer on the form (order bump)</label><select class="select" id="bump-<?= (int) $s['id'] ?>" name="bump"><?= $prodOpts(isset($set['bump']) ? (int) $set['bump'] : null) ?></select>
            <span class="help">A tick box just above the button: "Yes, add … for …". Small, related things sell best.</span></div>
          <div class="field"><label for="bt-<?= (int) $s['id'] ?>">Its line of text</label><input class="input" id="bt-<?= (int) $s['id'] ?>" name="bump_text" value="<?= e($set['bump_text'] ?? '') ?>" maxlength="300" placeholder="Most buyers add this: it doubles the results."></div>
        </div>
        <div class="form-grid">
          <?php foreach (['phone' => 'Phone', 'email' => 'Email'] as $k => $l): ?>
            <div class="field"><span class="flabel"><?= $l ?></span><div class="seg"><?php foreach (['required' => 'Required', 'optional' => 'Optional', 'off' => 'Off'] as $ov => $ol): ?>
              <label class="segopt"><input type="radio" name="<?= $k ?>" value="<?= $ov ?>"<?= ($set[$k] ?? 'required') === $ov ? ' checked' : '' ?>><span><?= $ol ?></span></label><?php endforeach; ?></div></div>
          <?php endforeach; ?>
          <div class="field"><span class="flabel">Delivery address</span><div class="seg"><?php foreach (['auto' => 'For shipped items', 'required' => 'Always', 'off' => 'Never'] as $ov => $ol): ?>
            <label class="segopt"><input type="radio" name="address" value="<?= $ov ?>"<?= ($set['address'] ?? 'auto') === $ov ? ' checked' : '' ?>><span><?= $ol ?></span></label><?php endforeach; ?></div></div>
          <div class="field"><span class="flabel">Discount codes</span><label class="row"><span class="switch"><input type="checkbox" name="coupons" value="1"<?= !empty($set['coupons']) ? ' checked' : '' ?>><span class="track"></span></span><span class="small muted">Show a "Have a code?" field</span></label></div>
        </div>
        <div class="field"><span class="flabel">Ways to pay on this form</span>
          <div class="checks"><?php $selM = (array) ($set['methods'] ?? []); foreach ($gateways as $g): if (!$g['enabled']) continue; ?>
            <label class="check"><input type="checkbox" name="methods[]" value="<?= e($g['id']) ?>"<?= !$selM || in_array($g['id'], $selM, true) ? ' checked' : '' ?>><span><?= e($g['name']) ?></span></label><?php endforeach; ?></div>
          <span class="help">Only methods that are on (Payments) and take <?= e($cur) ?> are shown to buyers.</span></div>
      <?php elseif (in_array($s['kind'], ['upsell', 'downsell'], true)): ?>
        <div class="field"><label for="up-<?= (int) $s['id'] ?>">Product offered</label><select class="select" id="up-<?= (int) $s['id'] ?>" name="product"><?= $prodOpts(isset($set['product']) ? (int) $set['product'] : null) ?></select>
          <span class="help">With cards saved by the payment method, a yes charges in one click. Cash on delivery adds it to the order. Other methods take the buyer to pay for it.</span></div>
        <div class="form-grid">
          <div class="field"><label for="ya-<?= (int) $s['id'] ?>">After a yes, go to</label><select class="select" id="ya-<?= (int) $s['id'] ?>" name="accept_to"><option value="">The next step (skipping downsells)</option><?php foreach ($others as $o): ?><option value="<?= (int) $o['id'] ?>"<?= (int) ($set['accept_to'] ?? 0) === (int) $o['id'] ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select></div>
          <div class="field"><label for="no-<?= (int) $s['id'] ?>">After a no, go to</label><select class="select" id="no-<?= (int) $s['id'] ?>" name="decline_to"><option value="">The next step</option><?php foreach ($others as $o): ?><option value="<?= (int) $o['id'] ?>"<?= (int) ($set['decline_to'] ?? 0) === (int) $o['id'] ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select></div>
        </div>
      <?php elseif (in_array($s['kind'], ['optin', 'landing', 'sales', 'page'], true)): ?>
        <?php if ($s['kind'] !== 'optin'): ?><details class="signup-set"<?= ($set['email_text'] ?? '') !== '' || ($set['tags'] ?? '') !== '' ? ' open' : '' ?>><summary>If this page has a sign-up form</summary><?php endif; ?>
        <div class="form-grid">
          <div class="field"><span class="flabel">Phone</span><div class="seg"><?php foreach (['required' => 'Required', 'optional' => 'Optional', 'off' => 'Off'] as $ov => $ol): ?>
            <label class="segopt"><input type="radio" name="phone" value="<?= $ov ?>"<?= ($set['phone'] ?? 'off') === $ov ? ' checked' : '' ?>><span><?= $ol ?></span></label><?php endforeach; ?></div></div>
          <div class="field"><label for="tg-<?= (int) $s['id'] ?>">Tags for new contacts</label><input class="input" id="tg-<?= (int) $s['id'] ?>" name="tags" value="<?= e($set['tags'] ?? '') ?>" placeholder="lead, guide"></div>
        </div>
        <div class="field"><label for="em-<?= (int) $s['id'] ?>">Welcome email <span class="faint">(optional)</span></label>
          <textarea class="textarea" id="em-<?= (int) $s['id'] ?>" name="email_text" rows="4" maxlength="4000" placeholder="Hi {name}, here is the guide you asked for: https://"><?= e($set['email_text'] ?? '') ?></textarea>
          <span class="help">Sent to each new sign-up. {name} and {store} are filled in for you. Empty sends nothing. The subject line is in Settings › Wording.</span></div>
        <?php if ($s['kind'] !== 'optin'): ?></details><?php endif; ?>
        <?php if ($s['kind'] !== 'optin'): $mem = array_map('intval', (array) ($set['members'] ?? [])); ?>
        <details class="signup-set"<?= $mem ? ' open' : '' ?>><summary>Members only</summary>
        <div class="form-grid">
          <div class="field full"><span class="flabel">Only buyers of</span>
            <?php if (!$products): ?><p class="small muted">No products yet.</p><?php endif; ?>
            <div class="checks"><?php foreach ($products as $p): ?><label class="check"><input type="checkbox" name="members[]" value="<?= (int) $p['id'] ?>"<?= in_array((int) $p['id'], $mem, true) ? ' checked' : '' ?>><span><?= e($p['name']) ?></span><?php if (\Venturi\Subscriptions::repeats($p)): ?><span class="faint"><?= e(\Venturi\Subscriptions::label($p)) ?></span><?php endif; ?></label><?php endforeach; ?></div>
            <span class="help">Ticked: buyers sign in with the email they bought with (a link, no password) to open this page. A subscription opens it while it runs; a product bought once opens it for good. Nothing ticked: anyone can open it.</span></div>
          <div class="field full"><label for="dr-<?= (int) $s['id'] ?>">Opens after <span class="faint">(days, optional)</span></label><input class="input num" id="dr-<?= (int) $s['id'] ?>" name="drip_days" inputmode="numeric" value="<?= e((string) (($set['drip_days'] ?? 0) ?: '')) ?>" placeholder="0" style="max-width:8em">
            <span class="help">Release a course week by week: 7 opens this page a week after they bought.</span></div>
        </div>
        </details>
        <?php endif; ?>
      <?php endif; ?>

      <?php if (!in_array($s['kind'], ['upsell', 'downsell', 'thankyou'], true)): ?>
        <div class="field"><label for="nx-<?= (int) $s['id'] ?>">Buttons that say "next" go to</label><select class="select" id="nx-<?= (int) $s['id'] ?>" name="next_to"><option value="">The next step in the flow</option><?php foreach ($others as $o): ?><option value="<?= (int) $o['id'] ?>"<?= (int) ($set['next_to'] ?? 0) === (int) $o['id'] ? ' selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select>
          <?php if ($s['kind'] === 'checkout'): ?><span class="help">After paying, buyers go there.</span><?php endif; ?></div>
      <?php endif; ?>
    </div>
    <div class="dlg-foot"><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn primary" type="submit">Save</button></div>
  </form>
</dialog>

<?php if (count($variants[$s['id']] ?? []) > 1): $vst = $vstats[$s['id']] ?? []; $total = array_sum(array_map(fn($v) => (int) $v['weight'], array_filter($variants[$s['id']], fn($v) => $v['active'])));
  $zero = ['uniques' => 0, 'conversions' => 0, 'revenue' => 0];
  $on = [];
  foreach ($variants[$s['id']] as $v) { if ($v['active']) { $on[$v['name']] = $vst[$v['id']] ?? $zero; } }
  $verdict = \Venturi\Stats::verdict($on);
  $first = $variants[$s['id']][0];
  $base = $vst[$first['id']] ?? $zero; ?>
<dialog id="ab-<?= (int) $s['id'] ?>" aria-labelledby="ab-h-<?= (int) $s['id'] ?>">
  <div class="dlg wide">
    <div class="dlg-head"><div><h2 id="ab-h-<?= (int) $s['id'] ?>">Split test: <?= e($s['name']) ?></h2><p>Each visitor sees one version and keeps seeing it. Last <?= $range ?> days.</p></div><button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body">
      <div class="table-wrap"><table class="t">
        <thead><tr><th>Version</th><th class="r">Share</th><th class="r">Visitors</th><th class="r">Converted</th><th class="r">Rate</th><th class="r">Sales per visitor</th><th class="r" title="How sure we can be that this version converts better than <?= e($first['name']) ?>">Beats <?= e($first['name']) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($variants[$s['id']] as $v): $r = $vst[$v['id']] ?? $zero;
          $beats = $v['id'] === $first['id'] ? null : \Venturi\Stats::chanceBetter((int) $base['uniques'], (int) $base['conversions'], (int) $r['uniques'], (int) $r['conversions']); ?>
          <tr><td class="strong"><?= e($v['name']) ?><?= $v['active'] ? '' : ' <span class="pill plain">Off</span>' ?></td>
            <td class="r num"><?= $v['active'] && $total ? round($v['weight'] / $total * 100) . '%' : '—' ?></td>
            <td class="r num"><?= number_format((int) $r['uniques']) ?></td><td class="r num"><?= number_format((int) $r['conversions']) ?></td>
            <td class="r num strong"><?= (int) $r['uniques'] > 0 ? e(number_format($r['conversions'] / $r['uniques'] * 100, 1)) . '%' : '—' ?></td>
            <td class="r num"><?= (int) $r['uniques'] > 0 ? e(money((int) round((int) ($r['revenue'] ?? 0) / (int) $r['uniques']), $store['currency'])) : '—' ?></td>
            <td class="r num"><?= $v['id'] === $first['id'] ? '<span class="muted">—</span>' : ($beats === null ? '<span class="muted" title="Too few visitors or sales yet">…</span>' : '<span class="pill ' . ($beats >= 0.95 ? 'ok' : ($beats <= 0.05 ? 'bad' : 'plain')) . '">' . (int) floor($beats * 100) . '%</span>') ?></td>
            <td class="r nowrap"><a class="btn sm" href="<?= e(studio_url('steps/' . $s['id'] . '/edit?v=' . $v['id'])) ?>">Edit</a>
              <form method="post" action="<?= e(studio_url('variants/' . $v['id'] . '/winner')) ?>" style="display:inline" data-confirm="Keep version <?= e($v['name']) ?> and remove the others?" data-confirm-ok="Keep <?= e($v['name']) ?>"><?= csrf_field() ?><button class="btn sm" type="submit">Keep this one</button></form></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php if ($verdict['text'] !== ''): ?><div class="notice <?= e($verdict['tone'] === 'plain' ? '' : $verdict['tone']) ?>" style="margin-top:14px"><?= icon($verdict['tone'] === 'ok' ? 'check-circle' : 'chart') ?><div><?= e($verdict['text']) ?></div></div><?php endif; ?>
      <p class="small muted" style="margin-top:12px">"Beats <?= e($first['name']) ?>" is how sure we can be that a version really converts better than <?= e($first['name']) ?>, not just by luck. Pick a winner from 95%. Sales per visitor counts what each version brought in, so a version that sells bigger bundles shows here even when its rate is lower.</p>
    </div>
  </div>
</dialog>
<?php endif; ?>
<?php endforeach; ?>
