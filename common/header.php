<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
$signedIn = isset($_SESSION['loggedin']);
$level = $signedIn && isset($_SESSION['clientData']['clientLevel']) ? (int) $_SESSION['clientData']['clientLevel'] : 0;
$active = isset($active) ? $active : '';
?>
<header class="cp-header">
  <div class="wrap">
    <?php include __DIR__ . '/brand.php'; ?>
    <div class="cp-links">
      <?php if ($signedIn) {
          if ($level >= 2 && $active === '') {
              echo '<a href="' . cp_url('admin/') . '">Dashboard</a>';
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
if ($level >= 2 && $active !== '') {
    $adminPages = array('dashboard' => 'Dashboard', 'moderate' => 'Comments', 'flagged' => 'Flagged', 'contactForms' => 'Messages', 'conversations' => 'Chats', 'managePages' => 'Pages');
    if ($level >= 3) {
        $adminPages += array('clients' => 'Sites', 'roles' => 'Roles', 'updateConfig' => 'Settings');
    }
    echo '<nav class="cp-nav" aria-label="Admin"><div class="wrap"><ul>';
    foreach ($adminPages as $page => $label) {
        echo '<li><a href="' . cp_url('admin/' . ($page === 'dashboard' ? '' : '?action=' . $page)) . '"' . ($page === $active ? ' aria-current="page"' : '') . '>' . $label . '</a></li>';
    }
    echo '</ul>';
    // Superadmins can narrow the lists to one site.
    $switcherClients = array();
    if ($level >= 3 && !in_array($active, array('clients', 'roles', 'updateConfig'), true)) {
        try {
            $switcherClients = listClients();
        } catch (\Throwable $e) {
            $switcherClients = array(); // a database from before sites existed
        }
    }
    if (count($switcherClients) > 1) {
        $currentScope = isset($_SESSION['adminClientId']) ? $_SESSION['adminClientId'] : '';
        echo '<form method="get" action="' . cp_url('admin/') . '"><input type="hidden" name="action" value="' . htmlspecialchars($active === 'dashboard' ? '' : $active) . '">';
        echo '<label for="cp-client-switch">Site</label><select id="cp-client-switch" name="adminClient" onchange="this.form.submit()"><option value="">All sites</option>';
        foreach ($switcherClients as $sc) {
            echo '<option value="' . htmlspecialchars($sc['id']) . '"' . ($currentScope == $sc['id'] ? ' selected' : '') . '>' . htmlspecialchars($sc['name']) . '</option>';
        }
        echo '</select><noscript><button class="btn plain">Show</button></noscript></form>';
    }
    echo '</div></nav>';
}
