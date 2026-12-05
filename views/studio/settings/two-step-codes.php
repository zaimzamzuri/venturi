<?php
/**
 * Ten recovery codes, shown once: each signs in once when the phone is lost.
 * @var array $codes @var bool $fresh
 */
?>
<div class="page-head">
  <div class="t"><a class="crumb" href="<?= e(studio_url('account')) ?>"><?= icon('arrow-left', 'sm') ?>Your account</a>
    <h1><?= $fresh ? 'Two-step sign-in is on' : 'New recovery codes' ?></h1>
    <span class="muted small"><?= $fresh ? 'Other devices were signed out: they sign in again with a code.' : 'The old codes no longer work.' ?></span></div>
</div>
<div class="notice warn"><?= icon('key') ?><div><b>Keep these codes somewhere safe, away from your phone.</b> If you lose the phone, each code signs you in once. They're shown only now.</div></div>
<section class="card">
  <div class="card-body">
    <ol class="recovery mono"><?php foreach ($codes as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ol>
    <textarea id="rc-all" hidden readonly><?= e("Venturi recovery codes (" . url() . ")\n" . implode("\n", $codes)) ?></textarea>
  </div>
  <div class="card-foot"><button class="btn" type="button" data-copy="#rc-all" data-copied="Codes copied"><?= icon('copy') ?>Copy them</button>
    <span class="spacer"></span><a class="btn primary" href="<?= e(studio_url('account')) ?>"><?= icon('check') ?>I've kept them</a></div>
</section>
<style>
  .recovery { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px 22px; margin: 0; padding-left: 22px; font-size: 17px; letter-spacing: .05em; }
</style>
