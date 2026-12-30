<?php
/**
 * CommentsPress database migrator (CLI).
 *
 * Usage:
 *   php bin/migrate.php            Apply all pending migrations
 *   php bin/migrate.php status     Show applied and pending migrations
 *
 * Reads database settings from config/connections.php (created by the installer).
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from the command line.\n");
    exit(1);
}

define('APP_INIT', true);
$root = dirname(__DIR__);
$GLOBALS['root'] = $root . '/';

$connections = $root . '/config/connections.php';
if (!file_exists($connections)) {
    fwrite(STDERR, "config/connections.php not found. Run the installer first (/install/).\n");
    exit(1);
}

require_once $connections;
require_once $root . '/library/migrator.php';

$command = isset($argv[1]) ? $argv[1] : 'migrate';

try {
    $db = acmeConnect();
} catch (Exception $e) {
    fwrite(STDERR, 'Database connection failed: ' . $e->getMessage() . "\n");
    exit(1);
}

if ($command === 'status') {
    $applied = migrator_applied_versions($db);
    $pending = migrator_pending($db, migrator_dir());
    echo 'Current version: ' . (migrator_current_version($db) ?: '(none)') . "\n";
    echo 'Applied: ' . (empty($applied) ? '(none)' : implode(', ', $applied)) . "\n";
    $pendingLabels = array();
    foreach ($pending as $mig) {
        $pendingLabels[] = $mig['version'] . '_' . $mig['name'];
    }
    echo 'Pending: ' . (empty($pendingLabels) ? '(none)' : implode(', ', $pendingLabels)) . "\n";
    exit(0);
}

if ($command !== 'migrate') {
    fwrite(STDERR, "Unknown command '" . $command . "'. Use 'migrate' or 'status'.\n");
    exit(1);
}

$logger = function ($message) {
    fwrite(STDOUT, $message . "\n");
};

$results = migrator_run($db, migrator_dir(), $logger);
$hadError = false;
foreach ($results as $result) {
    if ($result['status'] === 'error') {
        $hadError = true;
    }
}
if ($hadError) {
    fwrite(STDERR, "Migration failed. See errors above.\n");
    exit(1);
}
echo 'Done. ' . count($results) . " migration(s) processed.\n";
exit(0);
