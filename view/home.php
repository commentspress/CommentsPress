<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
page_start('Comments for your own websites');
?>
<p class="lead">CommentsPress adds comments, a contact form and chat to your pages, and keeps them in your own database.</p>
<p class="actions">
  <?php if (isset($_SESSION['loggedin'])) { ?>
    <a class="btn" href="<?php echo cp_url((int) $_SESSION['clientData']['clientLevel'] >= 2 ? 'admin/' : 'accounts/'); ?>"><?php echo (int) $_SESSION['clientData']['clientLevel'] >= 2 ? 'Open the dashboard' : 'Open your account'; ?></a>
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
      <li>test@me.com 2Manytests!</li>
      <li>admin@me.com 2Manytests!</li>
    </ul>
  </div>
<?php } ?>
<?php page_end();
