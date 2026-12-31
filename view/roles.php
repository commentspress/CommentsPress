<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
$sites = array();
try {
    foreach (listClients() as $row) {
        $sites[$row['id']] = $row['name'];
    }
} catch (\Throwable $th) {
    $_SESSION['message'] = '<p class="error">The sites could not be loaded. Open the dashboard and update the database.</p>';
}
page_start('Roles', 'roles', true);
?>
<p>Give someone with an account a role on one site. A moderator looks after its comments, reports and chats. An admin also gets its messages and pages. Guests cannot comment with the email address of an author. You and other superadmins can already do everything on every site.</p>
<form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
  <input type="hidden" name="action" value="assignRole">
  <?php
  cp_field('email', 'Email of their account', '', array('type' => 'email', 'required' => true));
  cp_select('clientId', 'Site', $sites, '');
  cp_select('role', 'Role', array('moderator' => 'Moderator', 'admin' => 'Admin', 'author' => 'Author', 'user' => 'No role'), 'moderator');
  ?>
  <button type="submit" class="btn">Set role</button>
</form>
<form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
  <input type="hidden" name="action" value="blockAccount">
  <h2>Block an account</h2>
  <p>They are signed out everywhere and cannot sign in, on any site. Their comments stay. Where guests can comment, they can still do that.</p>
  <?php cp_field('email', 'Email of their account', '', array('id' => 'block-email', 'type' => 'email', 'required' => true)); ?>
  <button type="submit" class="btn">Block</button>
</form>
<?php foreach (listBlockedAccounts() as $i => $row) { ?>
  <form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
    <input type="hidden" name="action" value="blockAccount">
    <input type="hidden" name="email" value="<?php echo cp_e($row['email']); ?>">
    <p><strong><?php echo cp_e($row['displayName']); ?></strong> (<?php echo cp_e($row['email']); ?>) is blocked.</p>
    <button type="submit" class="btn plain" name="unblock" value="1">Unblock</button>
  </form>
<?php } ?>
<?php page_end();
