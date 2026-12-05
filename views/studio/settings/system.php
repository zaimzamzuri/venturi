<?php
/**
 * @var array $store @var string $tab @var string $version @var string $php @var string $db @var array $checks @var array $writable
 * @var array $jobs @var array $failed @var string $lastRun @var array $problems @var string $mailer @var string $cron @var string $siteUrl
 * @var bool $pinned @var bool $redirect @var string $here @var int $workerSeen @var bool $recovery @var bool $litespeed @var bool $forced @var string $appUrl
 * @var bool $cloudflare
 */
$plain = $siteUrl !== '' && str_starts_with($siteUrl, 'http://') && !$forced;
$cronOk = $workerSeen > time() - 900;
$waiting = (int) ($jobs['waiting'] ?? 0);
$nFailed = (int) ($jobs['failed'] ?? 0);
$stale = $waiting > 0 && ($lastRun === '' || strtotime($lastRun . ' UTC') < time() - 600);
$missing = array_filter($checks, fn($c) => !$c[2] && !$c[3]);
$readonly = array_filter($writable, fn($w) => !$w[1]);
$issues = array_values(array_filter([
    $stale ? 'Background jobs are waiting and nothing ran lately: add the cron line below.' : '',
    $nFailed ? $nFailed . ' background job' . ($nFailed === 1 ? '' : 's') . ' failed: see below.' : '',
    $missing ? 'PHP is missing ' . implode(', ', array_map(fn($c) => $c[0], $missing)) . ': ask your host to turn ' . (count($missing) === 1 ? 'it' : 'them') . ' on.' : '',
    $readonly ? 'Venturi can\'t write to ' . implode(', ', array_map(fn($w) => $w[0], $readonly)) . '.' : '',
    $problems ? count($problems) . ' package' . (count($problems) === 1 ? '' : 's') . ' didn\'t load: see below.' : '',
    $mailer === 'log' ? 'Emails are written to the log, not sent. Change it in Email.' : '',
    $plain ? 'Your site\'s address starts with http://, so pages and links aren\'t secure. Add a certificate (most hosts give one free), open Studio at https://, then set the address below.' : '',
    !$plain && $siteUrl !== '' && !$redirect && !$forced && $appUrl === '' && str_starts_with($siteUrl, 'https://') ? 'Visitors who type http:// stay on it: turn on "Send http:// visitors to https://" below.' : '',
    $cloudflare ? 'Visitors reach this site through Cloudflare, so Venturi sees Cloudflare\'s address instead of each buyer\'s: ad matching and the limits against abuse work less well. If every visitor comes through Cloudflare, add define(\'TRUST_PROXY\', true); to config.php.' : '',
    $recovery && !$cronOk ? 'Unfinished order reminders are on, but no cron line runs the worker: reminders go out late, only when someone opens Studio or places an order.' : '',
]));
$allGood = !$issues;
?>
<?= render('studio/settings/_tabs', ['tab' => $tab, 'store' => $store]) ?>

<div class="health <?= $allGood ? 'ok' : 'warn' ?>">
  <span class="dot"></span>
  <div><b><?= $allGood ? 'Everything is running.' : (count($issues) === 1 ? 'One thing needs a look.' : count($issues) . ' things need a look.') ?></b>
    <?php if ($issues): ?><ul class="issues"><?php foreach ($issues as $i): ?><li><?= e($i) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <span class="small muted">Venturi <?= e($version) ?> · PHP <?= e($php) ?> · <?= e($db) ?></span></div>
</div>

