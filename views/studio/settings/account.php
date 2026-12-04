<?php
/** @var array $me @var array $recent */
use Venturi\Auth;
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
