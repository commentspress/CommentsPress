<?php
/**
 * First-time install: collect DB + Mail settings, test connections, save to DB.
 * Does not require config/connections.php. Prevents re-access once configured.
 */
define('APP_INIT', true);
session_start();
$GLOBALS['root'] = dirname(__DIR__) . '/';

// Prevent re-access once configured
$dbConfigFile = dirname(__DIR__) . '/config/db.php';
if (file_exists($dbConfigFile)) {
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

if ($action === 'test_db') {
    $host = filter_input(INPUT_POST, 'db_server', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'localhost';
    $port = filter_input(INPUT_POST, 'db_port', FILTER_SANITIZE_SPECIAL_CHARS) ?: '3306';
    $dbname = filter_input(INPUT_POST, 'db_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $username = filter_input(INPUT_POST, 'db_username', FILTER_SANITIZE_SPECIAL_CHARS);
    $password = filter_input(INPUT_POST, 'db_password', FILTER_SANITIZE_SPECIAL_CHARS);
    if (empty($dbname) || empty($username)) {
        $message = 'Database name and username are required.';
        $messageType = 'error';
    } else {
        $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $dbname;
        $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
        try {
            new PDO($dsn, $username, $password, $options);
            $message = 'Database connection successful.';
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Database connection failed: ' . htmlspecialchars($e->getMessage());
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
    $dbHost = filter_input(INPUT_POST, 'db_server', FILTER_SANITIZE_SPECIAL_CHARS) ?: 'localhost';
    $dbPort = filter_input(INPUT_POST, 'db_port', FILTER_SANITIZE_SPECIAL_CHARS) ?: '3306';
    $dbName = filter_input(INPUT_POST, 'db_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $dbUser = filter_input(INPUT_POST, 'db_username', FILTER_SANITIZE_SPECIAL_CHARS);
    $dbPass = filter_input(INPUT_POST, 'db_password', FILTER_SANITIZE_SPECIAL_CHARS);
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
    if (empty($dbName) || empty($dbUser)) {
        $errors[] = 'Database name and username are required.';
    }
    if (empty($mailHost)) {
        $errors[] = 'Mail host is required.';
    }
    if (!empty($errors)) {
        $message = implode(' ', $errors);
        $messageType = 'error';
    } else {
        $dsn = 'mysql:host=' . $dbHost . ';port=' . $dbPort . ';dbname=' . $dbName;
        $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
        try {
            $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
        } catch (PDOException $e) {
            $message = 'Database connection failed: ' . htmlspecialchars($e->getMessage());
            $messageType = 'error';
        }
        if (!isset($pdo)) {
            // skip save
        } else {
            $err = installTestSmtpConnection($mailHost, (int) $mailPort, strtolower($mailEncryption), $mailUser, $mailPass);
            if ($err !== '') {
                $message = 'Mail test failed. Save aborted: ' . htmlspecialchars($err);
                $messageType = 'error';
            } else {
                installRunSchema($pdo, dirname(__DIR__) . '/sql/acme-db.sql');
                installWriteDbConfig(dirname(__DIR__) . '/config/db.php', $dbHost, $dbPort, $dbName, $dbUser, $dbPass);
                installWriteConnections(dirname(__DIR__));
                $settings = array(
                    'db_server' => $dbHost,
                    'db_port' => $dbPort,
                    'db_name' => $dbName,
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
                header('Location: /');
                exit;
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

function installRunSchema($pdo, $sqlPath)
{
    $content = file_get_contents($sqlPath);
    $lines = explode("\n", $content);
    $commands = '';
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line !== '' && substr($line, 0, 2) !== '--') {
            $commands .= $line . "\n";
        }
    }
    $parts = explode(';;', $commands);
    foreach ($parts as $sql) {
        $sql = trim($sql);
        if ($sql !== '') {
            try {
                $pdo->exec($sql);
            } catch (PDOException $e) {
                // ignore duplicate/drop errors
            }
        }
    }
}

function installWriteDbConfig($path, $host, $port, $dbname, $username, $password)
{
    $code = "<?php\nreturn array(\n"
        . "  'server' => " . var_export($host, true) . ",\n"
        . "  'port' => " . var_export($port, true) . ",\n"
        . "  'dbname' => " . var_export($dbname, true) . ",\n"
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
$dbConfig = require __DIR__ . \'/db.php\';
function getConnConfig() {
    global $dbConfig;
    return $dbConfig;
}
function acmeConnect() {
    $config = getConnConfig();
    $server = $config[\'server\'];
    $dbname = $config[\'dbname\'];
    $password = isset($config[\'password\']) ? $config[\'password\'] : \'\';
    $username = isset($config[\'username\']) ? $config[\'username\'] : \'\';
    $port = isset($config[\'port\']) ? $config[\'port\'] : \'3306\';
    $dsn = \'mysql:host=\' . $server . \';port=\' . $port . \';dbname=\' . $dbname;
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
    $stmt = $pdo->prepare('INSERT INTO configuration (name, data) VALUES (:name, :data) ON DUPLICATE KEY UPDATE data = VALUES(data)');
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
