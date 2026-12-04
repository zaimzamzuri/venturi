<?php
/** @var array $store @var string $service @var string $docs @var string $prompt */
?>
<div class="page-head">
  <div class="t">
    <a class="crumb" href="<?= e(studio_url('payments')) ?>"><?= icon('arrow-left', 'sm') ?>Payments</a>
    <h1>Make a payment method with AI</h1>
    <span class="muted small">For any payment service with an API, in three steps. No coding needed.</span>
  </div>
  <div class="actions"><a class="btn" href="<?= e(studio_url('payments/blueprint.md')) ?>"><?= icon('download') ?>Blueprint (.md)</a></div>
</div>

<ol class="ai-steps">
  <li class="card">
    <span class="n">1</span>
    <div class="stack tight">
      <h2 class="h3">Name the service</h2>
      <p class="small muted">The payment service you want, and a link to its API documentation if you have it (it helps the AI get every detail right).</p>
      <form method="get" class="stack tight">
        <div class="form-grid">
          <div class="field"><label for="ai-s">Payment service</label><input class="input" id="ai-s" name="service" value="<?= e($service) ?>" placeholder="ToyyibPay, Midtrans, PayMongo, Paddle…" required maxlength="60"></div>
          <div class="field"><label for="ai-d">API documentation <span class="muted">(optional)</span></label><input class="input" id="ai-d" name="docs" value="<?= e($docs) ?>" placeholder="https://…" maxlength="300" type="url"></div>
        </div>
        <div><button class="btn primary" type="submit"><?= icon('sparkle') ?>Write the instructions</button></div>
      </form>
    </div>
  </li>

  <li class="card<?= $prompt === '' ? ' dim' : '' ?>">
    <span class="n">2</span>
    <div class="stack tight">
      <h2 class="h3">Paste it into an AI assistant</h2>
      <p class="small muted">Any assistant that writes code works. The instructions hold Venturi's blueprint, so the AI knows exactly which files to make and the rules that keep payments safe.</p>
      <?php if ($prompt !== ''): ?>
        <textarea class="textarea mono prompt" id="ai-prompt" rows="12" readonly><?= e($prompt) ?></textarea>
        <div class="row wraps"><button class="btn hot" type="button" data-copy="#ai-prompt" data-copied="Copied: paste it into your AI assistant"><?= icon('copy') ?>Copy the instructions</button>
          <span class="small muted"><?= number_format(mb_strlen($prompt)) ?> characters</span></div>
      <?php endif; ?>
    </div>
  </li>

  <li class="card<?= $prompt === '' ? ' dim' : '' ?>">
    <span class="n">3</span>
    <div class="stack tight">
      <h2 class="h3">Zip what it makes and upload it</h2>
      <p class="small muted">Put the files it gives you in a folder named like the id (for example <span class="mono"><?= e($service !== '' ? trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($service)), '-') : 'my-pay') ?></span>), zip the folder, and upload it. Venturi checks it before installing: if something is off, it says what, so you can paste that back to the AI.</p>
      <div><button class="btn" type="button" data-open="upload-dlg"><?= icon('upload') ?>Upload the zip</button></div>
      <p class="small muted">Then fill in the keys, turn on Test mode, and place a test order before taking real ones.</p>
    </div>
  </li>
</ol>

<dialog id="upload-dlg" aria-labelledby="up-h">
  <form class="dlg" method="post" action="<?= e(studio_url('packages/upload')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
    <input type="hidden" name="type" value="payment">
    <div class="dlg-head"><div><h2 id="up-h">Upload a payment method</h2><p>It's checked before anything is installed, and starts switched off.</p></div>
      <button type="button" class="btn ghost icon sm" data-close aria-label="Close"><?= icon('x') ?></button></div>
    <div class="dlg-body"><label class="drop"><input type="file" name="package" accept=".zip,application/zip" required><?= icon('upload', 'lg') ?><span data-file-name><b>Drop the .zip here</b> or click to choose</span></label></div>
    <div class="dlg-foot"><button type="button" class="btn" data-close>Cancel</button><button class="btn primary" type="submit"><?= icon('upload') ?>Check and install</button></div>
  </form>
</dialog>
