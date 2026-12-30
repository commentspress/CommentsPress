<?php
/**
 * Admin entry: routes to settings (config, SSO) or accounts (pages, moderation, contact forms).
 */
define('APP_INIT', true);
session_start(array('cookie_httponly' => true, 'cookie_samesite' => 'Lax'));
$GLOBALS['root'] = "../";
require_once __DIR__ . '/../library/paths.php';
if (!file_exists(__DIR__ . '/../config/db.php')) {
    header('Location: ' . cp_url('install/'));
    exit;
}
$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS);
if (!$action) {
    $action = filter_input(INPUT_GET, 'action', FILTER_SANITIZE_SPECIAL_CHARS);
}
require_once '../config/connections.php';
require_once '../library/functions.php';
require_once '../library/migrator.php';
require_once '../model/form-model.php';
require_once '../model/accounts-model.php';
require_once '../model/pages-model.php';
require_once '../model/reviews-model.php';
require_once '../model/configuration-model.php';
require_once '../model/clients-model.php';
require_once '../model/roles-model.php';
require_once '../model/conversations-model.php';
require_once '../model/dashboard-model.php';
require_once '../library/sso.php';

refreshUserSession();
/**
 * Finish a form: keep the result for the next page and go there, so a reload
 * does not send the form again.
 */
function admin_done($text, $action, $failed = false)
{
    $_SESSION['message'] = '<p class="' . ($failed ? 'error' : 'notice') . '">' . htmlspecialchars($text) . '</p>';
    header('Location: ' . cp_url('admin/' . ($action !== '' ? '?action=' . $action : '')));
    exit;
}

if (!IsLoggedInAndHasAccess(2)) {
    header('Location: ' . cp_url('accounts/'));
    exit;
}

// Client switcher: superadmins may scope the dashboard to a client (or "all").
$switchClient = filter_input(INPUT_GET, 'adminClient', FILTER_SANITIZE_SPECIAL_CHARS);
if ($switchClient !== null) {
    $_SESSION['adminClientId'] = $switchClient !== '' ? $switchClient : null;
}
$adminClientId = isset($_SESSION['adminClientId']) ? $_SESSION['adminClientId'] : null;

// Settings hold the signing secret and sign-in credentials, and the client list
// holds API keys, so they are for superadmins only.
$settingsActions = array('updateConfig', 'updateConfigData', 'addConfigData', 'saveMail', 'testEmail', 'sso', 'saveSsoSettings');
$ownerActions = array_merge($settingsActions, array('clients', 'createClient', 'saveClient', 'roles', 'assignRole'));
if (in_array($action, $ownerActions, true) && !IsLoggedInAndHasAccess(3)) {
    header('Location: ' . cp_url('admin/'));
    exit;
}

if (in_array($action, $settingsActions)) {
    require_once __DIR__ . '/settings.php';
    exit;
}
require_once __DIR__ . '/accounts.php';
