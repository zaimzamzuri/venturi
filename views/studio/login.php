<?php /** @var ?string $error */ ?>
<?php if (\Venturi\Demo::on()): ?>
<?php $over = !empty($_SESSION['demo_over']); unset($_SESSION['demo_over']); ?>
<div class="stack tight">
  <span class="label">Live demo</span>
  <h1>Try Venturi Studio</h1>
  <p class="lead">Get a demo store of your own, with a month of sales already in it. Change anything you like: nobody else sees it, and it's removed after <?= (int) \Venturi\Demo::minutes() ?> minutes.</p>
</div>
<?php if ($over): ?><div class="notice"><?= icon('clock') ?><div>Your demo store's time is up, and it's been removed. Open a fresh one whenever you like.</div></div><?php endif; ?>
<form method="post" action="<?= e(studio_url('demo')) ?>" class="stack">
  <?= csrf_field() ?>
  <button type="submit" class="btn primary lg block">Open my demo store <?= icon('arrow-right') ?></button>
</form>
<ul class="small muted" style="margin:0;padding-left:18px">
  <li>No sign-up, no email: the button signs you in.</li>
  <li>Buy from your own pages with test payments, and watch the order arrive.</li>
  <li>Emails aren't sent, and custom code doesn't run, in the public demo.</li>
</ul>
<details class="small muted">
  <summary>Team sign-in</summary>
<?php endif; ?>
<?php if (!\Venturi\Demo::on()): ?>
<div class="stack tight">
  <span class="label">Studio</span>
  <h1>Welcome back</h1>
  <p class="lead">Sign in to your flows, orders and contacts.</p>
</div>
<?php endif; ?>
<?php if ($error): ?><div class="notice bad"><?= icon('alert') ?><div><?= e($error) ?></div></div><?php endif; ?>
<form method="post" action="<?= e(studio_url('login')) ?>" class="stack">
  <?= csrf_field() ?>
  <div class="field"><label for="email">Email</label><input class="input big" id="email" name="email" type="email" value="<?= e(old('email')) ?>" autocomplete="username" required<?= \Venturi\Demo::on() ? '' : ' autofocus' ?>></div>
  <div class="field"><label for="password">Password</label><input class="input big" id="password" name="password" type="password" autocomplete="current-password" required></div>
  <button type="submit" class="btn <?= \Venturi\Demo::on() ? '' : 'primary ' ?>lg block">Sign in <?= icon('arrow-right') ?></button>
</form>
<?php if (\Venturi\Demo::on()): ?>
</details>
<?php else: ?>
<p class="small muted">Forgot it? The owner can set a new one in Settings › Team, or run <code class="mono">php venturi password you@example.com</code> on the server.</p>
<?php endif; ?>
