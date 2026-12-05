<?php /** The second step of signing in: a code from the authenticator app, or a recovery code. @var ?string $error */ ?>
<div class="stack tight">
  <span class="label">Two-step sign-in</span>
  <h1>Enter your code</h1>
  <p class="lead">Open your authenticator app and type the 6-digit code it shows for Venturi.</p>
</div>
<?php if ($error): ?><div class="notice bad"><?= icon('alert') ?><div><?= e($error) ?></div></div><?php endif; ?>
<form method="post" action="<?= e(studio_url('login/code')) ?>" class="stack">
  <?= csrf_field() ?>
  <div class="field"><label for="code">Code</label>
    <input class="input big mono" id="code" name="code" autocomplete="one-time-code" maxlength="20" required autofocus placeholder="123456" spellcheck="false" autocapitalize="off"></div>
  <button type="submit" class="btn primary lg block">Sign in <?= icon('arrow-right') ?></button>
</form>
<p class="small muted">Lost your phone? Type one of your recovery codes instead (like <span class="mono">k7qm-3xpa</span>). No codes either: the owner can turn two-step sign-in off for you in Settings › Team, or run <code class="mono">php venturi two-step-off you@example.com</code> on the server.</p>
<form method="post" action="<?= e(studio_url('login/cancel')) ?>"><?= csrf_field() ?><button class="btn ghost sm" type="submit"><?= icon('arrow-left', 'sm') ?>Sign in as someone else</button></form>
