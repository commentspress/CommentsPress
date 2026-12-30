<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
$account = $_SESSION['clientData'];
$reviewArray = getUserReviews($account['id']);
page_start('Your account');
?>
<form class="card" action="<?php echo cp_url('accounts/'); ?>" method="post">
  <input type="hidden" name="action" value="updateClient">
  <p class="meta">Signed in as <strong><?php echo cp_e($account['email']); ?></strong></p>
  <?php cp_field('clientDisplayName', 'Name shown with your comments', $account['displayName'], array('autocomplete' => 'nickname', 'required' => true)); ?>
  <button type="submit" class="btn">Save name</button>
</form>
<form class="card" action="<?php echo cp_url('accounts/'); ?>" method="post">
  <input type="hidden" name="action" value="updatePassword">
  <h2>Change your password</h2>
  <?php
  if (empty($_SESSION['viaSso'])) {
      cp_field('currentPassword', 'Current password', '', array('type' => 'password', 'autocomplete' => 'current-password', 'required' => true));
  }
  cp_field('clientPassword', 'New password', '', array('type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'minlength' => 8, 'hint' => 'At least 8 characters, with an upper-case letter, a lower-case letter, a number and a symbol. Other devices are signed out.'));
  ?>
  <button type="submit" class="btn">Change password</button>
</form>
<h2>Your comments</h2>
<?php if (!count($reviewArray)) { ?>
  <p>You have not written any comments yet.</p>
<?php }
foreach ($reviewArray as $review) { ?>
  <div class="card">
    <p class="meta"><strong><?php echo cp_e($review['slug']); ?></strong>, <?php echo cp_date($review['created_at']); ?></p>
    <p class="said"><?php echo cp_e($review['commentText']); ?></p>
  </div>
<?php }
page_end();
