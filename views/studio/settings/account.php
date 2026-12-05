<?php
/** @var array $me @var array $recent */
use Venturi\Auth;
use Venturi\TwoStep;

$tz = new DateTimeZone((string) (current_store()['timezone'] ?? 'UTC') ?: 'UTC');
$on = TwoStep::enabled($me);
$left = $on ? TwoStep::recoveryLeft($me) : 0;
?>
<div class="page-head">
  <div class="t"><span class="label"><?= e(Auth::ROLES[$me['role']] ?? $me['role']) ?></span><h1>Your account</h1></div>
</div>

<form method="post" action="<?= e(studio_url('account')) ?>" class="sets" autocomplete="off" data-dirty><?= csrf_field() ?>
  <section class="set">
    <div class="set-t"><h2 class="h3">You</h2><p>Your name shows in the activity log. You sign in with this email.</p></div>
    <div class="card card-body form-grid">
      <div class="field"><label for="a-name">Name</label><input class="input" id="a-name" name="name" value="<?= e($me['name']) ?>" required maxlength="120" autocomplete="name"></div>
      <div class="field"><label for="a-email">Email</label><input class="input" id="a-email" type="email" name="email" value="<?= e($me['email']) ?>" required autocomplete="email"></div>
    </div>
  </section>

  <section class="set">
    <div class="set-t"><h2 class="h3">Password</h2><p>Changing it signs you out on every other device.</p></div>
    <div class="card card-body form-grid">
      <div class="field"><label for="a-new">New password</label><input class="input" id="a-new" type="password" name="new_password" minlength="10" autocomplete="new-password">
        <span class="help">At least 10 characters. A few words in a row is easy to remember and hard to guess.</span></div>
      <div class="field"><label for="a-new2">New password again</label><input class="input" id="a-new2" type="password" name="new_password2" autocomplete="new-password"></div>
      <div class="field full"><label for="a-cur">Current password <span class="muted">(to change your email or password)</span></label><input class="input" id="a-cur" type="password" name="current_password" autocomplete="current-password"></div>
    </div>
  </section>

  <div class="savebar"><span class="small muted" data-dirty-note hidden>Unsaved changes</span><button class="btn primary" type="submit"><?= icon('check') ?>Save</button></div>
</form>

<section class="set" id="two-step">
  <div class="set-t"><h2 class="h3">Two-step sign-in</h2><p>After your password, Studio asks for a code from an app on your phone. Someone who learns your password still can't get in.</p></div>
  <div class="card">
    <div class="card-body stack tight">
      <?php if ($on): ?>
        <div class="row"><span class="pill ok"><?= icon('shield', 'sm') ?>On</span>
          <span class="small muted">Since <?= e((new DateTimeImmutable($me['totp_enabled_at'], new DateTimeZone('UTC')))->setTimezone($tz)->format('j M Y')) ?> · <?= $left ?> recovery code<?= $left === 1 ? '' : 's' ?> left</span></div>
        <?php if ($left <= 3): ?><p class="small" style="color:var(--coral-ink, inherit)"><?= $left === 0 ? 'No recovery codes left: make new ones, in case you lose your phone.' : 'Only a few recovery codes left: make new ones.' ?></p><?php endif; ?>
      <?php else: ?>
        <div class="row"><span class="pill plain">Off</span><span class="small muted">Signing in takes your password only.<?= TwoStep::required() ? ' Your team asks everyone to turn it on.' : '' ?></span></div>
      <?php endif; ?>
    </div>
    <div class="card-foot">
      <?php if ($on): ?>
        <form method="post" action="<?= e(studio_url('account/two-step/codes')) ?>" class="row wraps" style="gap:8px"><?= csrf_field() ?>
          <input class="input sm" type="password" name="current_password" placeholder="Your password" aria-label="Your password, to make new recovery codes" autocomplete="current-password" required>
          <button class="btn sm" type="submit"><?= icon('key', 'sm') ?>New recovery codes</button></form>
        <span class="spacer"></span>
        <?php if (!TwoStep::required()): ?>
        <form method="post" action="<?= e(studio_url('account/two-step/off')) ?>" class="row wraps" style="gap:8px" data-confirm="Turn off two-step sign-in? Signing in will take only your password." data-confirm-ok="Turn it off"><?= csrf_field() ?>
          <input class="input sm" type="password" name="current_password" placeholder="Your password" aria-label="Your password, to turn off two-step sign-in" autocomplete="current-password" required>
          <button class="btn sm ghost" type="submit">Turn off</button></form>
        <?php endif; ?>
      <?php else: ?>
        <a class="btn primary sm" href="<?= e(studio_url('account/two-step')) ?>"><?= icon('shield', 'sm') ?>Turn it on</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php if ($recent): ?>
<section class="set">
  <div class="set-t"><h2 class="h3">What you did lately</h2><p>From the activity log.</p></div>
  <div class="card"><div class="rows">
    <?php foreach ($recent as $a): ?>
      <div class="r"><span class="grow small"><?= e(\Venturi\Core::activityText($a)) ?></span><span class="small muted nowrap"><?= time_ago($a['created_at']) ?></span></div>
    <?php endforeach; ?>
  </div></div>
</section>
<?php endif; ?>
