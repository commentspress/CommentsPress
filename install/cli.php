<?php
/**
 * Silent / CLI installer — for shared hosting, automation, and Softaculous.
 *
 * Examples:
 *   php install/cli.php --driver=sqlite --sqlite=/var/www/data/cp.sqlite \
 *       --admin-email=me@site.com --admin-pass='S3cret!pw'
 *
 *   php install/cli.php --driver=mysql --host=127.0.0.1 --port=3306 \
 *       --dbname=commentspress --user=cp --pass=secret \
 *       --admin-email=me@site.com --admin-pass='S3cret!pw' --secret=$(openssl rand -hex 32)
 *
 * Idempotent: safe to re-run (migrations are no-ops once applied; the admin user
 * is upserted). Writes config/db.php + config/connections.php, applies the
 * schema via the migrator, and seeds an admin.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "cli.php must be run from the command line.\n";
    exit(1);
}

define('APP_INIT', true);
$root = dirname(__DIR__);
$GLOBALS['root'] = $root . '/';

require_once $root . '/library/db.php';
require_once $root . '/library/installer.php';
require_once $root . '/library/migrator.php';

/** Parse --key=value and --flag arguments. */
function cli_args(array $argv)
{
    $out = array();
    foreach (array_slice($argv, 1) as $arg) {
        if (strpos($arg, '--') !== 0) {
            continue;
        }
        $arg = substr($arg, 2);
        if (strpos($arg, '=') !== false) {
            list($k, $v) = explode('=', $arg, 2);
            $out[$k] = $v;
        } else {
            $out[$arg] = true;
        }
    }
    return $out;
}

$args = cli_args($argv);
$opt = function ($k, $default = '') use ($args) { return isset($args[$k]) ? $args[$k] : $default; };

if (isset($args['help']) || empty($args)) {
    echo "CommentsPress CLI installer\n\n";
    echo "  --driver=mysql|mariadb|pgsql|sqlite   (default mysql)\n";
    echo "  --host= --port= --dbname= --user= --pass=   (server drivers)\n";
    echo "  --sqlite=/path/to/file.sqlite               (sqlite)\n";
    echo "  --admin-email= --admin-pass=                (creates a superadmin)\n";
    echo "  --secret=            JWT secret (random if omitted)\n";
    echo "  --demo[=token]       public demo: settings and accounts cannot be changed\n                       (the token is for resetting it over the web)\n";
    echo "  --force              overwrite existing config\n";
    exit(isset($args['help']) ? 0 : 1);
}

$configDir = $root . '/config';
if (file_exists($configDir . '/db.php') && !isset($args['force'])) {
    fwrite(STDERR, "Already configured (config/db.php exists). Use --force to overwrite.\n");
    exit(1);
}

$driver = $opt('driver', 'mysql');
$cfg = array(
    'driver'      => $driver,
    'server'      => $opt('host', '127.0.0.1'),
    'port'        => $opt('port', ''),
    'dbname'      => $opt('dbname', 'commentspress'),
    'sqlite_path' => $opt('sqlite', ''),
    'username'    => $opt('user', ''),
    'password'    => $opt('pass', ''),
    'demo'        => $opt('demo', false),
);

echo "==> Driver: {$driver}\n";
$options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);

// 1. Create the database if needed (server drivers); sqlite is created on connect.
try {
    if ($driver === 'pgsql') {
        $admin = new PDO('pgsql:host=' . $cfg['server'] . ';port=' . ($cfg['port'] ?: '5432') . ';dbname=postgres', $cfg['username'], $cfg['password'], $options);
        try { $admin->exec('CREATE DATABASE "' . str_replace('"', '""', $cfg['dbname']) . '"'); } catch (PDOException $e) { /* exists */ }
    } elseif ($driver === 'mysql' || $driver === 'mariadb') {
        $admin = new PDO('mysql:host=' . $cfg['server'] . ';port=' . ($cfg['port'] ?: '3306'), $cfg['username'], $cfg['password'], $options);
        $safe = '`' . str_replace('`', '``', $cfg['dbname']) . '`';
        $admin->exec('CREATE DATABASE IF NOT EXISTS ' . $safe . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }
} catch (PDOException $e) {
    fwrite(STDERR, "Database creation failed: " . $e->getMessage() . "\n");
    exit(1);
}

// 2. Connect to the target DB.
try {
    $db = new PDO(db_build_dsn($cfg), $cfg['username'], $cfg['password'], $options);
} catch (PDOException $e) {
    fwrite(STDERR, "Connection failed: " . $e->getMessage() . "\n");
    exit(1);
}
echo "==> Connected.\n";

// 3. Apply schema via the migrator.
require_once $root . '/library/functions.php';
$results = migrator_run($db, migrator_dir(), function ($m) { echo "    $m\n"; });
foreach ($results as $r) {
    if ($r['status'] === 'error') {
        fwrite(STDERR, "Migration error {$r['version']}: {$r['message']}\n");
        exit(1);
    }
}
echo "==> Schema at version " . (migrator_current_version($db) ?: 'unknown') . ".\n";

// 4. Seed app settings + admin.
$secret = $opt('secret', '') ?: bin2hex(random_bytes(32));
installer_upsert_config($db, 'app_secret', $secret);
installer_upsert_config($db, 'app_mail_method', $opt('mail-method', 'disabled'));

$adminEmail = $opt('admin-email', '');
$adminPass = $opt('admin-pass', '');
if ($adminEmail !== '' && $adminPass !== '') {
    installer_create_admin($db, $adminEmail, $adminPass);
    installer_claim_contact_address($db, $adminEmail);
    echo "==> Admin user: {$adminEmail}\n";
} else {
    echo "==> No admin created (pass --admin-email and --admin-pass to create one).\n";
}

// 5. Write config files.
if (!installer_write_config($configDir, $cfg)) {
    fwrite(STDERR, "Failed to write config files (check permissions).\n");
    exit(1);
}
echo "==> Wrote config/db.php and config/connections.php\n";
echo "Done. CommentsPress is installed.\n";
exit(0);
