<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
$signedIn = isset($_SESSION['loggedin']);
$level = $signedIn && isset($_SESSION['clientData']['clientLevel']) ? (int) $_SESSION['clientData']['clientLevel'] : 0;
$active = isset($active) ? $active : '';
require_once __DIR__ . '/../model/roles-model.php';
$account = $signedIn && isset($_SESSION['clientData']) ? $_SESSION['clientData'] : null;
$ownSites = adminSites($account);
$opensAdmin = $ownSites !== array();
?>
<header class="cp-header">
  <div class="wrap">
    <?php include __DIR__ . '/brand.php'; ?>
    <div class="cp-links">
      <?php if ($signedIn) {
          if ($opensAdmin && $active === '') {
              echo '<a href="' . cp_url('cp-manage/') . '">Dashboard</a>';
          }
          echo '<a href="' . cp_url('accounts/?action=modClient') . '">Account</a>';
          echo '<a href="' . cp_url('accounts/?action=logout') . '">Sign out</a>';
      } else {
          echo '<a href="' . cp_url('accounts/?action=login') . '">Sign in</a>';
      } ?>
    </div>
  </div>
</header>
<?php
if ($opensAdmin && $active !== '') {
    $adminPages = array('dashboard' => 'Dashboard', 'moderate' => 'Comments', 'flagged' => 'Flagged', 'contactForms' => 'Messages', 'conversations' => 'Chats', 'managePages' => 'Pages');
    $currentScope = isset($_SESSION['adminClientId']) ? $_SESSION['adminClientId'] : '';
    foreach (array_keys($adminPages) as $page) {
        if (!userCan($account, $currentScope, adminActionRole($page))) {
            unset($adminPages[$page]);
        }
    }
    if ($level >= 3) {
        $adminPages += array('clients' => 'Sites', 'roles' => 'Roles', 'updateConfig' => 'Settings');
    }
    echo '<nav class="cp-nav" aria-label="Admin"><div class="wrap"><ul>';
    foreach ($adminPages as $page => $label) {
        echo '<li><a href="' . cp_url('cp-manage/' . ($page === 'dashboard' ? '' : '?action=' . $page)) . '"' . ($page === $active ? ' aria-current="page"' : '') . '>' . $label . '</a></li>';
    }
    echo '</ul>';
    // Superadmins can narrow the lists to one site, others switch between their own.
    $switcherClients = $ownSites !== null ? $ownSites : array();
    if ($level >= 3 && !in_array($active, array('clients', 'roles', 'updateConfig'), true)) {
        try {
            $switcherClients = listClients();
        } catch (\Throwable $e) {
            $switcherClients = array(); // a database from before sites existed
        }
    }
    if (count($switcherClients) > 1) {
        echo '<form method="get" action="' . cp_url('cp-manage/') . '"><input type="hidden" name="action" value="' . htmlspecialchars($active === 'dashboard' ? '' : $active) . '">';
        echo '<label for="cp-client-switch">Site</label><select id="cp-client-switch" name="adminClient" onchange="this.form.submit()">' . ($ownSites === null ? '<option value="">All sites</option>' : '');
        foreach ($switcherClients as $sc) {
            echo '<option value="' . htmlspecialchars($sc['id']) . '"' . ($currentScope == $sc['id'] ? ' selected' : '') . '>' . htmlspecialchars($sc['name']) . '</option>';
        }
        echo '</select><noscript><button class="btn plain">Show</button></noscript></form>';
    }
    echo '</div></nav>';
}
