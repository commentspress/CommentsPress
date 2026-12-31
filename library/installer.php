<?php
/**
 * Shared installer helpers used by the web installer (install/index.php), the
 * silent CLI installer (install/cli.php), and the upgrade hook
 * (install/upgrade.php). Keeps the generated config/db.php and
 * config/connections.php, and the install steps themselves, in one place so
 * all install paths stay consistent.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/migrator.php';

if (!function_exists('installer_db_config_php')) {
    /**
     * Render the config/db.php file contents from a connection-config array.
     *
     * @param array $cfg driver, server, port, dbname, sqlite_path, username, password,
     *                   and demo for a public demo site: true, or the
     *                   token that install/demo-reset.php asks for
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
            . (empty($cfg['demo']) ? '' : "  'demo' => " . var_export($cfg['demo'], true) . ",\n")
            . ");\n";
    }
}

if (!function_exists('installer_connections_php')) {
    /**
     * Render the config/connections.php file contents. The generated file reads
     * config/db.php and builds the DSN via db_build_dsn (so it is driver-agnostic),
     * and pulls SECRET / mail settings from the configuration table. A missing
     * secret, or the old shared placeholder, is replaced by a random one, since
     * tokens signed with a known secret can be forged.
     *
     * @return string PHP source
     */
    function installer_connections_php()
    {
        return '<?php
if (!defined(\'APP_INIT\')) {
    require_once __DIR__ . \'/../library/defaultRouting.php\';
}
require_once __DIR__ . \'/../library/Core.php\';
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
    static $db = null;
    if ($db) {
        return $db;
    }
    $config = getConnConfig();
    $password = isset($config[\'password\']) ? $config[\'password\'] : \'\';
    $username = isset($config[\'username\']) ? $config[\'username\'] : \'\';
    $dsn = db_build_dsn($config);
    $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
    try {
        return $db = new PDO($dsn, $username, $password, $options);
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
    $map = array(\'From\' => \'mail_from\', \'Reply-To\' => \'mail_reply_to\', \'Host\' => \'mail_host\', \'Port\' => \'mail_port\', \'Username\' => \'mail_username\', \'Password\' => \'mail_password\', \'Encryption\' => \'mail_encryption\', \'SendGridKey\' => \'mail_sendgrid_key\');
    $out = array(\'From\' => \'noreply@example.com\', \'To\' => \'\', \'Subject\' => \'\', \'Reply-To\' => \'\', \'Msg\' => \'\', \'Host\' => \'\', \'Port\' => \'587\', \'Encryption\' => \'tls\', \'SendGridKey\' => \'\', \'Password\' => \'\', \'Username\' => \'\');
    foreach ($map as $key => $name) {
        $row = getConfigData($name);
        if ($row && isset($row[\'data\'])) {
            $out[$key] = $row[\'data\'];
        }
    }
    return $out;
}
$row = getConfigData(\'app_secret\');
$secret = ($row && isset($row[\'data\'])) ? $row[\'data\'] : \'\';
if ($secret === \'\' || $secret === \'CHANGEME!\') {
    $secret = bin2hex(random_bytes(32));
    setConfigValue(\'app_secret\', $secret);
}
define(\'SECRET\', $secret);
$row = getConfigData(\'app_mail_method\');
define(\'MAILMETHOD\', ($row && isset($row[\'data\'])) ? $row[\'data\'] : \'disabled\');
define(\'Allowed_Origins\', \'*\');
define(\'Allowed_Methods\', \'GET,POST\');
define(\'DEBUG\', false);
define(\'DEMO\', !empty($dbConfig[\'demo\']));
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

if (!function_exists('installer_drivers')) {
    /** @return array<string,string> driver => label */
    function installer_drivers()
    {
        return array(
            'mysql'  => 'MySQL or MariaDB',
            'pgsql'  => 'PostgreSQL',
            'sqlite' => 'SQLite (a file)',
        );
    }
}

if (!function_exists('installer_mail_methods')) {
    /** @return array<string,string> stored value => label */
    function installer_mail_methods()
    {
        return array(
            'disabled' => 'Off',
            'mail'     => "This server's own mail",
            'smtp'     => 'An SMTP server',
            'sendgrid' => 'SendGrid',
        );
    }
}

if (!function_exists('installer_password_ok')) {
    /** The same rule the sign-in and register pages apply. */
    function installer_password_ok($password)
    {
        return preg_match('/^(?=.*[[:digit:]])(?=.*[[:punct:]])(?=.*[A-Z])(?=.*[a-z])([^\s]){8,}$/', (string) $password) === 1;
    }
}

if (!function_exists('installer_validate_server')) {
    /** The MySQL and Postgres part of installer_validate(); $get gives a trimmed form value by name. */
    function installer_validate_server(callable $get)
    {
        $errors = array();
        if ($get('db_name') === '' || strpbrk($get('db_name'), ";'\"` ") !== false) {
            $errors['db_name'] = 'Enter the database name, without spaces, quotes or semicolons.';
        }
        if ($get('db_username') === '') {
            $errors['db_username'] = 'Enter the database username.';
        }
        if ($get('db_server') !== '' && strpbrk($get('db_server'), "; ") !== false) {
            $errors['db_server'] = 'The database host cannot contain spaces or semicolons.';
        }
        if ($get('db_port') !== '' && !ctype_digit($get('db_port'))) {
            $errors['db_port'] = 'The database port is a number.';
        }
        return $errors;
    }
}

if (!function_exists('installer_validate_database')) {
    /** The database part of installer_validate(). */
    function installer_validate_database(array $in)
    {
        $get = function ($k) use ($in) { return isset($in[$k]) ? trim((string) $in[$k]) : ''; };
        $errors = array();
        $driver = $get('db_driver');
        if (!array_key_exists($driver, installer_drivers())) {
            $errors['db_driver'] = 'Choose a database type.';
        } elseif ($driver === 'sqlite') {
            if ($get('db_sqlite_path') === '') {
                $errors['db_sqlite_path'] = 'Enter where the SQLite file should be kept.';
            }
        } else {
            $errors = installer_validate_server($get);
        }
        return $errors;
    }
}

if (!function_exists('installer_validate_mail')) {
    /** The email part of installer_validate(). */
    function installer_validate_mail(array $in)
    {
        $get = function ($k) use ($in) { return isset($in[$k]) ? trim((string) $in[$k]) : ''; };
        $errors = array();
        $method = $get('mail_method');
        if ($method === 'smtp' && $get('mail_host') === '') {
            $errors['mail_host'] = 'Enter the SMTP server, or turn email off.';
        }
        if ($method === 'sendgrid' && $get('mail_sendgrid_key') === '') {
            $errors['mail_sendgrid_key'] = 'Enter the SendGrid API key, or turn email off.';
        }
        if ($get('mail_from') !== '' && !filter_var($get('mail_from'), FILTER_VALIDATE_EMAIL)) {
            $errors['mail_from'] = 'The From address is not an email address.';
        }
        return $errors;
    }
}

if (!function_exists('installer_validate')) {
    /**
     * Check the install form before anything is touched.
     *
     * @param array $in see installer_install()
     * @return array<string,string> field name => what is wrong
     */
    function installer_validate(array $in)
    {
        $get = function ($k) use ($in) { return isset($in[$k]) ? trim((string) $in[$k]) : ''; };
        $errors = installer_validate_database($in);
        if (!filter_var($get('admin_email'), FILTER_VALIDATE_EMAIL)) {
            $errors['admin_email'] = 'Enter the email address you will sign in with.';
        }
        if (!installer_password_ok(isset($in['admin_password']) ? $in['admin_password'] : '')) {
            $errors['admin_password'] = 'Use at least 8 characters with an upper-case letter, a lower-case letter, a number and a symbol, and no spaces.';
        }
        return $errors + installer_validate_mail($in);
    }
}

if (!function_exists('installer_db_config')) {
    /** The config/db.php array for a submitted install form. */
    function installer_db_config(array $in)
    {
        $get = function ($k) use ($in) { return isset($in[$k]) ? trim((string) $in[$k]) : ''; };
        $driver = $get('db_driver') ?: 'mysql';
        if ($driver === 'sqlite') {
            return array(
                'driver'      => $driver,
                'server'      => '',
                'port'        => '',
                'dbname'      => '',
                'sqlite_path' => $get('db_sqlite_path'),
                'username'    => '',
                'password'    => '',
            );
        }
        $defaultPort = $driver === 'pgsql' ? '5432' : '3306';
        return array(
            'driver'      => $driver,
            'server'      => $get('db_server') ?: 'localhost',
            'port'        => $get('db_port') ?: $defaultPort,
            'dbname'      => $get('db_name'),
            'sqlite_path' => '',
            'username'    => $get('db_username'),
            'password'    => isset($in['db_password']) ? (string) $in['db_password'] : '',
        );
    }
}

if (!function_exists('installer_connect')) {
    /**
     * Connect to the database in $cfg. With $create, a missing MySQL or
     * PostgreSQL database is created first when the account is allowed to; a
     * SQLite file is created by connecting.
     *
     * @return PDO
     * @throws PDOException
     */
    function installer_connect(array $cfg, $create = false)
    {
        $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);
        if ($cfg['driver'] === 'sqlite') {
            return new PDO(db_build_dsn($cfg), null, null, $options);
        }
        try {
            return new PDO(db_build_dsn($cfg), $cfg['username'], $cfg['password'], $options);
        } catch (PDOException $first) {
            if (!$create) {
                throw $first;
            }
        }
        try {
            if ($cfg['driver'] === 'pgsql') {
                $server = new PDO('pgsql:host=' . $cfg['server'] . ';port=' . $cfg['port'] . ';dbname=postgres', $cfg['username'], $cfg['password'], $options);
                $server->exec('CREATE DATABASE "' . str_replace('"', '""', $cfg['dbname']) . '"');
            } else {
                $server = new PDO('mysql:host=' . $cfg['server'] . ';port=' . $cfg['port'], $cfg['username'], $cfg['password'], $options);
                $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $cfg['dbname']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            }
        } catch (PDOException $e) {
            // The first error says why the database could not be reached, which
            // is more use than "cannot create" on a host where it already exists.
            throw $first;
        }
        return new PDO(db_build_dsn($cfg), $cfg['username'], $cfg['password'], $options);
    }
}

if (!function_exists('installer_load_sample_data')) {
    /**
     * Load sql/acme-data.sql, which is written for MySQL.
     *
     * @return string '' on success, otherwise the database's message
     */
    function installer_load_sample_data($db, $sqlPath)
    {
        if (!is_file($sqlPath)) {
            return 'The sample data file is missing.';
        }
        $sql = preg_replace('/^\s*DO\s+SLEEP\s*\([^)]+\)\s*;/mi', '', file_get_contents($sqlPath));
        $multi = defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS');
        try {
            if ($multi) {
                $db->setAttribute(PDO::MYSQL_ATTR_MULTI_STATEMENTS, true);
            }
            $db->exec($sql);
            return '';
        } catch (PDOException $e) {
            return $e->getMessage();
        } finally {
            if ($multi) {
                $db->setAttribute(PDO::MYSQL_ATTR_MULTI_STATEMENTS, false);
            }
        }
    }
}

if (!function_exists('installer_seed_defaults')) {
    /** Insert the settings the app expects to find, leaving existing rows alone. */
    function installer_seed_defaults($db, array $defaults)
    {
        $find = $db->prepare('SELECT COUNT(*) FROM configuration WHERE name = :n');
        $add = $db->prepare('INSERT INTO configuration (name, data) VALUES (:n, :d)');
        foreach ($defaults as $name => $data) {
            $find->execute(array(':n' => $name));
            $exists = (int) $find->fetchColumn() > 0;
            $find->closeCursor();
            if (!$exists) {
                $add->execute(array(':n' => $name, ':d' => $data));
            }
        }
    }
}

if (!function_exists('installer_claim_contact_address')) {
    /**
     * Point contact form mail at the admin while the setting still holds the
     * addresses the schema ships with, which belong to nobody on this site.
     */
    function installer_claim_contact_address($db, $email)
    {
        $find = $db->prepare('SELECT data FROM configuration WHERE name = :n');
        $find->execute(array(':n' => 'contactFormEmails'));
        $current = $find->fetchColumn();
        $find->closeCursor();
        if ($current === false || trim((string) $current) === '' || strpos((string) $current, '@me.com') !== false) {
            installer_upsert_config($db, 'contactFormEmails', $email);
        }
    }
}

if (!function_exists('installer_save_settings')) {
    /** Create the admin and store the settings of the install form, with a random secret. */
    function installer_save_settings($db, array $in)
    {
        $get = function ($k) use ($in) { return isset($in[$k]) ? trim((string) $in[$k]) : ''; };
        installer_create_admin($db, $get('admin_email'), (string) $in['admin_password']);
        $settings = array(
            'app_secret'        => bin2hex(random_bytes(32)),
            'app_mail_method'   => array_key_exists($get('mail_method'), installer_mail_methods()) ? $get('mail_method') : 'disabled',
            'mail_host'         => $get('mail_host'),
            'mail_port'         => $get('mail_port') ?: '587',
            'mail_encryption'   => in_array($get('mail_encryption'), array('tls', 'ssl', 'none'), true) ? $get('mail_encryption') : 'tls',
            'mail_username'     => $get('mail_username'),
            'mail_password'     => isset($in['mail_password']) ? (string) $in['mail_password'] : '',
            'mail_from'         => $get('mail_from'),
            'mail_reply_to'     => $get('mail_reply_to'),
            'mail_sendgrid_key' => $get('mail_sendgrid_key'),
            'installed'         => '1',
        );
        foreach ($settings as $name => $value) {
            installer_upsert_config($db, $name, $value);
        }
        installer_seed_defaults($db, array(
            'manualPages'       => 'false',
            'moderateComments'  => 'false',
            'contactFormEmails' => $get('admin_email'),
            'unlimitedReplies'  => 'false',
            'facebookToken'     => '',
            'site_url'          => $get('site_url'),
        ));
        installer_claim_contact_address($db, $get('admin_email'));
    }
}

if (!function_exists('installer_install')) {
    /**
     * Run a whole install from the web form's values: connect (creating the
     * database when it can), build the tables, create the admin, store the
     * settings with a random secret, and write the two config files last, so a
     * failure part-way leaves the installer reachable.
     *
     * @param array  $in        db_driver, db_server, db_port, db_name, db_username,
     *                          db_password, db_sqlite_path, admin_email, admin_password,
     *                          mail_method, mail_host, mail_port, mail_encryption,
     *                          mail_username, mail_password, mail_from, mail_reply_to,
     *                          mail_sendgrid_key, sample_data
     * @param string $configDir absolute path of the config/ directory
     * @return array{ok:bool,errors:array<string,string>,notes:string[]}
     */
    function installer_install(array $in, $configDir)
    {
        $fail = function ($field, $message) {
            return array('ok' => false, 'errors' => array($field => $message), 'notes' => array());
        };
        $errors = installer_validate($in);
        if (!empty($errors)) {
            return array('ok' => false, 'errors' => $errors, 'notes' => array());
        }
        if (!is_writable($configDir)) {
            return $fail('config', 'The config folder is not writable by the web server, so the settings cannot be saved.');
        }
        $cfg = installer_db_config($in);
        try {
            $db = installer_connect($cfg, true);
        } catch (PDOException $e) {
            return $fail('database', 'Could not connect to the database: ' . $e->getMessage());
        }

        $notes = array();
        foreach (migrator_run($db, migrator_dir()) as $step) {
            if ($step['status'] === 'error') {
                return $fail('database', 'Creating the tables stopped at ' . $step['version'] . ': ' . $step['message']);
            }
        }
        if (!empty($in['sample_data']) && db_driver($db) === 'mysql') {
            $problem = installer_load_sample_data($db, dirname(__DIR__) . '/sql/acme-data.sql');
            if ($problem !== '') {
                $notes[] = 'The sample data was not loaded: ' . $problem;
            }
        }

        try {
            installer_save_settings($db, $in);
        } catch (PDOException $e) {
            return $fail('database', 'Saving the settings failed: ' . $e->getMessage());
        }

        if (!installer_write_config($configDir, $cfg)) {
            return $fail('config', 'The config files could not be written. Check that the web server can write to the config folder.');
        }
        return array('ok' => true, 'errors' => array(), 'notes' => $notes);
    }
}

if (!function_exists('installer_refresh_connections')) {
    /**
     * Rewrite config/connections.php when it is one this installer generated,
     * so an upgraded site picks up changes to it. A hand-written file is left
     * alone.
     *
     * @return bool true when the file was rewritten
     */
    function installer_refresh_connections($configDir)
    {
        $path = $configDir . '/connections.php';
        $current = is_file($path) ? (string) file_get_contents($path) : '';
        $generated = strpos($current, "\$dbConfig = require __DIR__ . '/db.php';") !== false;
        $next = installer_connections_php();
        if (!$generated || $current === $next || !is_writable($path)) {
            return false;
        }
        return file_put_contents($path, $next) !== false;
    }
}

if (!function_exists('installer_old_files')) {
    /**
     * Pages of earlier releases that this one no longer has. An upgrade copies
     * the new files over the old ones, so these stay and keep running. Files
     * count only when the index page beside them is ours, since a site around
     * this one may have a folder of the same name.
     *
     * @param string $root folder of the app
     * @return string[] the ones that are there, index pages last
     */
    function installer_old_files($root)
    {
        $old = array(
            'admin/index.php' => array('admin/accounts.php', 'admin/settings.php'),
            'comments/index.php' => array(),
            'conversations/index.php' => array(),
            'form/index.php' => array(),
            'users/index.php' => array(),
            'examples/index.html' => array('examples/vue.html', 'examples/js/index.js', 'examples/js/vue.js', 'examples/css/remark.css', 'examples/css/styles.css'),
        );
        $found = array();
        foreach ($old as $index => $others) {
            if (is_file("$root/$index") && preg_match('#library/functions\.php|CommentPress Example#', (string) file_get_contents("$root/$index"))) {
                $found = array_merge($found, $others, array($index));
            }
        }
        return array_values(array_filter($found, function ($file) use ($root) {
            return is_file("$root/$file");
        }));
    }

    /**
     * Delete those pages, and their folders when nothing else is in them.
     *
     * @return string[] files that could not be deleted
     */
    function installer_remove_old_files($root)
    {
        foreach (installer_old_files($root) as $file) {
            @unlink("$root/$file");
            @rmdir(dirname("$root/$file"));
        }
        return installer_old_files($root);
    }
}
