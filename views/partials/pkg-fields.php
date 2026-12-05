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
  <?php else: ?>
    <div class="field"<?= $when ?>>
      <label for="<?= e($id) ?>"><?= e(trim((string) preg_replace('/\s*\(optional\)\s*$/i', '', (string) ($f['label'] ?? $k)))) ?><?= $req ? '' : ' <span class="muted">(optional)</span>' ?></label>
      <?php if ($f['type'] === 'textarea'): ?>
        <textarea class="textarea" id="<?= e($id) ?>" name="<?= e($k) ?>" rows="<?= max(4, min(14, substr_count($val, "\n") + 2)) ?>"<?= isset($f['placeholder']) ? ' placeholder="' . e($f['placeholder']) . '"' : '' ?>><?= e($val) ?></textarea>
      <?php elseif ($f['type'] === 'select'): ?>
        <select class="select" id="<?= e($id) ?>" name="<?= e($k) ?>">
          <?php foreach ((array) ($f['options'] ?? []) as $ov => $ol): ?><option value="<?= e((string) $ov) ?>"<?= (string) $ov === $val ? ' selected' : '' ?>><?= e((string) $ol) ?></option><?php endforeach; ?>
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
