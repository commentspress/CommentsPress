<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
require_once __DIR__ . '/../model/roles-model.php';
$admin = isset($_SESSION['clientData']) && opensAdmin($_SESSION['clientData']);
page_start('Comments for your own websites');
?>
<p class="lead">CommentsPress adds comments, a contact form and chat to your pages, and keeps them in your own database.</p>
<p class="actions">
  <?php if (isset($_SESSION['loggedin'])) { ?>
    <a class="btn" href="<?php echo cp_url($admin ? 'cp-manage/' : 'accounts/'); ?>"><?php echo $admin ? 'Open the dashboard' : 'Open your account'; ?></a>
  <?php } else { ?>
    <a class="btn" href="<?php echo cp_url('accounts/?action=login'); ?>">Sign in</a>
    <a class="btn plain" href="<?php echo cp_url('accounts/?action=registration'); ?>">Create an account</a>
  <?php } ?>
  <?php if (folder_exist('examples')) { ?>
    <a class="btn plain" href="<?php echo cp_url('examples/iframe.html'); ?>">See it on a page</a>
  <?php } ?>
</p>
<?php if (DEMO) { ?>
  <div class="card">
    <h2>Demo accounts</h2>
    <p>Use one of these or create your own. Everything is reset every three days.</p>
    <ul>
      <li>test@me.com Demo1234!</li>
      <li>admin@me.com Demo1234!</li>
    </ul>
  </div>
<?php } ?>
<?php page_end();
