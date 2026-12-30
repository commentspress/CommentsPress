<?php
/**
 * Softaculous runs __edit() when someone saves the installation details. The
 * account fields are optional: an empty one leaves that detail as it is.
 */
if (!defined('SOFTACULOUS')) {
    die('Hacking Attempt');
}
require_once __DIR__ . '/install.php';

/** @param array $installation the details as they were before */
function __edit($installation)
{
    global $__settings, $error;

    $typed = array();
    foreach (array('admin_username', 'admin_email', 'admin_pass', 'signon_username') as $field) {
        $typed[$field] = isset($_POST[$field]) && is_string($_POST[$field]) && trim($_POST[$field]) !== '';
    }
    if (!in_array(true, $typed, true)) {
        return;
    }
    $email = $typed['admin_email'] ? $__settings['admin_email'] : (isset($installation['admin_email']) ? $installation['admin_email'] : '');
    $email = html_entity_decode($email, ENT_QUOTES, 'UTF-8');
    if ($typed['admin_email']) {
        $email = __email_address($email);
    }
    $set = array();
    if ($typed['admin_username']) {
        $name = __display_name($__settings['admin_username']);
        $__settings['admin_username'] = $name;
        $set[] = 'displayName = ' . __sql_text($name);
    }
    if ($typed['admin_pass']) {
        $set[] = 'password = ' . __sql_text(__ad_pass($__settings['admin_pass']));
    }
    // $__settings is what Softaculous records about the install, so the password goes.
    unset($__settings['admin_pass']);
    if (!empty($error)) {
        return false;
    }

    $rows = __site_query("SELECT id, email FROM users WHERE clientLevel = '3'");
    if ($rows === false) {
        return false;
    }
    $id = !$typed['admin_email'] && count($rows) === 1 ? $rows[0]['id'] : __admin_id($rows, $email);
    if ((($set || $typed['admin_email']) && $id === null)
        || ($typed['signon_username'] && __admin_id($rows, html_entity_decode($__settings['signon_username'], ENT_QUOTES, 'UTF-8')) === null)) {
        $error[] = '{{err_no_admin}}';
        return false;
    }
    if ($set) {
        return __site_query('UPDATE users SET ' . implode(', ', $set) . ' WHERE id = ' . __sql_text($id)) !== false;
    }
}

/** The id of the admin with this address, or null. */
function __admin_id(array $admins, $email)
{
    foreach ($admins as $admin) {
        if (strcasecmp($admin['email'], trim($email)) === 0) {
            return $admin['id'];
        }
    }
    return null;
}
