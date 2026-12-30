<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
// change document root if serving from somewhere else such as /
// debug options
error_reporting(E_ALL);
ini_set('display_errors', '1');
$GLOBALS['documentRoot'] = '/';
$GLOBALS['email_from'] = 'xxx@gmail.com';

define('Allowed_Origins', '*');
define('Allowed_Methods', 'GET,POST');
// jwt secret
define('SECRET', 'SECRET');
define('DEBUG', false);
define('DEMO', true);

function getFacebookSSO()
{
    return array(
        'clientId'          => 'xxx',
        'clientSecret'      => 'xxx',
        'redirectUri'       => 'http://localhost:8000/',
        'graphApiVersion'   => 'v2.10',
    );
}
function getConnConfig()
{
    return array(
        'server' => getenv('MYSQL_HOST') ? getenv('MYSQL_HOST') : '127.0.0.1',
        'port' => getenv('MYSQL_PORT') ? getenv('MYSQL_PORT') : '3306',
        'dbname' => getenv('MYSQL_DATABASE') ? getenv('MYSQL_DATABASE') : 'testcomments',
        'password' => getenv('MYSQL_PASSWORD') ? getenv('MYSQL_PASSWORD') : (getenv('MYSQL_ROOT_PASSWORD') ? getenv('MYSQL_ROOT_PASSWORD') : 'mysecretpw'),
        'username' => getenv('MYSQL_USER') ? getenv('MYSQL_USER') : (getenv('MYSQL_USERNAME') ? getenv('MYSQL_USERNAME') : 'root')
        // 'unix_socket' => '/tmp/mysql.sock'
    );
}

// http://localhost/acme/library/connections.php
function acmeConnect()
{
    // Testing environment: honor an injected in-memory test DB (see
    // tests/model/votesFlags_model_Test.php, tests/model/clients_model_Test.php).
    if (getenv('APP_ENV') === 'testing' && isset($GLOBALS['acme_test_db'])) {
        return $GLOBALS['acme_test_db'];
    }

    $config = getConnConfig();

    // same config from docker
    $server = $config['server'];
    $dbname = $config['dbname'];
    $password = $config['password'];
    $username = $config['username'];
    $port = $config["port"];
    $dsn = 'mysql:host=' . $server . ';port=' . $port . ';dbname=' . $dbname;
    $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
    // Create the actual connection object and assign it to a variable
    try {
        return new PDO($dsn, $username, $password, $options);
    } catch (PDOException $e) {
        $error = $e;
        if (isset($GLOBALS['root'])) {
            include $GLOBALS['root'] . 'view/500.php';
        } else {
            throw $error;
        }
        exit;
    }
}

function getMailConfig()
{
    return array(
        'From' => 'xxx@gmail.com',
        'To' => 'xx@gmail.com',
        'Subject' => 'test subject',
        'Reply-To' => 'xxx@gmail.com',
        'Msg' => 'test message',
        'Host' => 'smtp.gmail.com',
        'Port' => '465',
        'SendGridKey' => 'xxx',
        'Password' => 'xx',
        'Username' => 'xx@gmail.com'
    );
}
