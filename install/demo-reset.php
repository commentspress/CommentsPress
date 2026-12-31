<?php
/**
 * Put the public demo back to its starting data. Meant to run on a schedule.
 *
 *   php install/demo-reset.php
 *   curl -X POST -H "X-Demo-Token: <token>" https://demo.example/install/demo-reset.php
 *
 * Every table is dropped, so it only runs on a site installed with --demo. Over
 * the web, for hosts without cron, it also needs the token given to --demo=.
 */

define('APP_INIT', true);
$root = dirname(__DIR__);
$GLOBALS['root'] = $root . '/';

$dbFile = $root . '/config/db.php';
$cfg = is_file($dbFile) ? require $dbFile : array();
if (empty($cfg['demo'])) {
    http_response_code(404);
    echo "This is not a demo site, so nothing was changed.\n";
    exit(1);
}
if (isset($_SERVER['REQUEST_METHOD'])) {
    header('Content-Type: text/plain');
    $token = isset($_SERVER['HTTP_X_DEMO_TOKEN']) ? $_SERVER['HTTP_X_DEMO_TOKEN'] : '';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($cfg['demo']) || strlen($cfg['demo']) < 32 || !hash_equals($cfg['demo'], $token)) {
        http_response_code(403);
        exit(1);
    }
}

require_once $root . '/library/installer.php';
require_once $root . '/library/migrator.php';
require_once $root . '/library/functions.php';

/** Drop every table in the demo's database. */
function demo_drop_tables($db)
{
    if (db_driver($db) === 'sqlite') {
        $db->exec('PRAGMA foreign_keys = OFF');
        $tables = $db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $db->exec('DROP TABLE "' . $table . '"');
        }
        return;
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $db->exec('DROP TABLE `' . $table . '`');
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
}

/** Insert one row and return its id. */
function demo_insert($db, $table, array $row)
{
    $columns = array_keys($row);
    $db->prepare('INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($row);
    return isset($row['id']) ? $row['id'] : null;
}

/** The accounts named on the home page, and pages with comments on them. */
function demo_seed($db)
{
    $id = function () { return bin2hex(random_bytes(16)); };
    $ago = function ($minutes) { return date('Y-m-d H:i:s', time() - $minutes * 60); };
    $site = $db->query("SELECT id FROM clients WHERE slug = 'default'")->fetchColumn();

    $db->prepare('UPDATE clients SET settings = ? WHERE id = ?')->execute(array(json_encode(array('anonymousComments' => true)), $site));
    installer_create_admin($db, 'admin@me.com', 'Demo1234!', 'Demo admin');
    $people = array();
    foreach (array('test@me.com' => 'Demo user', 'ana@example.com' => 'Ana', 'ben@example.com' => 'Ben') as $email => $name) {
        // Only the demo user can sign in.
        $password = $email === 'test@me.com' ? 'Demo1234!' : bin2hex(random_bytes(16));
        $people[$name] = demo_insert($db, 'users', array(
            'id' => $id(), 'email' => $email, 'displayName' => $name,
            'password' => password_hash($password, PASSWORD_DEFAULT), 'clientLevel' => '1',
        ));
    }

    $page = null;
    $article = function ($slug) use ($db, $id, $site) {
        return demo_insert($db, 'pages', array('id' => $id(), 'clientId' => $site, 'slug' => $slug, 'lockedComments' => 0));
    };
    $comment = function ($who, $text, $minutes, $parent = null) use ($db, $id, $ago, $site, &$page, $people) {
        return demo_insert($db, 'comments', array(
            'id' => $id(), 'parentId' => $parent, 'commentText' => $text, 'userId' => $people[$who],
            'pageId' => $page, 'clientId' => $site, 'created_at' => $ago($minutes), 'updated_at' => $ago($minutes),
        ));
    };

    $page = $article('example-article');
    $first = $comment('Ana', 'Does this work on a static site? Mine is built with Jekyll.', 300);
    $reply = $comment('Ben', 'Yes, it is one script tag. I use it on Hugo.', 280, $first);
    $comment('Ana', 'That was quick, thanks.', 270, $reply);
    $comment('Demo user', 'Try it: leave a reply as a guest.', 120);
    $spam = $comment('Ben', 'Cheap watches, visit my shop!', 60);
    demo_insert($db, 'flaggedComment', array('commentId' => $spam, 'userId' => $people['Ana'], 'message' => 'This is an advert.', 'type' => 'spam'));

    // The articles at https://commentspress.github.io/demo/
    $page = $article('sourdough-in-a-cold-kitchen');
    $first = $comment('Ana', 'How cold is cold? Mine sits at about 17 degrees and took eleven hours.', 2900);
    $comment('Ben', 'About the same here. I stopped looking at the clock and wait until it has grown by half.', 2840, $first);
    $comment('Demo user', 'The oven with only the light on works well for me.', 1500);

    $page = $article('fixing-a-slow-puncture');
    $first = $comment('Ben', 'Check the rim tape too. Mine had a spoke end poking through it.', 2100);
    $comment('Ana', 'That was it, thank you. Third puncture in the same spot.', 2010, $first);
    $comment('Ana', 'Does this work with tubeless tyres?', 900);

    demo_insert($db, 'contactForms', array(
        'email' => 'ana@example.com', 'subject' => 'Moving from Disqus',
        'message' => 'Can I bring my old comments with me?', 'clientId' => $site,
    ));
}

try {
    $db = installer_connect($cfg);
    demo_drop_tables($db);
    foreach (migrator_run($db, migrator_dir()) as $step) {
        if ($step['status'] === 'error') {
            throw new RuntimeException('Migration ' . $step['version'] . ': ' . $step['message']);
        }
    }
    installer_upsert_config($db, 'app_secret', bin2hex(random_bytes(32)));
    installer_upsert_config($db, 'app_mail_method', 'disabled');
    installer_upsert_config($db, 'contactFormEmails', '');
    installer_upsert_config($db, 'installed', '1');
    installer_upsert_config($db, 'allowedOrigins', 'https://commentspress.github.io');
    // Strangers share this one, so it has a size and lower limits than a new install.
    foreach (array('max_records' => 1000, 'limit_write' => 30, 'limit_guest' => 3, 'limit_guest_hour' => 20, 'limit_account' => 5,
        'limit_register' => 3, 'limit_contact' => 3, 'limit_chat' => 10) as $name => $value) {
        installer_upsert_config($db, $name, (string) $value);
    }
    // Settings that do not belong in the repository, such as the sign-in with GitHub.
    $own = $root . '/config/demo-settings.php';
    foreach (is_file($own) ? require $own : array() as $name => $value) {
        installer_upsert_config($db, $name, $value);
    }
    demo_seed($db);
} catch (Throwable $e) {
    http_response_code(500);
    error_log('CommentsPress demo: ' . $e->getMessage());
    echo 'The demo was not reset: ' . (PHP_SAPI === 'cli' ? $e->getMessage() : 'the server log has the reason.') . "\n";
    exit(1);
}
echo 'Demo reset at ' . date('Y-m-d H:i:s T') . ".\n";
