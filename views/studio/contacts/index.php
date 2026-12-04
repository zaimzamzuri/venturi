<?php
/** @var array $store @var array $contacts @var string $q @var string $tag @var string $who @var array $tags @var array $counts @var int $total @var int $page @var int $pages */
$keep = fn(array $over) => studio_url('contacts') . '?' . http_build_query(array_filter($over + ['who' => $who === 'all' ? '' : $who, 'q' => $q, 'tag' => $tag], fn($v) => $v !== '' && $v !== null));
$whos = ['all' => 'Everyone', 'buyers' => 'Bought', 'leads' => 'Not bought yet'];
?>
<div class="page-head">
  <div class="t"><span class="label"><?= e($store['name']) ?></span><h1>Contacts</h1></div>
  <?php if ($counts['all']): ?>
  <div class="actions">
    <form method="get" class="search-box" role="search"><?= icon('search', 'sm') ?>
      <?php if ($who !== 'all'): ?><input type="hidden" name="who" value="<?= e($who) ?>"><?php endif; ?>
      <?php if ($tag !== ''): ?><input type="hidden" name="tag" value="<?= e($tag) ?>"><?php endif; ?>
      <input class="input" name="q" value="<?= e($q) ?>" placeholder="Find someone" aria-label="Find a contact by name, email or phone"></form>
    <a class="btn" href="<?= e(studio_url('contacts.csv') . '?' . http_build_query(array_filter(['who' => $who, 'q' => $q, 'tag' => $tag]))) ?>"><?= icon('download') ?>Spreadsheet</a>
  </div>
  <?php endif; ?>
</div>

<?php if (!$counts['all']): ?>
  <div class="card">
    <div class="empty">
      <svg class="art" viewBox="0 0 180 96" aria-hidden="true">
        <circle cx="62" cy="40" r="16" fill="var(--blue-wash)" stroke="var(--blue)" stroke-width="1.5"/><path d="M34 84c3-16 15-24 28-24s25 8 28 24" fill="none" stroke="var(--blue)" stroke-width="1.5" stroke-linecap="round"/>
        <circle cx="118" cy="36" r="13" fill="var(--coral-wash)" stroke="var(--coral)" stroke-width="1.5"/><path d="M96 80c2-13 12-20 22-20s20 7 22 20" fill="none" stroke="var(--coral)" stroke-width="1.5" stroke-linecap="round"/>
      </svg>
      <h3>The people behind your sales</h3>
      <p>Everyone who buys or fills in a lead form lands here once, with their orders, tags and where they came from. Download them for your email tool or ad audiences any time.</p>
    </div>
  </div>
<?php else: ?>
  <nav class="tabs" aria-label="Who">
    <?php foreach ($whos as $k => $label): ?>
      <a href="<?= e(studio_url('contacts') . ($k === 'all' ? '' : '?who=' . $k)) ?>"<?= $who === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?>
        <?php if ($counts[$k] > 0): ?><span class="count"><?= number_format($counts[$k]) ?></span><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($tags): ?>
    <div class="chips tagfilter" aria-label="Tags">
      <?php foreach ($tags as $t => $n): ?>
        <a class="tag<?= $tag === $t ? ' on' : '' ?>" href="<?= e($keep(['tag' => $tag === $t ? '' : $t, 'page' => null])) ?>"<?= $tag === $t ? ' aria-current="true"' : '' ?>><?= e($t) ?> <span class="faint"><?= (int) $n ?></span></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="card">
    <?php if (!$contacts): ?>
      <div class="empty compact"><p>Nobody matches<?= $q !== '' ? ' “' . e($q) . '”' : '' ?><?= $tag !== '' ? ' with the tag ' . e($tag) : '' ?>.</p><a class="btn sm" href="<?= e(studio_url('contacts')) ?>">Show everyone</a></div>
    <?php else: ?>
      <div class="rows people">
        <?php foreach ($contacts as $c): $ini = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($c['name'] ?: ($c['email'] ?? '?'))), 0, 2)))); ?>
          <a class="r" href="<?= e(studio_url('contacts/' . $c['id'])) ?>">
            <span class="avatar sm" aria-hidden="true"><?= e($ini) ?></span>
            <span class="grow"><span class="title"><?= e($c['name'] ?: ($c['email'] ?: $c['phone'])) ?></span>
              <span class="sub"><?= e(implode(' · ', array_filter([(string) $c['email'], $c['phone']]))) ?></span></span>
            <span class="tg"><?php foreach (array_slice(array_filter(explode(',', (string) $c['tags'])), 0, 3) as $t): ?><span class="tag"><?= e($t) ?></span><?php endforeach; ?></span>
            <span class="amt"><?php if ((int) $c['orders_count'] > 0): ?><b class="num"><?= e(money($c['total_minor'], $store['currency'])) ?></b><span><?= (int) $c['orders_count'] ?> <?= (int) $c['orders_count'] === 1 ? 'order' : 'orders' ?></span>
              <?php else: ?><span class="pill plain">Lead</span><?php endif; ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <?php if ($pages > 1): ?>
        <div class="card-foot pager">
          <span class="small muted"><?= number_format(($page - 1) * 50 + 1) ?>–<?= number_format(min($total, $page * 50)) ?> of <?= number_format($total) ?></span>
          <span class="spacer"></span>
          <?php if ($page > 1): ?><a class="btn sm" href="<?= e($keep(['page' => $page - 1])) ?>"><?= icon('chevron-left', 'sm') ?>Newer</a><?php endif; ?>
          <?php if ($page < $pages): ?><a class="btn sm" href="<?= e($keep(['page' => $page + 1])) ?>">Older<?= icon('chevron-right', 'sm') ?></a><?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
<?php endif; ?>
