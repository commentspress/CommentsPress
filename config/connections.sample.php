<?php
/**
 * CommentsPress connection bootstrap — TEMPLATE (canonical).
 *
 * Copy to config/connections.php (git-ignored). This is the single source of
 * truth for connection setup; the older per-host connections-*.php variants are
 * deprecated. All values are resolved through library/config.php so you can set
 * them either in config/env.php or as real environment variables.
 *
 * PHP 7.4 compatible.
 */

if (!defined('APP_INIT')) {
    require_once __DIR__ . '/../library/defaultRouting.php';
}

if (!isset($GLOBALS['root'])) {
    $GLOBALS['root'] = '';
}
require_once __DIR__ . '/../library/config.php';
require_once $GLOBALS['root'] . 'library/Core.php';

define('Allowed_Origins', cpress_config('ALLOWED_ORIGINS', '*'));
define('Allowed_Methods', cpress_config('ALLOWED_METHODS', 'GET,POST'));
// Whoever knows this value can sign tokens, so there is no default.
if (strlen((string) cpress_config('SECRET', '')) < 32) {
    throw new RuntimeException('Set SECRET in config/env.php or the environment to a random string of at least 32 characters.');
}
define('SECRET', cpress_config('SECRET', ''));
define('DEBUG', filter_var(cpress_config('DEBUG', false), FILTER_VALIDATE_BOOLEAN));
define('MAILMETHOD', cpress_config('MAILMETHOD', 'disabled'));
define('DEMO', filter_var(cpress_config('DEMO', false), FILTER_VALIDATE_BOOLEAN));

/**
 * @return array{server:string,port:string,dbname:string,username:string,password:string,driver:string}
 */
function getConnConfig()
{
    return array(
        'driver'   => cpress_config('DB_DRIVER', 'mysql'),
        'server'   => cpress_config('DB_SERVER', 'localhost'),
        'port'     => cpress_config('DB_PORT', '3306'),
        'dbname'   => cpress_config('DB_NAME', 'commentspress'),
        'username' => cpress_config('DB_USERNAME', 'root'),
        'password' => cpress_config('DB_PASSWORD', ''),
    );
}

function acmeConnect()
{
    static $db = null;
    if ($db) {
        return $db;
    }
    $config   = getConnConfig();
    $server   = $config['server'];
    $dbname   = $config['dbname'];
    $port     = isset($config['port']) ? $config['port'] : '3306';
    $username = isset($config['username']) ? $config['username'] : '';
    $password = isset($config['password']) ? $config['password'] : '';
    // NOTE: multi-driver DSN building lands in a later milestone; mysql only for now.
    $dsn = 'mysql:host=' . $server . ';port=' . $port . ';dbname=' . $dbname;
    $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
    try {
        return $db = new PDO($dsn, $username, $password, $options);
    } catch (PDOException $e) {
        if (isset($GLOBALS['root'])) {
            include $GLOBALS['root'] . 'view/500.php';
        } else {
            throw $e;
        }
        exit;
    }
}

/**
 * @return array<string,string>
 */
function getMailConfig()
{
    return array(
        'From'        => cpress_config('MAIL_FROM', 'noreply@example.com'),
        'To'          => '',
        'Subject'     => '',
        'Reply-To'    => cpress_config('MAIL_REPLY_TO', ''),
        'Msg'         => '',
        'Host'        => cpress_config('MAIL_HOST', ''),
        'Port'        => cpress_config('MAIL_PORT', '587'),
        'Encryption'  => cpress_config('MAIL_ENCRYPTION', 'tls'),
        'SendGridKey' => cpress_config('MAIL_SENDGRID_KEY', ''),
        'Password'    => cpress_config('MAIL_PASSWORD', ''),
        'Username'    => cpress_config('MAIL_USERNAME', ''),
    );
}
