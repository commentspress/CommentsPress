<?php
/**
 * "Login as admin". Softaculous writes this file into the install with a new
 * one-time code each time, then opens it. It works once, for two minutes, and
 * deletes itself whether or not the code was right.
 */
require_once __DIR__ . '/library/paths.php';
// Worked out from this file, so while it still exists.
$admin_url = cp_url('admin/');
$written = (int) @filemtime(__FILE__);
@unlink(__FILE__);
if (function_exists('opcache_invalidate')) {
    @opcache_invalidate(__FILE__, true);
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$code = '[[autopass]]';
$given = isset($_GET['pass']) && is_string($_GET['pass']) ? $_GET['pass'] : '';
if (!preg_match('/^[A-Za-z0-9]{16,}$/', $code) || !hash_equals($code, $given) || time() - $written > 120) {
    http_response_code(403);
    die('This sign-in link has expired. Open it from Softaculous again.');
}
// The account chosen under the installation details, then the one made at install.
// A nowdoc, so an apostrophe in an address cannot end the string.
$emails = <<<'EMAILS'
[[signon_username]]
[[admin_email]]
EMAILS;

define('APP_INIT', true);
session_start(array('cookie_httponly' => true, 'cookie_samesite' => 'Lax'));
$GLOBALS['root'] = __DIR__ . '/';
require_once __DIR__ . '/config/connections.php';
require_once __DIR__ . '/library/functions.php';
require_once __DIR__ . '/model/accounts-model.php';

$admin = null;
foreach (explode("\n", $emails) as $email) {
    $found = getClient(trim(html_entity_decode($email, ENT_QUOTES, 'UTF-8')));
    if (!$admin && $found && (int) $found['clientLevel'] === 3) {
        $admin = $found;
    }
}
if (!$admin) {
    // Copied and imported installs have no address on record, and it can change in the app.
    $first = acmeConnect()->query("SELECT email FROM users WHERE clientLevel = '3' ORDER BY created_at, id LIMIT 1")->fetchColumn();
    $admin = $first === false ? null : getClient($first);
}
if (!$admin) {
    http_response_code(403);
    die('This site has no admin account.');
}
startUserSession($admin, true);
header('Location: ' . $admin_url);
