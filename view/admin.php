<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
$stats = getDashboardStats($adminClientId);
$pending = array();
try {
    $pending = $mySites === null ? migrator_pending(acmeConnect(), migrator_dir()) : array();
} catch (\Throwable $e) {
    error_log('CommentsPress dashboard: ' . $e->getMessage());
}
$cards = array(
    'moderate' => array('pendingComments', 'to review'),
    'flagged' => array('flagged', 'flagged'),
    'managePages' => array('totalComments', 'comments in all'),
    'contactForms' => array('contactForms', 'messages'),
    'conversations' => array('threads', 'chats'),
);
if ((int) $_SESSION['clientData']['clientLevel'] >= 3) {
    $cards['clients'] = array('clients', 'sites');
}
foreach (array_keys($cards) as $action) {
    if (!userCan($me, $adminClientId, adminActionRole($action))) {
        unset($cards[$action]);
    }
}
page_start('Dashboard', 'dashboard');
if (count($pending)) { ?>
  <form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
    <input type="hidden" name="action" value="upgradeDb">
    <h2>The database needs an update</h2>
    <p>This version of CommentsPress brings <?php echo count($pending); ?> database change<?php echo count($pending) === 1 ? '' : 's'; ?>. Back up the database first.</p>
    <button type="submit" class="btn">Update the database</button>
  </form>
<?php } ?>
<ul class="stats">
  <?php foreach ($cards as $action => $card) {
      echo '<li><a href="' . cp_url('cp-manage/?action=' . $action) . '"><strong>' . (int) $stats[$card[0]] . '</strong> ' . $card[1] . '</a></li>';
  } ?>
</ul>
<?php if ((int) $stats['totalComments'] === 0 && (int) $_SESSION['clientData']['clientLevel'] >= 3) { ?>
  <div class="card">
    <h2>Put comments on a page</h2>
    <p>Each site has a line of code to paste into its pages, and a switch that lets visitors comment without an account.</p>
    <a class="btn" href="<?php echo cp_url('cp-manage/?action=clients'); ?>">Open Sites</a>
  </div>
<?php } ?>
<p><a href="<?php echo cp_url('docs/swagger.php'); ?>">API documentation</a></p>
<?php page_end();
