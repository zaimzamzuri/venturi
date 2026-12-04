<?php
/** @var array $store @var string $tab @var array $mail @var array $failed @var array $me */
$m = $mail;
?>
<?= render('studio/settings/_tabs', ['tab' => $tab, 'store' => $store]) ?>

<?php if ($m['mailer'] === 'log'): ?>
  <div class="notice warn"><?= icon('alert') ?><div><b>Emails aren't being sent.</b> They are written to the log for testing. Pick a sending method below before taking orders: buyers expect a receipt.</div></div>
<?php endif; ?>
<?php if ($failed): ?>
  <div class="notice bad"><?= icon('alert') ?><div><b><?= count($failed) ?> email<?= count($failed) === 1 ? '' : 's' ?> could not be sent.</b> The last reason: <?= e(mb_substr((string) $failed[0]['last_error'], 0, 300)) ?>
    <a class="linkish" href="<?= e(studio_url('settings/system')) ?>">Retry in System</a></div></div>
<?php endif; ?>

<form method="post" action="<?= e(studio_url('settings/email')) ?>" class="sets" autocomplete="off" data-dirty><?= csrf_field() ?>
  <section class="set">
    <div class="set-t"><h2 class="h3">Who emails come from</h2><p>Receipts, payment instructions and your new-order emails. Every store uses these; each store's name shows as the sender of its receipts.</p></div>
    <div class="card card-body form-grid">
      <div class="field"><label for="m-from">From address</label><input class="input" id="m-from" type="email" name="from_email" value="<?= e($m['from_email']) ?>" required placeholder="orders@yourbrand.com">
        <span class="help">Use an address on your own domain, so emails don't land in spam.</span></div>
      <div class="field"><label for="m-name">From name <span class="muted">(for emails without a store)</span></label><input class="input" id="m-name" name="from_name" value="<?= e($m['from_name']) ?>" maxlength="80" placeholder="Venturi"></div>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">How they are sent</h2><p>An email service's SMTP (Amazon SES, Postmark, Brevo, Mailgun, your host's mail server…) is the most reliable.</p></div>
    <div class="card card-body stack">
      <div class="choices cols-3" role="radiogroup" aria-label="Sending method">
        <?php foreach (['smtp' => ['SMTP', 'Through an email service or mail server', 'mail'], 'mail' => ['This server', 'PHP\'s mail(): works on many hosts', 'desktop'], 'log' => ['Don\'t send', 'Only write them to a log, for testing', 'pause']] as $k => [$l, $d, $ic]): ?>
          <label class="choice"><input type="radio" name="mailer" value="<?= $k ?>"<?= $m['mailer'] === $k ? ' checked' : '' ?> data-show-when="mailer"><span class="ic"><?= icon($ic) ?></span><span class="txt"><b><?= e($l) ?></b><span><?= e($d) ?></span></span></label>
        <?php endforeach; ?>
      </div>
      <div class="form-grid" data-when="mailer=smtp">
        <div class="field"><label for="m-host">SMTP server</label><input class="input mono" id="m-host" name="host" value="<?= e($m['host']) ?>" placeholder="smtp.example.com" spellcheck="false"></div>
        <div class="field"><label for="m-port">Port</label><input class="input num" id="m-port" name="port" value="<?= e($m['port'] ?: '587') ?>" inputmode="numeric"></div>
        <div class="field"><label for="m-enc">Security</label>
          <select class="select" id="m-enc" name="encryption"><?php foreach (['tls' => 'STARTTLS (usually port 587)', 'ssl' => 'SSL/TLS (usually port 465)', 'none' => 'None (not recommended)'] as $k => $l): ?><option value="<?= $k ?>"<?= ($m['encryption'] ?: 'tls') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="m-user">Username</label><input class="input mono" id="m-user" name="username" value="<?= e($m['username']) ?>" spellcheck="false" autocomplete="off"></div>
        <div class="field full"><label for="m-pass">Password</label><input class="input mono" id="m-pass" type="password" name="password" autocomplete="new-password" placeholder="<?= $m['has_password'] ? '•••••••• saved: type to replace' : '' ?>">
          <?php if ($m['has_password']): ?><label class="row small muted"><input type="checkbox" name="clear_password" value="1"> Remove the saved password</label><?php endif; ?>
          <span class="help">Stored encrypted. Many services call it an SMTP key or API key.</span></div>
      </div>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">What the emails say</h2><p>Subjects, titles and every line of the receipt.</p></div>
    <div class="card card-body row between wraps">
      <span class="small">Change them per store in <b>Wording › Emails</b>. New-order emails to you can be switched off in <b>Store</b>.</span>
      <a class="btn sm" href="<?= e(studio_url('settings/wording')) ?>"><?= icon('pencil', 'sm') ?>Change the wording</a>
    </div>
  </section>

  <div class="savebar">
    <button class="btn" type="button" data-post-form="<?= e(studio_url('settings/email/test')) ?>"><?= icon('mail') ?>Send a test to <?= e($me['email']) ?></button>
    <span class="grow"></span><span class="small muted" data-dirty-note hidden>Unsaved changes</span>
    <button class="btn primary" type="submit"><?= icon('check') ?>Save</button>
  </div>
</form>
