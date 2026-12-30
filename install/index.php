<?php
/**
 * First-time setup in the browser: the database, the admin account and,
 * optionally, outgoing mail. Not reachable once the site is configured.
 *
 * The page is served from install/, so its links are relative to the folder
 * above it and work wherever the app is installed.
 */
define('APP_INIT', true);
session_start(array('cookie_httponly' => true, 'cookie_samesite' => 'Lax'));
$root = dirname(__DIR__);
$GLOBALS['root'] = $root . '/';
require_once $root . '/library/installer.php';
require_once $root . '/library/paths.php';

if (is_file($root . '/config/db.php') && is_file($root . '/config/connections.php')) {
    $existing = include $root . '/config/db.php';
    if (!empty($existing) && is_array($existing)) {
        header('Location: ../');
        exit;
    }
}

// The form is sent back with what was typed when something needs fixing.
header('Cache-Control: no-store');

$fields = array(
    'db_driver', 'db_server', 'db_port', 'db_name', 'db_username', 'db_password', 'db_sqlite_path',
    'admin_email', 'admin_password',
    'mail_method', 'mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_password',
    'mail_from', 'mail_reply_to', 'mail_sendgrid_key', 'sample_data',
);
$in = array('db_driver' => 'mysql', 'mail_method' => 'disabled', 'mail_encryption' => 'tls');
$errors = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields as $name) {
        $in[$name] = isset($_POST[$name]) && is_string($_POST[$name]) ? $_POST[$name] : '';
    }
    $in['site_url'] = cp_request_site();
    $result = installer_install($in, $root . '/config');
    if ($result['ok']) {
        $done = 'CommentsPress is installed. Sign in with the admin account you just created.';
        foreach ($result['notes'] as $note) {
            $done .= ' ' . $note;
        }
        $_SESSION['message'] = '<p class="notice">' . htmlspecialchars($done) . '</p>';
        header('Location: ../accounts/?action=login');
        exit;
    }
    $errors = $result['errors'];
}

$configWritable = is_writable($root . '/config');
$sqliteExample = dirname($root) . DIRECTORY_SEPARATOR . 'commentspress.sqlite';

include $root . '/view/install.php';
