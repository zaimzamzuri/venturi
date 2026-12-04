<?php /** @var string $config */ ?>
<div class="stack tight">
  <span class="label">One last step</span>
  <h1>Save config.php</h1>
  <p class="lead">Everything is set up, but this server doesn't let Venturi write files in its own folder. Create a file named <b>config.php</b> next to the <b>app</b> folder with this inside, then reload.</p>
</div>
<textarea class="textarea mono" id="cfg" rows="12" readonly><?= e($config) ?></textarea>
<div class="row"><button type="button" class="btn primary" data-copy="#cfg"><?= icon('copy') ?>Copy</button><a class="btn" href="<?= e(url('studio')) ?>">I saved it, continue</a></div>
<div class="notice warn"><?= icon('lock') ?><div>Keep this file private. Its APP_KEY unlocks the payment keys Venturi stores.</div></div>
