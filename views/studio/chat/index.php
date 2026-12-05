<?php
/** @var array $store @var array $open @var array $answers @var int $done */
?>
<div class="page-head">
  <div class="t"><span class="label"><?= e($store['name']) ?></span><h1>Chat questions</h1></div>
  <?php if ($done > 0): ?>
  <div class="actions">
    <form method="post" action="<?= e(studio_url('chat/clear')) ?>"><?= csrf_field() ?><button class="btn"><?= icon('check') ?>Clear <?= $done ?> answered</button></form>
  </div>
  <?php endif; ?>
</div>

<?php if (!$open): ?>
  <div class="card">
    <div class="empty">
      <svg class="art" viewBox="0 0 180 96" aria-hidden="true">
        <rect x="30" y="18" width="78" height="34" rx="14" fill="var(--blue-wash)" stroke="var(--blue)" stroke-width="1.5"/><path d="M44 52l-6 12 16-12" fill="var(--blue-wash)" stroke="var(--blue)" stroke-width="1.5" stroke-linejoin="round"/>
        <rect x="80" y="46" width="72" height="30" rx="13" fill="var(--coral-wash)" stroke="var(--coral)" stroke-width="1.5"/><path d="M138 76l6 10-14-10" fill="var(--coral-wash)" stroke="var(--coral)" stroke-width="1.5" stroke-linejoin="round"/>
      </svg>
      <h3>Nothing to answer</h3>
      <p>Add a Chat block to a page and buyers can ask questions; the chat answers from the answers you write. Whatever it can't answer, and anyone who asks for a person, shows up here, so you can teach it in one step.</p>
    </div>
  </div>
<?php else: ?>
  <p class="muted" style="margin:-6px 0 18px">What buyers typed that no answer fitted, most asked first. Add their words to an answer, or write a new one: the chat learns it at once.</p>
  <div class="stack">
    <?php foreach ($open as $q): $rules = $answers[(int) $q['step_id']] ?? []; ?>
      <div class="card">
        <div class="card-body">
          <p style="margin:0 0 4px;font-size:17px;font-weight:650">“<?= e($q['question']) ?>”</p>
          <p class="small muted" style="margin:0">
            <?= e($q['step_name']) ?> · <?= e($q['flow_name']) ?> · asked <?= (int) $q['times'] === 1 ? 'once' : (int) $q['times'] . ' times' ?>, last <?= e(ago($q['last_at'])) ?>
            <?php if ($q['kind'] === 'person'): ?> · <span class="pill plain">Asked for a person</span><?php endif; ?>
          </p>
          <details style="margin-top:12px">
            <summary class="btn sm"><?= icon('chat', 'sm') ?>Teach the chat</summary>
            <form method="post" action="<?= e(studio_url('chat/' . $q['id'])) ?>" class="stack" style="margin-top:14px">
              <?= csrf_field() ?><input type="hidden" name="do" value="teach">
              <div class="field"><label for="r<?= (int) $q['id'] ?>">Answer it with</label>
                <select class="select" id="r<?= (int) $q['id'] ?>" name="rule">
                  <?php foreach ($rules as $i => $label): ?><option value="<?= (int) $i ?>"><?= e($label) ?></option><?php endforeach; ?>
                  <option value="new"<?= $rules ? '' : ' selected' ?>>A new answer</option>
                </select></div>
              <div class="field"><label for="w<?= (int) $q['id'] ?>">Words that should find it</label>
                <input class="input" id="w<?= (int) $q['id'] ?>" name="words" value="<?= e($q['question']) ?>" maxlength="400">
                <span class="help">Keep the words that matter, commas between them: “sabah, sarawak” finds it in any question with either word.</span></div>
              <div class="stack" data-when="rule=new"<?= $rules ? ' hidden' : '' ?>>
                <div class="field"><label for="t<?= (int) $q['id'] ?>">Button to tap (optional)</label><input class="input" id="t<?= (int) $q['id'] ?>" name="title" maxlength="40" placeholder="Delivery to Sabah"></div>
                <div class="field"><label for="a<?= (int) $q['id'] ?>">The answer</label><textarea class="textarea" id="a<?= (int) $q['id'] ?>" name="answer" rows="3"></textarea>
                  <span class="help">{price}, {product} and {pay} fill themselves in.</span></div>
              </div>
              <div class="row" style="gap:8px"><button class="btn primary">Save</button></div>
            </form>
          </details>
        </div>
        <div class="card-foot" style="display:flex;gap:8px;flex-wrap:wrap">
          <a class="btn sm ghost" href="<?= e(studio_url('steps/' . $q['step_id'] . '/edit')) ?>"><?= icon('layout', 'sm') ?>Open the page</a>
          <span class="spacer"></span>
          <form method="post" action="<?= e(studio_url('chat/' . $q['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="done"><button class="btn sm"><?= icon('check', 'sm') ?>Answered</button></form>
          <form method="post" action="<?= e(studio_url('chat/' . $q['id'])) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="btn sm ghost danger" aria-label="Remove this question"><?= icon('x', 'sm') ?>Remove</button></form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
