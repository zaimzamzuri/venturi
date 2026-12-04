<?php
/** @var array $checks @var array $errors @var array $v */
use Venturi\Money;

$bad = array_filter($checks, fn($c) => !$c['ok']);
$blocking = array_filter($bad, fn($c) => $c['must']);
$err = fn(string $k) => isset($errors[$k]) ? '<span class="err">' . e($errors[$k]) . '</span>' : '';
?>
<div class="stack tight">
  <span class="label">Install · about a minute</span>
  <h1>Set up Venturi</h1>
  <p class="lead">Three things: where to keep the data, your account, and your first store.</p>
</div>

<?php if ($blocking): ?>
  <div class="notice bad"><?= icon('alert') ?><div><b>This server is missing something Venturi needs.</b>
    <ul><?php foreach ($blocking as $c): ?><li><?= e($c['label']) ?><?= $c['note'] ? ' — ' . e($c['note']) : '' ?></li><?php endforeach; ?></ul></div></div>
<?php elseif ($bad): ?>
  <div class="notice warn"><?= icon('info') ?><div><?php foreach ($bad as $c): ?><div><b><?= e($c['label']) ?>:</b> <?= e($c['note']) ?></div><?php endforeach; ?></div></div>
<?php endif; ?>
<?php if (isset($errors['form'])): ?><div class="notice bad"><?= icon('alert') ?><div><?= e($errors['form']) ?></div></div><?php endif; ?>
<?php if (isset($errors['db'])): ?><div class="notice bad"><?= icon('alert') ?><div><b>Database</b><br><?= e($errors['db']) ?></div></div><?php endif; ?>

<form method="post" action="<?= e(url('install')) ?>" class="stack" autocomplete="off">
  <?= csrf_field() ?>
  <fieldset class="stack tight">
    <h3><span class="faint">1</span>&nbsp; Database</h3>
    <p class="small muted">An empty MySQL or MariaDB database. Your host's control panel can make one.</p>
    <div class="form-grid">
      <div class="field"><label for="db_host">Host</label><input class="input" id="db_host" name="db_host" value="<?= e($v['db_host'] ?? '') ?>" required><?= $err('db_host') ?></div>
      <div class="field"><label for="db_port">Port</label><input class="input" id="db_port" name="db_port" inputmode="numeric" value="<?= e($v['db_port'] ?? '3306') ?>"></div>
      <div class="field full"><label for="db_name">Database name</label><input class="input" id="db_name" name="db_name" value="<?= e($v['db_name'] ?? '') ?>" required><?= $err('db_name') ?></div>
      <div class="field"><label for="db_user">User</label><input class="input" id="db_user" name="db_user" value="<?= e($v['db_user'] ?? '') ?>" required><?= $err('db_user') ?></div>
      <div class="field"><label for="db_pass">Password</label><input class="input" id="db_pass" name="db_pass" type="password" value=""></div>
    </div>
  </fieldset>
  <fieldset class="stack tight">
    <h3><span class="faint">2</span>&nbsp; Your account</h3>
    <div class="form-grid">
      <div class="field full"><label for="name">Your name</label><input class="input" id="name" name="name" value="<?= e($v['name'] ?? '') ?>" autocomplete="name" required><?= $err('name') ?></div>
      <div class="field full"><label for="email">Email</label><input class="input" id="email" name="email" type="email" value="<?= e($v['email'] ?? '') ?>" autocomplete="email" required><?= $err('email') ?></div>
      <div class="field full"><label for="password">Password</label><input class="input" id="password" name="password" type="password" minlength="10" autocomplete="new-password" required>
        <span class="help">At least 10 characters. A few random words work well.</span><?= $err('password') ?></div>
    </div>
  </fieldset>
  <fieldset class="stack tight">
    <h3><span class="faint">3</span>&nbsp; Your first store</h3>
    <div class="form-grid">
      <div class="field full"><label for="store">Store name</label><input class="input" id="store" name="store" value="<?= e($v['store'] ?? '') ?>" placeholder="Glow Lab" required><?= $err('store') ?></div>
      <div class="field"><label for="currency">Currency</label>
        <select class="select" id="currency" name="currency"><?php foreach (Money::options() as $code => $label): ?><option value="<?= e($code) ?>"<?= ($v['currency'] ?? '') === $code ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select><?= $err('currency') ?></div>
      <div class="field"><label for="country">Country</label><input class="input" id="country" name="country" maxlength="2" value="<?= e($v['country'] ?? '') ?>" placeholder="MY" style="text-transform:uppercase">
        <span class="help">Two letters, like MY, US, GB.</span></div>
    </div>
  </fieldset>
  <input type="hidden" name="timezone" data-tz value="<?= e($v['timezone'] ?? '') ?>">
  <button type="submit" class="btn hot lg block"<?= $blocking ? ' disabled' : '' ?>>Install Venturi <?= icon('arrow-right') ?></button>
  <p class="small muted" style="text-align:center">Venturi is free and open source (AGPL-3.0). Nothing is sent anywhere.</p>
</form>
