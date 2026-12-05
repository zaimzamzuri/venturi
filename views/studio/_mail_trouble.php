<?php
/** Emails that haven't gone out (Mailer::trouble()), on Today and Settings > Email.
 *  @var array $trouble @var bool $onEmailPage */
$n = (int) $trouble['n'];
$gone = (int) $trouble['given_up'];
?>
<div class="notice bad" role="status"><?= icon('alert') ?><div>
  <b><?= $n === 1 ? '1 email hasn\'t gone out' : $n . ' emails haven\'t gone out' ?></b> in the last 7 days, so buyers may be missing their receipts and payment instructions.
  The last reason: <?= e(mb_substr((string) $trouble['why'], 0, 300)) ?>
  <?= $gone ? ($gone === 1 ? '1 of them was' : $gone . ' of them were') . ' given up after several tries.' : 'Venturi keeps trying each one for a while.' ?>
  <?php if (empty($onEmailPage)): ?><a class="linkish" href="<?= e(studio_url('settings/email')) ?>">Set up sending</a><?php elseif ($gone): ?><a class="linkish" href="<?= e(studio_url('settings/system')) ?>">Retry them in System</a><?php endif; ?>
</div></div>
