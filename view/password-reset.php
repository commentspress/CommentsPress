<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
$resetToken = isset($resetToken) ? $resetToken : '';
header('Referrer-Policy: no-referrer'); // the address of this page holds the token
page_start($resetToken !== '' ? 'Choose a new password' : 'Reset your password', '', true);
?>
<form class="card" action="<?php echo cp_url('accounts/'); ?>" method="post">
  <?php if ($resetToken !== '') { ?>
    <input type="hidden" name="action" value="setPassword">
    <input type="hidden" name="token" value="<?php echo cp_e($resetToken); ?>">
    <?php cp_field('clientPassword', 'New password', '', array('type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'minlength' => 8, 'hint' => 'At least 8 characters, with an upper-case letter, a lower-case letter, a number and a symbol.')); ?>
    <button type="submit" class="btn">Save password</button>
  <?php } else { ?>
    <input type="hidden" name="action" value="sendReset">
    <?php cp_field('clientEmail', 'Email', isset($clientEmail) ? $clientEmail : '', array('type' => 'email', 'autocomplete' => 'username', 'required' => true, 'hint' => 'You get a link to choose a new password.')); ?>
    <button type="submit" class="btn">Send the link</button>
  <?php } ?>
</form>
<p><a href="<?php echo cp_url('accounts/?action=login'); ?>">Back to sign in</a></p>
<?php page_end();