<div class="grid side-r">
  <div class="stack">
    <section class="card">
      <div class="card-head"><div><h2 class="h3">Background jobs</h2><div class="sub">Emails, publishing, ad events and webhooks run in the background, so pages stay fast.</div></div></div>
      <div class="card-body stack">
        <div class="kpis three">
          <div class="kpi"><span class="label">Waiting</span><span class="v num"><?= number_format($waiting) ?></span></div>
          <div class="kpi"><span class="label">Failed</span><span class="v num<?= $nFailed ? ' bad' : '' ?>"><?= number_format($nFailed) ?></span></div>
          <div class="kpi"><span class="label">Last done</span><span class="v sm"><?= $lastRun ? time_ago($lastRun) : 'Never' ?></span></div>
        </div>
        <p class="small row <?= $cronOk ? 'muted' : '' ?>" style="gap:6px"><?= icon($cronOk ? 'check' : 'info', 'sm') ?><span><?= $workerSeen ? 'The cron worker last ran ' . time_ago(gmdate('Y-m-d H:i:s', $workerSeen)) . '.' : 'The cron worker hasn\'t run yet: jobs run after Studio and checkout visits only.' ?></span></p>
        <?php if ($stale): ?>
          <div class="notice warn"><?= icon('alert') ?><div><b>Jobs are waiting but nothing ran in the last 10 minutes.</b> Visits run a few jobs now and then, but a scheduled task is more reliable. Add this to the server's cron:</div></div>
        <?php else: ?>
          <p class="small muted">For the most reliable sending, run the worker every minute from the server's cron:</p>
        <?php endif; ?>
        <div class="copy"><code id="cron"><?= e($cron) ?></code><button class="btn sm ghost icon" type="button" data-copy="#cron" data-copied="Copied" aria-label="Copy the cron line"><?= icon('copy', 'sm') ?></button></div>
      </div>
      <?php if ($failed): ?>
      <div class="rows jobs">
        <?php foreach ($failed as $j): ?>
          <div class="r"><span class="tag mono"><?= e($j['type']) ?></span><span class="grow small"><?= e(mb_substr((string) $j['last_error'], 0, 220)) ?></span><span class="small muted nowrap"><?= time_ago($j['failed_at']) ?></span></div>
        <?php endforeach; ?>
      </div>
      <div class="card-foot">
        <form method="post" action="<?= e(studio_url('settings/system/clear')) ?>" data-confirm="Delete the failed jobs? They won't be tried again." data-confirm-ok="Delete"><?= csrf_field() ?><button class="btn sm ghost" type="submit">Clear them</button></form>
        <form method="post" action="<?= e(studio_url('settings/system/retry')) ?>"><?= csrf_field() ?><button class="btn sm primary" type="submit"><?= icon('refresh', 'sm') ?>Try them again</button></form>
      </div>
      <?php endif; ?>
    </section>

    <?php if ($activity): ?>
    <section class="card">
      <div class="card-head"><h2 class="h3">Who did what</h2><p class="small muted">The last changes made in Studio, newest first.</p></div>
      <div class="rows activity">
        <?php foreach ($activity as $a): ?>
          <div class="r"><span class="avatar xs" aria-hidden="true"><?= e(initials((string) ($a['who'] ?? 'V'))) ?></span><span class="grow small"><b><?= e($a['who'] ?? 'Venturi') ?></b> <?= e(lcfirst(\Venturi\Core::activityText($a))) ?></span><span class="small muted nowrap"><?= time_ago($a['created_at']) ?></span></div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($problems): ?>
    <section class="card">
      <div class="card-head"><h2 class="h3">Packages that didn't load</h2></div>
      <div class="rows"><?php foreach ($problems as $id => $msg): ?><div class="r"><span class="tag mono"><?= e($id) ?></span><span class="grow small"><?= e($msg) ?></span></div><?php endforeach; ?></div>
    </section>
    <?php endif; ?>
  </div>

  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2 class="h3">This server</h2></div>
      <div class="card-body stack tight">
        <ul class="ticks syschecks">
          <?php foreach ($checks as [$ext, $why, $ok, $optional]): ?>
            <li class="<?= $ok ? '' : ($optional ? 'opt' : 'no') ?>"><?= icon($ok ? 'check' : ($optional ? 'info' : 'x'), 'sm') ?><span><b class="mono"><?= e($ext) ?></b> <span class="muted"><?= e($why) ?></span></span></li>
          <?php endforeach; ?>
          <?php foreach ($writable as [$dir, $ok]): ?>
            <li class="<?= $ok ? '' : 'no' ?>"><?= icon($ok ? 'check' : 'x', 'sm') ?><span><b class="mono"><?= e($dir) ?></b> <span class="muted"><?= $ok ? 'writable' : 'not writable: give the web server write access' ?></span></span></li>
          <?php endforeach; ?>
          <li class="<?= $mailer === 'log' ? 'opt' : '' ?>"><?= icon($mailer === 'log' ? 'info' : 'check', 'sm') ?><span><b>Email</b> <span class="muted"><?= $mailer === 'log' ? 'written to the log, not sent' : ($mailer === 'smtp' ? 'sent by SMTP' : 'sent by this server') ?></span></span></li>
        </ul>
      </div>
    </section>
    <form class="card" method="post" action="<?= e(studio_url('settings/system/address')) ?>"><?= csrf_field() ?>
      <div class="card-head"><div><h2 class="h3">Site address</h2><div class="sub">Links in emails, and the canonical and share links of your pages, use it.</div></div></div>
      <div class="card-body stack">
        <?php if ($appUrl !== ''): ?><p class="small muted">APP_URL in config.php sets it: <span class="mono"><?= e($appUrl) ?></span>. Remove that line to set it here.</p><?php endif; ?>
        <div class="field"><label for="sy-url">Address</label><input class="input mono" id="sy-url" name="site_url" value="<?= e($siteUrl) ?>" placeholder="<?= e($here) ?>"<?= $appUrl !== '' ? ' disabled' : '' ?>>
          <?php if ($siteUrl !== $here): ?><span class="help">You're on <span class="mono"><?= e($here) ?></span> now.</span><?php endif; ?></div>
        <label class="row between toggle-row" for="sy-pin"><span><b>Keep this address</b><span class="help">Off: it follows the address you sign in at. On: signing in from another one (an IP, http://) changes nothing.</span></span>
          <span class="switch"><input type="checkbox" id="sy-pin" name="pinned" value="1"<?= $pinned ? ' checked' : '' ?>><span class="track"></span></span></label>
        <label class="row between toggle-row" for="sy-https"><span><b>Send http:// visitors to https://</b><span class="help"><?= $forced ? 'FORCE_HTTPS is set in config.php: your server or proxy decides this.' : 'Pages, Studio and order links. Secure cookies for buyers only work over https.' ?></span></span>
          <span class="switch"><input type="checkbox" id="sy-https" name="https_redirect" value="1"<?= $redirect ? ' checked' : '' ?><?= $forced ? ' disabled' : '' ?>><span class="track"></span></span></label>
        <?php if ($litespeed): ?><p class="small muted"><?= icon('info', 'sm') ?> On OpenLiteSpeed, keep lsphp's <i>Persistent Connection</i> off (persistConn 0): with it on, busy moments left some visitors without an answer in our tests.</p><?php endif; ?>
        <dl class="kv small"><dt>Studio</dt><dd class="mono"><?= e(studio_url()) ?></dd></dl>
      </div>
      <div class="card-foot"><button class="btn sm primary" type="submit"<?= $appUrl !== '' ? ' disabled' : '' ?>>Save</button></div>
    </form>
  </aside>
</div>
