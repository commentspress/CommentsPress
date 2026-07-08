<?php
/**
 * First-time install: collect DB + Mail settings, test connections, save to DB.
 * Does not require config/connections.php. Prevents re-access once configured.
 */
define('APP_INIT', true);
session_start();
$GLOBALS['root'] = dirname(__DIR__) . '/';
require_once dirname(__DIR__) . '/library/db.php';
require_once dirname(__DIR__) . '/library/migrator.php';

/**
 * Supported database drivers for the installer.
 * @return array<string,string> driver => human label
 */
function installSupportedDrivers()
{
    return array(
        'mysql'  => 'MySQL / MariaDB',
        'pgsql'  => 'PostgreSQL',
        'sqlite' => 'SQLite (file)',
    );
}

/**
 * Absolute path to the schema file for a given driver.
 */
function installSchemaPath($driver)
{
    $root = dirname(__DIR__);
    if ($driver === 'sqlite') {
        return $root . '/sql/schema/sqlite.sql';
    }
    if ($driver === 'pgsql') {
        return $root . '/sql/schema/pgsql.sql';
    }
    // mysql canonical schema (double-semicolon delimited, with triggers)
    return $root . '/sql/acme-db.sql';
}

// Prevent re-access once fully configured
$dbConfigFile = dirname(__DIR__) . '/config/db.php';
$connectionsFile = dirname(__DIR__) . '/config/connections.php';
// only consider the app installed if both db config and connections file exist
if (file_exists($dbConfigFile) && file_exists($connectionsFile)) {
    $dbConfig = include $dbConfigFile;
    if (!empty($dbConfig) && is_array($dbConfig)) {
        header('Location: /');
        exit;
    }
}

$action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS);
if (!$action) {
    $action = filter_input(INPUT_GET, 'action', FILTER_SANITIZE_SPECIAL_CHARS);
}

$message = '';
$messageType = '';

