<?php
/** @var array $store @var string $tab @var array $users @var ?array $new @var array $me */
use Venturi\Auth;
use Venturi\Controllers\Settings as C;

$tz = new DateTimeZone($store['timezone'] ?: 'UTC');
?>
<?= render('studio/settings/_tabs', ['tab' => $tab, 'store' => $store]) ?>

<?php if ($new): ?>
<div class="card newpass">
  <div class="card-body stack tight">
    <div class="row"><?= icon('check-circle') ?><b><?= e($new['name']) ?> can sign in now.</b></div>
    <p class="small muted">Send them these, through a private message. The password is shown only this once; they can change it in Your account.</p>
    <div class="kv mono small"><span>Address</span><span><?= e(studio_url()) ?></span><span>Email</span><span><?= e($new['email']) ?></span><span>Password</span><span id="np-pass"><?= e($new['password']) ?></span></div>
    <textarea id="np-all" hidden>Sign in to our Venturi Studio: <?= e(studio_url()) ?>&#10;Email: <?= e($new['email']) ?>&#10;Password: <?= e($new['password']) ?>&#10;Please change the password in Your account after signing in.</textarea>
    <div><button class="btn sm hot" type="button" data-copy="#np-all" data-copied="Copied: paste it into a private message"><?= icon('copy', 'sm') ?>Copy the sign-in details</button></div>
  </div>
</div>
<?php endif; ?>

<section class="set">
  <div class="set-t"><h2 class="h3">People</h2><p>Everyone who can open Studio. Each person signs in with their own email, so the activity log shows who did what.</p></div>
  <div class="card">
    <div class="rows team">
      <?php foreach ($users as $u): $self = (int) $u['id'] === (int) $me['id']; $off = $u['disabled_at'] !== null; ?>
        <div class="r<?= $off ? ' off' : '' ?>">
          <span class="avatar"><?= e(initials($u['name'])) ?></span>
          <span class="grow"><b><?= e($u['name']) ?><?= $self ? ' <span class="muted">(you)</span>' : '' ?></b>
            <span class="small muted"><?= e($u['email']) ?> · <?= $off ? 'switched off' : ($u['last_login_at'] ? 'last in ' . time_ago($u['last_login_at']) : 'not signed in yet') ?><?= $u['totp_enabled_at'] ? ' · two-step sign-in on' : '' ?></span></span>
          <?php if ($self): ?>
            <span class="pill plain"><?= e(Auth::ROLES[$u['role']] ?? $u['role']) ?></span>
          <?php else: ?>
            <form method="post" action="<?= e(studio_url('settings/team')) ?>" data-fetch><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
              <select class="select sm" name="role" aria-label="<?= e($u['name']) ?>'s role" data-autosubmit><?php foreach (Auth::ROLES as $k => $l): ?><option value="<?= $k ?>"<?= $u['role'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></form>
            <div style="position:relative">
            <button class="btn ghost icon sm" type="button" data-menu="u-more-<?= (int) $u['id'] ?>" aria-haspopup="true" aria-expanded="false" aria-label="More for <?= e($u['name']) ?>"><?= icon('more') ?></button>
            <div class="menu hide" id="u-more-<?= (int) $u['id'] ?>" style="right:0;top:calc(100% + 6px)">
              <form method="post" action="<?= e(studio_url('settings/team')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="role" value="<?= e($u['role']) ?>">
                <input type="hidden" name="active" value="<?= $off ? '1' : '0' ?>"><button type="submit" role="menuitem"><?= icon($off ? 'play' : 'pause', 'sm') ?><?= $off ? 'Let them sign in again' : 'Switch off for now' ?></button></form>
              <?php if ($u['totp_enabled_at']): ?>
              <form method="post" action="<?= e(studio_url('settings/team/' . $u['id'] . '/two-step-off')) ?>" data-confirm="Turn off two-step sign-in for <?= e($u['name']) ?>? Do this when they lost their phone and their recovery codes." data-confirm-ok="Turn it off"><?= csrf_field() ?>
                <button type="submit" role="menuitem"><?= icon('shield', 'sm') ?>Turn off two-step sign-in</button></form>
              <?php endif; ?>
              <form method="post" action="<?= e(studio_url('settings/team/' . $u['id'] . '/remove')) ?>" data-confirm="Remove <?= e($u['name']) ?>? They can no longer sign in. What they did stays in the log." data-confirm-ok="Remove"><?= csrf_field() ?>
                <button type="submit" role="menuitem" class="danger"><?= icon('trash', 'sm') ?>Remove</button></form>
            </div>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="set">
  <div class="set-t"><h2 class="h3">Two-step sign-in</h2><p>A code from a phone app after the password. Each person turns it on in Your account; here you can ask everyone to.</p></div>
  <form class="card" method="post" action="<?= e(studio_url('settings/team-two-step')) ?>"><?= csrf_field() ?>
    <div class="card-body">
      <label class="check"><input type="checkbox" name="required" value="1"<?= \Venturi\TwoStep::required() ? ' checked' : '' ?>>
        <span><b>Everyone must use two-step sign-in</b><span class="help">Team members without it are asked to set it up the next time they open Studio, before anything else. <?= count(array_filter($users, fn($u) => $u['totp_enabled_at'] && !$u['disabled_at'])) ?> of <?= count(array_filter($users, fn($u) => !$u['disabled_at'])) ?> have it on.</span></span></label>
    </div>
    <div class="card-foot"><button class="btn sm" type="submit">Save</button></div>
  </form>
</section>

<section class="set">
  <div class="set-t"><h2 class="h3">Add a person</h2><p>They get a password to change after they sign in.</p>
    <dl class="roles small"><?php foreach (C::ROLE_HELP as $r => $h): ?><dt><?= e(Auth::ROLES[$r]) ?></dt><dd class="muted"><?= e($h) ?></dd><?php endforeach; ?></dl></div>
  <form class="card" method="post" action="<?= e(studio_url('settings/team')) ?>"><?= csrf_field() ?>
    <div class="card-body form-grid">
      <div class="field"><label for="t-name">Name</label><input class="input" id="t-name" name="name" required maxlength="120"></div>
      <div class="field"><label for="t-email">Email</label><input class="input" id="t-email" type="email" name="email" required></div>
      <div class="field full"><span class="flabel">Role</span>
        <div class="seg"><?php foreach (Auth::ROLES as $k => $l): ?><label class="segopt"><input type="radio" name="role" value="<?= $k ?>"<?= $k === 'staff' ? ' checked' : '' ?>><span><?= e($l) ?></span></label><?php endforeach; ?></div></div>
    </div>
    <div class="card-foot"><button class="btn primary" type="submit"><?= icon('plus') ?>Add</button></div>
  </form>
</section>
