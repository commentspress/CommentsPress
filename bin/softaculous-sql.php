<?php
/**
 * Rewrite softaculous/commentspress.sql from the migrations. Needs an empty
 * MySQL or MariaDB database, which it fills:
 *
 *   php bin/softaculous-sql.php --host=127.0.0.1 --port=3306 --dbname=scratch --user=root --pass=secret
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
require_once $root . '/library/package.php';
require_once $root . '/library/installer.php';
require_once $root . '/library/paths.php';
define('APP_INIT', true);
require_once $root . '/library/functions.php';

$args = getopt('', array('host:', 'port:', 'dbname:', 'user:', 'pass:'));
if (empty($args['dbname']) || empty($args['user'])) {
    fwrite(STDERR, "Give at least --dbname and --user.\n");
    exit(1);
}
$db = installer_connect(array(
    'driver' => 'mysql',
    'server' => isset($args['host']) ? $args['host'] : '127.0.0.1',
    'port' => isset($args['port']) ? $args['port'] : '3306',
    'dbname' => $args['dbname'],
    'username' => $args['user'],
    'password' => isset($args['pass']) ? $args['pass'] : '',
));
if ($db->query('SHOW TABLES')->fetch()) {
    fwrite(STDERR, "The database is not empty.\n");
    exit(1);
}
foreach (migrator_run($db, migrator_dir()) as $r) {
    if ($r['status'] === 'error') {
        fwrite(STDERR, $r['message'] . "\n");
        exit(1);
    }
}
file_put_contents($root . '/softaculous/commentspress.sql', package_softaculous_sql($db));
echo "Wrote softaculous/commentspress.sql\n";