// Test Connection: connect only; no DB creation, no SQL execution
if ($action === 'test_connection' || $action === 'test_db') {
    $driver = filter_input(INPUT_POST, 'db_driver', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'mysql';
    $host = filter_input(INPUT_POST, 'db_server', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'localhost';
    $port = filter_input(INPUT_POST, 'db_port', FILTER_SANITIZE_SPECIAL_CHARS) ?: '3306';
    $dbname = filter_input(INPUT_POST, 'db_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $sqlitePath = filter_input(INPUT_POST, 'db_sqlite_path', FILTER_SANITIZE_SPECIAL_CHARS);
    $username = filter_input(INPUT_POST, 'db_username', FILTER_SANITIZE_SPECIAL_CHARS);
    $password = filter_input(INPUT_POST, 'db_password', FILTER_SANITIZE_SPECIAL_CHARS);
    if ($driver === 'sqlite' ? empty($sqlitePath) : (empty($dbname) || empty($username))) {
        $message = $driver === 'sqlite'
            ? 'SQLite database file path is required.'
            : 'Database name and username are required.';
        $messageType = 'error';
    } else {
        $dsn = db_build_dsn(array(
            'driver' => $driver,
            'server' => $host,
            'port' => $port,
            'dbname' => $dbname,
            'sqlite_path' => $sqlitePath,
        ));
        $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
        try {
            new PDO($dsn, $username, $password, $options);
            $message = 'Connection test successful. Database is reachable.';
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Connection test failed: ' . htmlspecialchars($e->getMessage());
            $messageType = 'error';
        }
    }
}

if ($action === 'test_mail') {
    $host = filter_input(INPUT_POST, 'mail_host', FILTER_SANITIZE_SPECIAL_CHARS);
    $port = (int) filter_input(INPUT_POST, 'mail_port', FILTER_SANITIZE_NUMBER_INT) ?: 587;
    $encryption = strtolower(filter_input(INPUT_POST, 'mail_encryption', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'tls');
    $username = filter_input(INPUT_POST, 'mail_username', FILTER_SANITIZE_SPECIAL_CHARS);
    $password = filter_input(INPUT_POST, 'mail_password', FILTER_SANITIZE_SPECIAL_CHARS);
    if (empty($host)) {
        $message = 'Mail host is required.';
        $messageType = 'error';
    } else {
        $err = installTestSmtpConnection($host, $port, $encryption, $username, $password);
        if ($err === '') {
            $message = 'Mail (SMTP) connection successful.';
            $messageType = 'success';
        } else {
            $message = 'Mail connection failed: ' . htmlspecialchars($err);
            $messageType = 'error';
        }
    }
}

if ($action === 'save_settings') {
    $dbDriver = filter_input(INPUT_POST, 'db_driver', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'mysql';
    $dbHost = filter_input(INPUT_POST, 'db_server', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'localhost';
    $dbPort = filter_input(INPUT_POST, 'db_port', FILTER_SANITIZE_SPECIAL_CHARS) ?: '3306';
    $dbName = filter_input(INPUT_POST, 'db_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $dbSqlitePath = filter_input(INPUT_POST, 'db_sqlite_path', FILTER_SANITIZE_SPECIAL_CHARS);
    $dbUser = filter_input(INPUT_POST, 'db_username', FILTER_SANITIZE_SPECIAL_CHARS);
    $dbPass = filter_input(INPUT_POST, 'db_password', FILTER_SANITIZE_SPECIAL_CHARS);
    $initSchema = filter_input(INPUT_POST, 'init_schema', FILTER_SANITIZE_SPECIAL_CHARS);
    $loadSampleData = filter_input(INPUT_POST, 'load_sample_data', FILTER_SANITIZE_SPECIAL_CHARS);
    $doInitSchema = ($initSchema === '1' || $initSchema === 'on');
    $doLoadSampleData = ($loadSampleData === '1' || $loadSampleData === 'on');
    $mailHost = filter_input(INPUT_POST, 'mail_host', FILTER_SANITIZE_SPECIAL_CHARS);
    $mailPort = filter_input(INPUT_POST, 'mail_port', FILTER_SANITIZE_SPECIAL_CHARS) ?: '587';
    $mailUser = filter_input(INPUT_POST, 'mail_username', FILTER_SANITIZE_SPECIAL_CHARS);
    $mailPass = filter_input(INPUT_POST, 'mail_password', FILTER_SANITIZE_SPECIAL_CHARS);
    $mailEncryption = filter_input(INPUT_POST, 'mail_encryption', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'tls';
    $mailFrom = filter_input(INPUT_POST, 'mail_from', FILTER_SANITIZE_EMAIL);
    $mailReplyTo = filter_input(INPUT_POST, 'mail_reply_to', FILTER_SANITIZE_EMAIL);
    $mailSendGridKey = filter_input(INPUT_POST, 'mail_sendgrid_key', FILTER_SANITIZE_SPECIAL_CHARS);
    $appSecret = filter_input(INPUT_POST, 'app_secret', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'CHANGEME!';
    $appMailMethod = filter_input(INPUT_POST, 'app_mail_method', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'disabled';
    $appDocumentRoot = filter_input(INPUT_POST, 'app_document_root', FILTER_SANITIZE_SPECIAL_CHARS) ?: '/';

    $errors = array();
    if ($dbDriver === 'sqlite') {
        if (empty($dbSqlitePath)) {
            $errors[] = 'SQLite database file path is required.';
        }
    } elseif (empty($dbName) || empty($dbUser)) {
        $errors[] = 'Database name and username are required.';
    }
    if (empty($mailHost)) {
        $errors[] = 'Mail host is required.';
    }
    if (!empty($errors)) {
        $message = implode(' ', $errors);
        $messageType = 'error';
    } else {
        $pdo = null;
        $dbDsn = db_build_dsn(array(
            'driver' => $dbDriver,
            'server' => $dbHost,
            'port' => $dbPort,
            'dbname' => $dbName,
            'sqlite_path' => $dbSqlitePath,
        ));
        $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
        $dbExists = installDatabaseExists($dbDriver, $dbHost, $dbPort, $dbUser, $dbPass, $dbName, $dbSqlitePath);
        if ($dbExists) {
            // SQLite creates the file on connect, so it is always "reachable" here.
            try {
                $pdo = new PDO($dbDsn, $dbUser, $dbPass, $options);
            } catch (PDOException $e) {
                $message = 'Database connection failed: ' . htmlspecialchars($e->getMessage());
                $messageType = 'error';
            }
        } else {
            if ($doInitSchema) {
                $created = installCreateDatabase($dbDriver, $dbHost, $dbPort, $dbUser, $dbPass, $dbName, $dbSqlitePath);
                if ($created) {
                    $pdo = $created;
                } else {
                    $message = 'Could not create database. Check credentials and that the user has CREATE privilege.';
                    $messageType = 'error';
                }
            } else {
                $message = 'Database does not exist. Enable "Initialize schema" to create it, or create the database manually.';
                $messageType = 'error';
            }
        }
        if ($pdo !== null) {
            $stepMessages = array();
            if ($doInitSchema) {
                $schemaResult = installRunSchema($pdo, installSchemaPath($dbDriver));
                if ($schemaResult['skipped']) {
                    $stepMessages[] = 'Schema: tables already exist; skipped.';
                } elseif ($schemaResult['success']) {
                    $stepMessages[] = 'Schema created successfully.';
                } else {
                    $message = 'Schema creation failed: ' . $schemaResult['message'];
                    $messageType = 'error';
                    $stepMessages = array();
                }
            }
            // Record the schema version and apply any migrations beyond the
            // baseline (the freshly-created schema is adopted as 0001).
            if ($messageType !== 'error') {
                $migrationResults = migrator_run($pdo, migrator_dir());
                foreach ($migrationResults as $mr) {
                    if ($mr['status'] === 'error') {
                        $stepMessages[] = 'Migration ' . $mr['version'] . ' warning: ' . $mr['message'];
                    }
                }
                $stepMessages[] = 'Database at version ' . (migrator_current_version($pdo) ?: 'unknown') . '.';
            }
            if (!empty($stepMessages) && ($messageType !== 'error') && $doLoadSampleData) {
                $dataResult = installRunDataFile($pdo, dirname(__DIR__) . '/sql/acme-data.sql');
                if ($dataResult['success']) {
                    $stepMessages[] = 'Sample data loaded successfully.';
                } else {
                    $stepMessages[] = 'Sample data warning: ' . $dataResult['message'];
                }
            }
            if ($messageType !== 'error') {
                $err = installTestSmtpConnection($mailHost, (int) $mailPort, strtolower($mailEncryption), $mailUser, $mailPass);
                if ($err !== '') {
                    $message = 'Mail test failed. Save aborted: ' . htmlspecialchars($err);
                    $messageType = 'error';
                } else {
                    installWriteDbConfig(dirname(__DIR__) . '/config/db.php', $dbDriver, $dbHost, $dbPort, $dbName, $dbUser, $dbPass, $dbSqlitePath);
                    installWriteConnections(dirname(__DIR__));
                    $settings = array(
                        'db_driver' => $dbDriver,
                        'db_server' => $dbHost,
                        'db_port' => $dbPort,
                        'db_name' => $dbName,
                        'db_sqlite_path' => $dbSqlitePath,
                        'db_username' => $dbUser,
                        'db_password' => $dbPass,
                        'mail_host' => $mailHost,
                        'mail_port' => $mailPort,
                        'mail_username' => $mailUser,
                        'mail_password' => $mailPass,
                        'mail_encryption' => $mailEncryption,
                        'mail_from' => $mailFrom ?: 'noreply@example.com',
                        'mail_reply_to' => $mailReplyTo ?: $mailFrom ?: 'noreply@example.com',
                        'mail_sendgrid_key' => $mailSendGridKey,
                        'app_secret' => $appSecret,
                        'app_mail_method' => $appMailMethod,
                        'app_document_root' => $appDocumentRoot,
                        'installed' => '1',
                    );
                    installSaveSettings($pdo, $settings);
                    installInsertDefaultConfig($pdo);
                    if (!empty($stepMessages)) {
                        $_SESSION['install_steps'] = $stepMessages;
                    }
                    header('Location: /');
                    exit;
                }
            } else {
                $message = implode(' ', $stepMessages) . ' ' . $message;
            }
        }
    }
}

function installTestSmtpConnection($host, $port, $encryption, $username, $password)
{
    if ($encryption === 'ssl') {
        $host = 'ssl://' . $host;
    }
    $timeout = 5;
    $errno = 0;
    $errstr = '';
    $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
    if (!$fp) {
        return $errstr ?: "Could not connect to $host:$port (errno $errno)";
    }
    $response = fgets($fp, 512);
    fclose($fp);
    if ($response === false || strpos($response, '220') !== 0) {
        return 'SMTP greeting failed: ' . trim($response);
    }
    return '';
}

/**
 * Check if database exists (and is reachable with given credentials).
 * SQLite is file-based and is created on connect, so it always "exists".
 */
function installDatabaseExists($driver, $host, $port, $username, $password, $dbname, $sqlitePath = '')
{
    if ($driver === 'sqlite') {
        // Treat an existing, non-empty file as "exists"; a missing file will be
        // created by installCreateDatabase (connect creates it).
        return $sqlitePath !== '' && file_exists($sqlitePath);
    }
    $dsn = db_build_dsn(array('driver' => $driver, 'server' => $host, 'port' => $port, 'dbname' => $dbname));
    $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
    try {
        new PDO($dsn, $username, $password, $options);
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Create database and return PDO connected to it, or null on failure.
 */
function installCreateDatabase($driver, $host, $port, $username, $password, $dbname, $sqlitePath = '')
{
    $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
    try {
        if ($driver === 'sqlite') {
            // Opening the DSN creates the file.
            return new PDO(db_build_dsn(array('driver' => 'sqlite', 'sqlite_path' => $sqlitePath)), null, null, $options);
        }
        if ($driver === 'pgsql') {
            // Connect to the maintenance DB, then CREATE DATABASE (no IF NOT EXISTS in pg).
            $admin = new PDO('pgsql:host=' . $host . ';port=' . $port . ';dbname=postgres', $username, $password, $options);
            $safeName = '"' . str_replace('"', '""', $dbname) . '"';
            try {
                $admin->exec('CREATE DATABASE ' . $safeName);
            } catch (PDOException $e) {
                // ignore "already exists"; the connect below will confirm reachability
            }
            return new PDO(db_build_dsn(array('driver' => 'pgsql', 'server' => $host, 'port' => $port, 'dbname' => $dbname)), $username, $password, $options);
        }
        // mysql / mariadb
        $pdo = new PDO('mysql:host=' . $host . ';port=' . $port, $username, $password, $options);
        $safeName = '`' . str_replace('`', '``', $dbname) . '`';
        $pdo->exec('CREATE DATABASE IF NOT EXISTS ' . $safeName . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        return new PDO('mysql:host=' . $host . ';port=' . $port . ';dbname=' . $dbname, $username, $password, $options);
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Run schema SQL file. Returns array('success'=>bool, 'message'=>string, 'skipped'=>bool).
 * skipped=true if the configuration table already exists (idempotent).
 *
 * MySQL's canonical schema uses ';;' delimiters and triggers; the sqlite/pgsql
 * schema files use standard ';' statements, so the delimiter is chosen per driver.
 */
function installRunSchema($pdo, $sqlPath)
{
    $driver = db_driver($pdo);
    // Portable "does the configuration table already exist?" check.
    try {
        $stmt = $pdo->query('SELECT 1 FROM configuration LIMIT 1');
        if ($stmt !== false) {
            return array('success' => true, 'message' => '', 'skipped' => true);
        }
    } catch (PDOException $e) {
        // table missing — proceed to create the schema
    }
    if (!file_exists($sqlPath)) {
        return array('success' => false, 'message' => 'Schema file not found: ' . $sqlPath, 'skipped' => false);
    }
    $content = file_get_contents($sqlPath);
    $lines = explode("\n", $content);
    $commands = '';
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line !== '' && substr($line, 0, 2) !== '--') {
            $commands .= $line . "\n";
        }
    }
    // MySQL canonical file is ';;'-delimited (to accommodate triggers); the
    // other drivers use a single ';'.
    $delimiter = ($driver === 'mysql') ? ';;' : ';';
    $parts = explode($delimiter, $commands);
    $lastError = '';
    foreach ($parts as $sql) {
        $sql = trim($sql);
        if ($sql !== '') {
            try {
                $pdo->exec($sql);
            } catch (PDOException $e) {
                $lastError = $e->getMessage();
            }
        }
    }
    return array('success' => true, 'message' => $lastError, 'skipped' => false);
}

/**
 * Run data file (e.g. acme-data.sql). Returns array('success'=>bool, 'message'=>string).
 * Removes DO SLEEP to avoid blocking. Uses multi-statement execution when available.
 */
function installRunDataFile($pdo, $sqlPath)
{
    if (!file_exists($sqlPath)) {
        return array('success' => false, 'message' => 'File not found.');
    }
    $content = file_get_contents($sqlPath);
    $content = preg_replace('/^\s*DO\s+SLEEP\s*\([^)]+\)\s*;/mi', '-- DO SLEEP removed for install', $content);
    // The multi-statements attribute is MySQL-only; SQLite and PostgreSQL PDO
    // drivers accept several ';'-separated statements in one exec() natively.
    $isMysql = (db_driver($pdo) === 'mysql') && defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS');
    try {
        if ($isMysql) {
            $pdo->setAttribute(PDO::MYSQL_ATTR_MULTI_STATEMENTS, true);
        }
        $pdo->exec($content);
        if ($isMysql) {
            $pdo->setAttribute(PDO::MYSQL_ATTR_MULTI_STATEMENTS, false);
        }
        return array('success' => true, 'message' => '');
    } catch (PDOException $e) {
        if ($isMysql) {
            $pdo->setAttribute(PDO::MYSQL_ATTR_MULTI_STATEMENTS, false);
        }
        return array('success' => false, 'message' => $e->getMessage());
    }
}

function installWriteDbConfig($path, $driver, $host, $port, $dbname, $username, $password, $sqlitePath = '')
{
    $code = "<?php\nreturn array(\n"
        . "  'driver' => " . var_export($driver, true) . ",\n"
        . "  'server' => " . var_export($host, true) . ",\n"
        . "  'port' => " . var_export($port, true) . ",\n"
        . "  'dbname' => " . var_export($dbname, true) . ",\n"
        . "  'sqlite_path' => " . var_export($sqlitePath, true) . ",\n"
        . "  'username' => " . var_export($username, true) . ",\n"
        . "  'password' => " . var_export($password, true) . ",\n"
        . ");\n";
    file_put_contents($path, $code);
}

function installWriteConnections($root)
{
    $connPath = $root . '/config/connections.php';
    $content = '<?php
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
    file_put_contents($connPath, $content);
}

function installSaveSettings($pdo, $settings)
{
    $sql = db_upsert_sql($pdo, 'configuration', array('name', 'data'), array('name'), array('data'));
    $stmt = $pdo->prepare($sql);
    foreach ($settings as $name => $value) {
        $stmt->execute(array(':name' => $name, ':data' => $value));
    }
}

function installInsertDefaultConfig($pdo)
{
    $defaults = array(
        'manualPages' => 'false',
        'moderateComments' => 'false',
        'contactFormEmails' => 'admin@me.com',
        'unlimitedReplies' => 'false',
        'facebookToken' => '',
    );
    foreach ($defaults as $name => $data) {
        try {
            $pdo->prepare('INSERT IGNORE INTO configuration (name, data) VALUES (?, ?)')->execute(array($name, $data));
        } catch (PDOException $e) {
            // ignore
        }
    }
}

include dirname(__DIR__) . '/view/install.php';
