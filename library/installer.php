<?php
/**
 * Shared installer helpers used by the web installer (install/index.php), the
 * silent CLI installer (install/cli.php), and the upgrade hook
 * (install/upgrade.php). Keeps the generated config/db.php and
 * config/connections.php in one place so all install paths stay consistent.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

require_once __DIR__ . '/db.php';

if (!function_exists('installer_db_config_php')) {
    /**
     * Render the config/db.php file contents from a connection-config array.
     *
     * @param array $cfg driver, server, port, dbname, sqlite_path, username, password
     * @return string PHP source
     */
    function installer_db_config_php(array $cfg)
    {
        $get = function ($k) use ($cfg) { return isset($cfg[$k]) ? $cfg[$k] : ''; };
        return "<?php\nreturn array(\n"
            . "  'driver' => " . var_export($get('driver') ?: 'mysql', true) . ",\n"
            . "  'server' => " . var_export($get('server'), true) . ",\n"
            . "  'port' => " . var_export($get('port'), true) . ",\n"
            . "  'dbname' => " . var_export($get('dbname'), true) . ",\n"
            . "  'sqlite_path' => " . var_export($get('sqlite_path'), true) . ",\n"
            . "  'username' => " . var_export($get('username'), true) . ",\n"
            . "  'password' => " . var_export($get('password'), true) . ",\n"
            . ");\n";
    }
}

if (!function_exists('installer_connections_php')) {
    /**
     * Render the config/connections.php file contents. The generated file reads
     * config/db.php and builds the DSN via db_build_dsn (so it is driver-agnostic),
     * and pulls SECRET / mail settings from the configuration table.
     *
     * @return string PHP source
     */
    function installer_connections_php()
    {
        return '<?php
if (!defined(\'APP_INIT\')) {
    require_once __DIR__ . \'/../library/defaultRouting.php\';
}
$GLOBALS[\'documentRoot\'] = \'/\';
require_once __DIR__ . \'/../library/db.php\';
$dbConfig = require __DIR__ . \'/db.php\';
function getConnConfig() {
    global $dbConfig;
    return $dbConfig;
}
function acmeConnect() {
    if (getenv(\'APP_ENV\') === \'testing\' && isset($GLOBALS[\'acme_test_db\'])) {
        return $GLOBALS[\'acme_test_db\'];
    }
    $config = getConnConfig();
    $password = isset($config[\'password\']) ? $config[\'password\'] : \'\';
    $username = isset($config[\'username\']) ? $config[\'username\'] : \'\';
    $dsn = db_build_dsn($config);
    $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
    try {
        return new PDO($dsn, $username, $password, $options);
    } catch (PDOException $e) {
        if (isset($GLOBALS[\'root\'])) {
            include $GLOBALS[\'root\'] . \'view/500.php\';
        } else {
            throw $e;
        }
        exit;
    }
}
require_once __DIR__ . \'/../model/configuration-model.php\';
function getMailConfig() {
    $map = array(\'From\' => \'mail_from\', \'Reply-To\' => \'mail_reply_to\', \'Host\' => \'mail_host\', \'Port\' => \'mail_port\', \'Username\' => \'mail_username\', \'Password\' => \'mail_password\', \'SendGridKey\' => \'mail_sendgrid_key\');
    $out = array(\'From\' => \'noreply@example.com\', \'To\' => \'\', \'Subject\' => \'\', \'Reply-To\' => \'\', \'Msg\' => \'\', \'Host\' => \'\', \'Port\' => \'587\', \'SendGridKey\' => \'\', \'Password\' => \'\', \'Username\' => \'\');
    foreach ($map as $key => $name) {
        $row = getConfigData($name);
        if ($row && isset($row[\'data\'])) {
            $out[$key] = $row[\'data\'];
        }
    }
    return $out;
}
$row = getConfigData(\'app_secret\');
define(\'SECRET\', ($row && isset($row[\'data\'])) ? $row[\'data\'] : \'CHANGEME!\');
$row = getConfigData(\'app_mail_method\');
define(\'MAILMETHOD\', ($row && isset($row[\'data\'])) ? $row[\'data\'] : \'disabled\');
define(\'Allowed_Origins\', \'*\');
define(\'Allowed_Methods\', \'GET,POST\');
define(\'DEBUG\', false);
define(\'DEMO\', false);
';
    }
}

if (!function_exists('installer_write_config')) {
    /**
     * Write config/db.php and config/connections.php under $configDir.
     *
     * @param string $configDir absolute path to the config/ directory
     * @param array  $cfg       connection config
     * @return bool
     */
    function installer_write_config($configDir, array $cfg)
    {
        $okA = file_put_contents($configDir . '/db.php', installer_db_config_php($cfg)) !== false;
        $okB = file_put_contents($configDir . '/connections.php', installer_connections_php()) !== false;
        return $okA && $okB;
    }
}

if (!function_exists('installer_upsert_config')) {
    /** Portable upsert of a single configuration key. */
    function installer_upsert_config($db, $name, $data)
    {
        $sql = db_upsert_sql($db, 'configuration', array('name', 'data'), array('name'), array('data'));
        $stmt = $db->prepare($sql);
        $stmt->execute(array(':name' => $name, ':data' => $data));
        $stmt->closeCursor();
    }
}

if (!function_exists('installer_create_admin')) {
    /**
     * Create (or upsert) an admin user. Requires generateUuid() and the users
     * table to exist. Returns the user id.
     */
    function installer_create_admin($db, $email, $plainPassword, $displayName = 'admin')
    {
        $existing = $db->prepare('SELECT id FROM users WHERE email = :e');
        $existing->execute(array(':e' => $email));
        $id = $existing->fetchColumn();
        $existing->closeCursor();
        $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
        if ($id) {
            $db->prepare('UPDATE users SET password = :p, clientLevel = :c WHERE id = :id')
               ->execute(array(':p' => $hash, ':c' => '3', ':id' => $id));
            return $id;
        }
        $id = function_exists('generateUuid') ? generateUuid() : bin2hex(random_bytes(16));
        $db->prepare('INSERT INTO users (id, email, displayName, password, clientLevel) VALUES (:id,:e,:d,:p,:c)')
           ->execute(array(':id' => $id, ':e' => $email, ':d' => $displayName, ':p' => $hash, ':c' => '3'));
        return $id;
    }
}
