<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
$stats = getDashboardStats($adminClientId);
$pending = array();
$oldFiles = $mySites === null ? installer_old_files(dirname(__DIR__)) : array();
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
if ($pending || $oldFiles) { ?>
  <form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
    <input type="hidden" name="action" value="upgradeDb">
    <h2>Finish the upgrade</h2>
    <?php if ($pending) { ?>
    <p>This version of CommentsPress brings <?php echo count($pending); ?> database change<?php echo count($pending) === 1 ? '' : 's'; ?>. Back up the database first.</p>
    <?php }
    if ($oldFiles) { ?>
    <p>Pages of the version before are still on the server and are no longer needed. They will be deleted: <?php echo htmlspecialchars(implode(', ', $oldFiles)); ?>.</p>
    <?php } ?>
    <button type="submit" class="btn">Finish the upgrade</button>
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
<?php if (apiDocsOn()) { ?>
<p><a href="<?php echo cp_url('docs/swagger.php'); ?>">API documentation</a></p>
<?php }
page_end();
