<?php
/** @var array $store @var string $tab @var array $groups @var array $own */
use Venturi\Controllers\Settings as C;
use Venturi\Lang;

$total = array_sum(array_map('count', $groups));
?>
<?= render('studio/settings/_tabs', ['tab' => $tab, 'store' => $store]) ?>

<div class="wording-head">
  <div>
    <h2 class="h3">Every word buyers read, in your words</h2>
    <p class="small muted">Order form labels, messages, the thank-you page, emails and WhatsApp messages. The grey text is what buyers see now, in <?= e(Lang::NAMES[$store['locale']] ?? $store['locale']) ?>. Type over it to change it; leave a box empty to keep it.
      Words you type into page blocks are changed in the page editor.</p>
  </div>
  <div class="search-box"><?= icon('search', 'sm') ?><input class="input" type="search" placeholder="Find a text" aria-label="Find a text" data-filter=".wrow" data-filter-groups=".wgroup"></div>
</div>

<form method="post" action="<?= e(studio_url('settings/wording')) ?>" class="stack" data-dirty><?= csrf_field() ?>
  <?php foreach ($groups as $group => $rows): $changed = count(array_filter($rows, fn($r) => isset($own[$r[0]]))); ?>
  <section class="card wgroup">
    <div class="card-head"><h3 class="h3"><?= e($group) ?></h3><?php if ($changed): ?><span class="pill hot"><?= $changed ?> changed</span><?php endif; ?></div>
    <div class="wrows">
      <?php foreach ($rows as [$key, $default, $where]):
        $id = C::wordId($key);
        $val = (string) ($own[$key] ?? '');
        $long = mb_strlen($default) > 70 || str_starts_with($key, 'email.') || str_starts_with($key, 'whatsapp.');
        $hint = $where !== '' ? $where : (str_contains($default, '%s') ? 'Keep each %s: the product and its price are put there.' : '');
      ?>
        <div class="wrow<?= $val !== '' ? ' own' : '' ?>" data-text="<?= e(mb_strtolower($default . ' ' . $val . ' ' . $where)) ?>">
          <label for="w-<?= $id ?>"><span class="wdef"><?= e($default) ?></span><?php if ($hint !== ''): ?><span class="small muted"><?= e($hint) ?></span><?php endif; ?></label>
          <?php if ($long): ?>
            <textarea class="textarea" id="w-<?= $id ?>" name="w[<?= $id ?>]" rows="<?= mb_strlen($default) > 120 ? 3 : 2 ?>" placeholder="<?= e($default) ?>"><?= e($val) ?></textarea>
          <?php else: ?>
            <input class="input" id="w-<?= $id ?>" name="w[<?= $id ?>]" value="<?= e($val) ?>" placeholder="<?= e($default) ?>">
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>
  <p class="muted small" data-filter-empty hidden>No text matches. Words typed into page blocks are changed in the page editor.</p>
  <div class="savebar"><span class="small muted"><?= count($own) ?> of <?= $total ?> in your own words</span><span class="grow"></span><span class="small muted" data-dirty-note hidden>Unsaved changes</span><button class="btn primary" type="submit"><?= icon('check') ?>Save</button></div>
</form>

<?php if ($own): ?>
<form method="post" action="<?= e(studio_url('settings/wording')) ?>" class="reset-words" data-confirm="Put every text back to the standard words? Your <?= count($own) ?> own text<?= count($own) === 1 ? '' : 's' ?> will be cleared." data-confirm-ok="Reset"><?= csrf_field() ?>
  <input type="hidden" name="reset" value="1"><button class="btn ghost sm" type="submit"><?= icon('undo', 'sm') ?>Back to the standard words</button>
</form>
<?php endif; ?>
