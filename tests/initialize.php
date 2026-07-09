<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
/**
 * Test database initializer — driver-aware.
 *
 * Resets the target database, applies the schema via the migrator (so every
 * driver gets its own portable schema), then seeds the minimal fixtures the
 * DB-backed model tests expect (admin user, a "test" page, six top-level
 * comments). Driver + credentials come from the environment (see
 * config/connections-ci.php).
 *
 * Usage: php tests/initialize.php
 */
require_once __DIR__ . '/../config/connections.php';
require_once __DIR__ . '/../library/functions.php';
require_once __DIR__ . '/../library/db.php';
require_once __DIR__ . '/../library/migrator.php';

function initDriver()
{
    $cfg = getConnConfig();
    return isset($cfg['driver']) && $cfg['driver'] !== '' ? $cfg['driver'] : 'mysql';
}

/** Drop and recreate the target database (for SQLite: remove the file). */
function resetDb()
{
    echo "\n:::Resetting db (" . initDriver() . "):::\n";
    $driver = initDriver();
    $cfg = getConnConfig();
    $options = array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION);

    if ($driver === 'sqlite') {
        $path = $cfg['sqlite_path'] !== '' ? $cfg['sqlite_path'] : ($cfg['dbname'] ?: '');
        if ($path !== '' && $path !== ':memory:' && is_file($path)) {
            unlink($path);
        }
        return;
    }
    try {
        if ($driver === 'pgsql') {
            $admin = new PDO('pgsql:host=' . $cfg['server'] . ';port=' . ($cfg['port'] ?: '5432') . ';dbname=postgres', $cfg['username'], $cfg['password'], $options);
            $admin->exec('DROP DATABASE IF EXISTS ' . $cfg['dbname']);
            $admin->exec('CREATE DATABASE ' . $cfg['dbname']);
        } else { // mysql / mariadb
            $admin = new PDO('mysql:host=' . $cfg['server'] . ';port=' . ($cfg['port'] ?: '3306'), $cfg['username'], $cfg['password'], $options);
            $admin->exec('DROP DATABASE IF EXISTS ' . $cfg['dbname'] . '; CREATE DATABASE ' . $cfg['dbname']);
        }
    } catch (PDOException $e) {
        echo $e->getMessage();
        exit(1);
    }
}

/** Apply all migrations (schema + config seed) for the active driver. */
function initSchema()
{
    echo "\n:::Migrating schema:::\n";
    $db = acmeConnect();
    $results = migrator_run($db, migrator_dir(), function ($m) { echo "  $m\n"; });
    foreach ($results as $r) {
        if ($r['status'] === 'error') {
            echo 'MIGRATION ERROR ' . $r['version'] . ': ' . $r['message'] . "\n";
            exit(1);
        }
    }
}

/** Seed the fixtures the model tests rely on (portable across drivers). */
function seedFixtures()
{
    echo "\n:::Seeding fixtures:::\n";
    $db = acmeConnect();
    $hash = '$2y$10$tRt6YXsazkoiEdF572xmeeKXPNjvBTbdR8cSj8hK7zwI5mWN5OFMu'; // "2Manytests!"

    // default client (from migration 0003), if present
    $clientId = null;
    try {
        $clientId = $db->query("SELECT id FROM clients WHERE slug = 'default'")->fetchColumn() ?: null;
    } catch (Exception $e) {
        $clientId = null;
    }

    $adminId = generateUuid();
    $db->prepare('INSERT INTO users (id, email, displayName, password, clientLevel) VALUES (:id,:e,:d,:p,:c)')
       ->execute(array(':id' => $adminId, ':e' => 'admin@me.com', ':d' => 'adminuser', ':p' => $hash, ':c' => '3'));

    $pageId = generateUuid();
    $pageSql = $clientId !== null
        ? 'INSERT INTO pages (id, clientId, slug, lockedComments) VALUES (:id,:cid,:slug,0)'
        : 'INSERT INTO pages (id, slug, lockedComments) VALUES (:id,:slug,0)';
    $params = array(':id' => $pageId, ':slug' => 'test');
    if ($clientId !== null) { $params[':cid'] = $clientId; }
    $db->prepare($pageSql)->execute($params);

    $cs = $db->prepare('INSERT INTO comments (id, commentText, userId, pageId) VALUES (:id,:t,:u,:p)');
    for ($i = 0; $i < 6; $i++) {
        $cs->execute(array(':id' => generateUuid(), ':t' => 'teset text' . $i, ':u' => $adminId, ':p' => $pageId));
    }

    try {
        $db->prepare('INSERT INTO contactForms (email, subject, message) VALUES (:e,:s,:m)')
           ->execute(array(':e' => 'test@me.com', ':s' => 'test sub', ':m' => 'test message'));
    } catch (Exception $e) { /* optional */ }

    echo "  seeded admin@me.com, page 'test', 6 comments\n";
}

resetDb();
initSchema();
seedFixtures();
echo "\nDone.\n";
