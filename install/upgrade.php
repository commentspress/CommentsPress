<?php
/**
 * Upgrade hook — applies pending database migrations after new files are
 * deployed (e.g. by Softaculous or a manual upgrade). Idempotent and safe to
 * re-run: it only advances the schema, never drops data. It also deletes pages
 * of earlier releases that this one no longer has.
 *
 * CLI:  php install/upgrade.php
 * Web:  GET /install/upgrade.php   (JSON result; requires the app to be configured)
 */
define('APP_INIT', true);
$root = dirname(__DIR__);
$GLOBALS['root'] = $root . '/';
$isCli = (PHP_SAPI === 'cli');

/** Answer a web request with JSON. */
function upgrade_answer($status, $answer)
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($answer);
}

if (!file_exists($root . '/config/connections.php')) {
    $msg = 'Not configured. Run the installer first (/install/ or install/cli.php).';
    if ($isCli) { fwrite(STDERR, $msg . "\n"); exit(1); }
    upgrade_answer(503, array('status' => 'error', 'message' => $msg));
    exit;
}

require_once $root . '/library/installer.php';
installer_refresh_connections($root . '/config');
$oldFiles = installer_remove_old_files($root);
if ($oldFiles) {
    $note = 'Delete these files of an earlier release by hand: ' . implode(', ', $oldFiles);
    if ($isCli) { echo $note . "\n"; } else { error_log('CommentsPress upgrade: ' . $note); }
}
require_once $root . '/config/connections.php';
require_once $root . '/library/functions.php';

try {
    $db = acmeConnect();
    $log = $isCli ? function ($m) { echo "  $m\n"; } : null;
    $results = migrator_run($db, migrator_dir(), $log);
    $applied = array();
    foreach ($results as $r) {
        if ($r['status'] === 'error') {
            throw new RuntimeException('Migration ' . $r['version'] . ' failed: ' . $r['message']);
        }
        $applied[] = $r['version'] . '_' . $r['name'] . ' [' . $r['status'] . ']';
    }
    if ($isCli) {
        $version = migrator_current_version($db) ?: 'unknown';
        echo "Upgrade complete. Schema at {$version}. " . (empty($applied) ? "Already up to date.\n" : count($applied) . " migration(s).\n");
        exit(0);
    }
    // Anyone can open this page, so it does not say which version runs.
    upgrade_answer(200, array('status' => 'ok'));
} catch (\Throwable $e) {
    if ($isCli) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
    error_log('CommentsPress upgrade: ' . $e->getMessage());
    upgrade_answer(500, array('status' => 'error', 'message' => 'The upgrade failed. The server log has the reason.'));
}
