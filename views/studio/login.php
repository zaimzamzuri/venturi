<?php /** @var ?string $error */ ?>
<div class="stack tight">
  <span class="label">Studio</span>
  <h1>Welcome back</h1>
  <p class="lead">Sign in to your flows, orders and contacts.</p>
</div>
<?php if ($error): ?><div class="notice bad"><?= icon('alert') ?><div><?= e($error) ?></div></div><?php endif; ?>
<form method="post" action="<?= e(studio_url('login')) ?>" class="stack">
  <?= csrf_field() ?>
  <div class="field"><label for="email">Email</label><input class="input big" id="email" name="email" type="email" value="<?= e(old('email')) ?>" autocomplete="username" required autofocus></div>
  <div class="field"><label for="password">Password</label><input class="input big" id="password" name="password" type="password" autocomplete="current-password" required></div>
  <button type="submit" class="btn primary lg block">Sign in <?= icon('arrow-right') ?></button>
</form>
<p class="small muted">Forgot it? The owner can set a new one in Settings › Team, or run <code class="mono">php venturi password you@example.com</code> on the server.</p>
