<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
page_start('Create an account', '', true);
?>
<form class="card" action="<?php echo cp_url('accounts/?action=registration'); ?>" method="post">
  <input type="hidden" name="action" value="register_user">
  <?php if ($popup) { ?><input type="hidden" name="popup" value="1"><?php } ?>
  <?php
  cp_field('clientDisplayName', 'Name shown with your comments', isset($clientDisplayName) ? $clientDisplayName : '', array('autocomplete' => 'nickname', 'required' => true));
  cp_field('clientEmail', 'Email', isset($clientEmail) ? $clientEmail : '', array('type' => 'email', 'autocomplete' => 'username', 'required' => true));
  cp_field('clientPassword', 'Password', '', array('type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'minlength' => 8, 'hint' => 'At least 8 characters, with an upper-case letter, a lower-case letter, a number and a symbol.'));
  ?>
  <button type="submit" class="btn">Create account</button>
</form>
<p>Already have one? <a href="<?php echo cp_url('accounts/?action=login' . ($popup ? '&popup=1' : '')); ?>">Sign in</a></p>
<?php page_end();
