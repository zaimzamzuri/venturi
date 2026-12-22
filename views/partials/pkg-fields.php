<?php
/**
 * A package's settings fields (from its fields()). Secrets are never sent back to the browser:
 * the box stays empty and says one is saved.
 * @var array $fields @var array $saved
 */
foreach ($fields as $f):
    $k = $f['key'];
    $id = 'pf-' . $k;
    $val = array_key_exists($k, $saved) ? (string) $saved[$k] : (string) ($f['default'] ?? '');
    $req = !empty($f['required']);
    $help = trim((string) ($f['help'] ?? ''));
    // 'when' => 'offsite=s3' shows the field only while that choice is picked ('offsite' alone: any choice but none).
    $when = preg_match('/^[a-z][a-z0-9_]{0,39}(=[\w.-]*)?$/', (string) ($f['when'] ?? '')) ? ' data-when="' . e((string) $f['when']) . '"' : '';
?>
  <?php if ($f['type'] === 'toggle'): ?>
    <div class="field"<?= $when ?>>
      <label class="row between toggle-row" for="<?= e($id) ?>"><span><b><?= e($f['label'] ?? $k) ?></b><?php if ($help !== ''): ?><span class="help"><?= e($help) ?></span><?php endif; ?></span>
        <span class="switch"><input type="hidden" name="<?= e($k) ?>" value="0"><input type="checkbox" id="<?= e($id) ?>" name="<?= e($k) ?>" value="1"<?= $val === '1' ? ' checked' : '' ?>><span class="track"></span></span></label>
    </div>
  <?php elseif ($f['type'] === 'switches'): $off = array_filter(array_map('trim', explode(',', $val)), 'strlen'); ?>
    <fieldset class="field"<?= $when ?>>
      <legend class="flabel"><?= e($f['label'] ?? $k) ?></legend>
      <input type="hidden" name="<?= e($k) ?>[]" value="">
      <?php
        // Options marked 'more' (the less common ones) fold away under "More ways", so the usual few stay in view.
        $opts = (array) ($f['options'] ?? []);
        $more = array_filter($opts, fn($o) => is_array($o) && !empty($o['more']));
        $groups = [array_diff_key($opts, $more), $more];
      ?>
      <?php foreach ($groups as $gi => $list): if (!$list) continue; $nOff = count(array_intersect(array_map('strval', array_keys($list)), $off)); ?>
        <?php if ($gi === 1): ?><details class="more-ways"<?= $nOff ? ' open' : '' ?>><summary><?= e((string) ($f['more_label'] ?? 'More ways')) ?> <span class="muted">(<?= count($list) ?>, <?= $nOff ? $nOff . ' off' : 'all on' ?>)</span></summary><?php endif; ?>
        <div class="checks ways">
          <?php foreach ($list as $ov => $o): $ol = is_array($o) ? (string) ($o['label'] ?? $ov) : (string) $o; $oh = is_array($o) ? trim((string) ($o['help'] ?? '')) : ''; ?>
          <label class="check"><input type="checkbox" name="<?= e($k) ?>[]" value="<?= e((string) $ov) ?>"<?= in_array((string) $ov, $off, true) ? '' : ' checked' ?>><span><?= e($ol) ?><?php if ($oh !== ''): ?><small><?= e($oh) ?></small><?php endif; ?></span></label>
          <?php endforeach; ?>
        </div>
        <?php if ($gi === 1): ?></details><?php endif; ?>
      <?php endforeach; ?>
      <?php if ($help !== ''): ?><span class="help"><?= e($help) ?></span><?php endif; ?>
    </fieldset>
  <?php else: ?>
    <div class="field"<?= $when ?>>
      <label for="<?= e($id) ?>"><?= e(trim((string) preg_replace('/\s*\(optional\)\s*$/i', '', (string) ($f['label'] ?? $k)))) ?><?= $req || $f['type'] === 'select' || ($f['optional'] ?? true) === false ? '' : ' <span class="muted">(optional)</span>' ?></label>
      <?php if ($f['type'] === 'textarea'): ?>
        <textarea class="textarea" id="<?= e($id) ?>" name="<?= e($k) ?>" rows="<?= max(4, min(14, substr_count($val, "\n") + 2)) ?>"<?= isset($f['placeholder']) ? ' placeholder="' . e($f['placeholder']) . '"' : '' ?>><?= e($val) ?></textarea>
      <?php elseif ($f['type'] === 'select'): ?>
        <select class="select" id="<?= e($id) ?>" name="<?= e($k) ?>">
          <?php foreach ((array) ($f['options'] ?? []) as $ov => $ol):
              // An option can be ['label' => ..., 'when' => 'provider=openai']: offered only while that choice is picked.
              $ow = is_array($ol) && preg_match('/^[a-z][a-z0-9_]{0,39}(=[\w.-]*)?$/', (string) ($ol['when'] ?? '')) ? ' data-when="' . e((string) $ol['when']) . '"' : ''; ?>
            <option value="<?= e((string) $ov) ?>"<?= $ow ?><?= (string) $ov === $val ? ' selected' : '' ?>><?= e(is_array($ol) ? (string) ($ol['label'] ?? $ov) : (string) $ol) ?></option><?php endforeach; ?>
        </select>
      <?php elseif ($f['type'] === 'secret' && !empty($f['multiline'])): $has = trim((string) ($saved[$k] ?? '')) !== ''; ?>
        <textarea class="textarea mono" id="<?= e($id) ?>" name="<?= e($k) ?>" rows="4" autocomplete="off" spellcheck="false"
          placeholder="<?= $has ? '•••••••• saved: paste to replace' : e((string) ($f['placeholder'] ?? '')) ?>"<?= $req && !$has ? ' required' : '' ?>></textarea>
        <?php if ($has && !$req): ?><label class="row small muted"><input type="checkbox" name="_clear[<?= e($k) ?>]" value="1"> Remove the saved one</label><?php endif; ?>
      <?php elseif ($f['type'] === 'secret'): $has = trim((string) ($saved[$k] ?? '')) !== ''; ?>
        <input class="input mono" id="<?= e($id) ?>" name="<?= e($k) ?>" type="password" autocomplete="new-password" spellcheck="false"
          placeholder="<?= $has ? '•••••••• saved: type to replace' : e((string) ($f['placeholder'] ?? '')) ?>"<?= $req && !$has ? ' required' : '' ?>>
        <?php if ($has && !$req): ?><label class="row small muted"><input type="checkbox" name="_clear[<?= e($k) ?>]" value="1"> Remove the saved one</label><?php endif; ?>
      <?php else: ?>
        <input class="input" id="<?= e($id) ?>" name="<?= e($k) ?>" value="<?= e($val) ?>"<?= isset($f['placeholder']) ? ' placeholder="' . e($f['placeholder']) . '"' : '' ?><?= $req ? ' required' : '' ?>>
      <?php endif; ?>
      <?php if ($help !== ''): ?><span class="help"><?= e($help) ?></span><?php endif; ?>
    </div>
  <?php endif; ?>
<?php endforeach; ?>
