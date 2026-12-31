<?php
/**
 * CI connection config — env-driven and multi-driver.
 *
 * Copied to config/connections.php by the CI matrix. Reads the driver and
 * credentials from environment variables and builds the DSN via
 * library/db.php::db_build_dsn, so the same file works for MySQL/MariaDB,
 * PostgreSQL and SQLite. Honors the $GLOBALS['acme_test_db'] injection hook used
 * by unit tests.
 *
 * Env: DB_DRIVER, DB_SERVER, DB_PORT, DB_NAME, DB_USERNAME, DB_PASSWORD,
 *      DB_SQLITE_PATH.
 */
if (!defined('APP_INIT')) {
    require_once __DIR__ . '/../library/defaultRouting.php';
}
$GLOBALS['documentRoot'] = '/';
if (!isset($GLOBALS['root'])) {
    $GLOBALS['root'] = '';
}
require_once __DIR__ . '/../library/db.php';
require_once $GLOBALS['root'] . 'library/Core.php';

define('Allowed_Origins', '*');
define('Allowed_Methods', 'GET,POST');
define('SECRET', getenv('SECRET') ?: 'CHANGEME-ci');
define('DEBUG', true);
define('MAILMETHOD', 'disabled');
define('DEMO', false);

function getConnConfig()
{
    return array(
        'driver'      => getenv('DB_DRIVER') ?: 'mysql',
        'server'      => getenv('DB_SERVER') ?: '127.0.0.1',
        'port'        => getenv('DB_PORT') ?: '',
        'dbname'      => getenv('DB_NAME') ?: 'testcomments',
        'sqlite_path' => getenv('DB_SQLITE_PATH') ?: '',
        'username'    => getenv('DB_USERNAME') ?: 'root',
        'password'    => getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : '',
    );
}

function acmeConnect()
{
    // Honor an injected in-memory test DB (driver-agnostic unit tests).
    if (getenv('APP_ENV') === 'testing' && isset($GLOBALS['acme_test_db'])) {
        return $GLOBALS['acme_test_db'];
    }
    static $db = null;
    if ($db) {
        return $db;
    }
    $config = getConnConfig();
    $dsn = db_build_dsn($config);
    $username = isset($config['username']) ? $config['username'] : '';
    $password = isset($config['password']) ? $config['password'] : '';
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

function getMailConfig()
{
    return array(
        'From' => 'noreply@example.com', 'To' => '', 'Subject' => '', 'Reply-To' => '',
        'Msg' => '', 'Host' => '', 'Port' => '587', 'SendGridKey' => '', 'Password' => '', 'Username' => '',
    );
}
