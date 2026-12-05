<?php
/**
 * Turning on two-step sign-in: scan the QR code with an authenticator app (or type the key), then
 * type the code it shows to prove it works.
 * @var array $me @var string $secret @var string $uri @var ?string $error
 */
use Venturi\QrCode;
?>
<div class="page-head">
  <div class="t"><a class="crumb" href="<?= e(studio_url('account')) ?>"><?= icon('arrow-left', 'sm') ?>Your account</a><h1>Turn on two-step sign-in</h1>
    <span class="muted small">After your password, Studio asks for a code from your phone. Someone who learns your password still can't get in.</span></div>
</div>
<?php if ($error): ?><div class="notice bad"><?= icon('alert') ?><div><?= e($error) ?></div></div><?php endif; ?>

<form method="post" action="<?= e(studio_url('account/two-step')) ?>" class="sets" autocomplete="off"><?= csrf_field() ?>
  <section class="set">
    <div class="set-t"><h2 class="h3">1. Add Venturi to an authenticator app</h2>
      <p>Any app that makes 6-digit codes works: Google Authenticator, Microsoft Authenticator, 1Password, Bitwarden, Authy and others. In the app, add an account and scan this code.</p></div>
    <div class="card card-body twostep-qr">
      <div class="qr"><?= QrCode::svg($uri, ['label' => 'QR code to add Venturi to an authenticator app', 'size' => 200]) ?></div>
      <div class="stack tight">
        <span class="small muted">Can't scan it? Choose "enter a setup key" in the app and type:</span>
        <code class="mono key"><?= e(trim(chunk_split($secret, 4, ' '))) ?></code>
        <span class="small muted">Account: <?= e($me['email']) ?> · Time-based, 6 digits</span>
      </div>
    </div>
  </section>
  <section class="set">
    <div class="set-t"><h2 class="h3">2. Type the code it shows</h2><p>It changes every 30 seconds. This checks the app and Studio agree before it's turned on.</p></div>
    <div class="card card-body form-grid">
      <div class="field"><label for="ts-code">Code from the app</label>
        <input class="input mono" id="ts-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required placeholder="123456"></div>
    </div>
  </section>
  <div class="savebar"><a class="btn ghost" href="<?= e(studio_url('account')) ?>">Not now</a><button class="btn primary" type="submit"><?= icon('shield') ?>Turn it on</button></div>
</form>
<style>
  .twostep-qr { display: flex; gap: 22px; align-items: center; flex-wrap: wrap; }
  .twostep-qr .qr svg { display: block; width: 200px; height: 200px; border-radius: 10px; }
  .twostep-qr .key { font-size: 17px; letter-spacing: .06em; word-break: break-all; }
</style>
