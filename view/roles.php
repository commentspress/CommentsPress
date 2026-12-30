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
<p>Give someone with an account a role on one site. A moderator can approve and delete comments there. An author is marked as one next to their comments. You and other superadmins can already do everything on every site.</p>
<form class="card" action="<?php echo cp_url('admin/'); ?>" method="post">
  <input type="hidden" name="action" value="assignRole">
  <?php
  cp_field('email', 'Email of their account', '', array('type' => 'email', 'required' => true));
  cp_select('clientId', 'Site', $sites, '');
  cp_select('role', 'Role', array('moderator' => 'Moderator', 'admin' => 'Admin', 'author' => 'Author', 'user' => 'No role'), 'moderator');
  ?>
  <button type="submit" class="btn">Set role</button>
</form>
<?php page_end();
