<?php
/**
 * Upgrade hook — applies pending database migrations after new files are
 * deployed (e.g. by Softaculous or a manual upgrade). Idempotent and safe to
 * re-run: it only advances the schema, never drops data.
 *
 * CLI:  php install/upgrade.php
 * Web:  GET /install/upgrade.php   (JSON result; requires the app to be configured)
 */
define('APP_INIT', true);
$root = dirname(__DIR__);
$GLOBALS['root'] = $root . '/';
$isCli = (PHP_SAPI === 'cli');

if (!file_exists($root . '/config/connections.php')) {
    $msg = 'Not configured. Run the installer first (/install/ or install/cli.php).';
    if ($isCli) { fwrite(STDERR, $msg . "\n"); exit(1); }
    http_response_code(503);
    header('Content-Type: application/json');
    echo json_encode(array('status' => 'error', 'message' => $msg));
    exit;
}

require_once $root . '/library/installer.php';
installer_refresh_connections($root . '/config');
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
    header('Content-Type: application/json');
    // Anyone can open this page, so it does not say which version runs.
    echo json_encode(array('status' => 'ok'));
} catch (\Throwable $e) {
    if ($isCli) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
    error_log('CommentsPress upgrade: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(array('status' => 'error', 'message' => 'The upgrade failed. The server log has the reason.'));
}
