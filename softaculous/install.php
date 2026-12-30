<?php
/**
 * Softaculous runs __install() after it has unpacked the files and created the
 * database. The functions named in install.xml check the form fields first.
 */
if (!defined('SOFTACULOUS')) {
    die('Hacking Attempt');
}

function __install()
{
    global $__settings, $error, $software;

    // Copies that are safe inside the quotes of the SQL file and of config/db.php.
    $__settings['cp_name'] = addslashes($__settings['admin_username']);
    $__settings['cp_email'] = addslashes($__settings['admin_email']);
    __database_settings();

    $__settings['cp_admin_id'] = __random_hex(16);
    $__settings['cp_client_id'] = __random_hex(16);
    $__settings['cp_client_key'] = __random_hex(24);
    $__settings['cp_secret'] = __new_secret();

    sdb_import($software['softname'] . '.sql');
    if (!empty($error)) {
        return false;
    }
    // The app counts as installed once this file exists, so it comes last.
    sconfigure('db.php', 'config/db.php');
}

/** The database details as config/db.php wants them. */
function __database_settings()
{
    global $__settings;

    $__settings['cp_dbpass'] = addcslashes($__settings['softdbpass'], "'\\");
    $host = explode(':', $__settings['softdbhost'], 2);
    $__settings['cp_dbhost'] = $host[0];
    $__settings['cp_dbport'] = isset($host[1]) && ctype_digit($host[1]) ? $host[1] : '3306';
}

/** Empty without a good random source: the app then makes its own. */
function __new_secret()
{
    return function_exists('random_bytes') ? __random_hex(32) : '';
}

/**
 * Run one statement on the install's database. sdb_query() returns neither rows
 * nor errors, so this uses the functions under it.
 *
 * @return array|bool the rows, true when there are none to return, or false
 */
function __site_query($sql)
{
    global $__settings, $error;

    $db = soft_mysql_connect($__settings['softdbhost'], $__settings['softdbuser'], $__settings['softdbpass'], true);
    if (!$db || !soft_mysql_select_db($__settings['softdb'], $db)) {
        $error[] = '{{err_db}}';
        return false;
    }
    $result = soft_mysql_query($sql, $db);
    if (!$result) {
        $error[] = '{{err_db}} ' . soft_mysql_error($db);
    }
    $rows = $result;
    if ($result && $result !== true) {
        $rows = array();
        while ($row = soft_mysql_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    soft_mysql_close($db);
    return $rows;
}

/** A text value for a statement, written so that nothing in it needs escaping. */
function __sql_text($text)
{
    return "_utf8mb4 X'" . bin2hex($text) . "'";
}

function __random_hex($bytes)
{
    return function_exists('random_bytes') ? bin2hex(random_bytes($bytes)) : srandstr($bytes * 2);
}

function __display_name($name)
{
    global $error;

    // Softaculous hands over text fields HTML-escaped. The app escapes on output.
    $name = trim(html_entity_decode($name, ENT_QUOTES, 'UTF-8'));
    if ($name === '') {
        $error[] = '{{err_name}}';
    }
    return $name;
}

function __email_address($email)
{
    global $error;

    $email = trim($email);
    // Not emailvalidation(): it turns away addresses with an apostrophe.
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $error[] = '{{err_ademail}}';
    }
    return $email;
}

function __ad_pass($password)
{
    global $error;

    if (!preg_match('/^(?=.*[[:digit:]])(?=.*[[:punct:]])(?=.*[A-Z])(?=.*[a-z])([^\s]){8,}$/', $password)) {
        $error[] = '{{err_pass}}';
        return $password;
    }
    return password_hash($password, PASSWORD_DEFAULT);
}
