<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
header('Referrer-Policy: no-referrer'); // the address of this page holds the token
page_start('Confirm your email address', '', true);
?>
<form class="card" action="<?php echo cp_url('accounts/'); ?>" method="post">
  <input type="hidden" name="action" value="setEmailConfirmed">
  <input type="hidden" name="token" value="<?php echo cp_e($confirmToken); ?>">
  <p>Did you make the account for <?php echo cp_e($clientData['email']); ?>?</p>
  <button type="submit" class="btn">Yes, confirm it</button>
</form>
<?php page_end();
