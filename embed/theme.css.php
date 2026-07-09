<?php
/**
 * Per-client themed CSS for the embed widget.
 *   /embed/theme.css.php?client=<slug>
 * Resolves the client, merges its theme over the defaults, and emits CSS.
 */
define('APP_INIT', true);
$root = dirname(__DIR__);
$GLOBALS['root'] = $root . '/';

if (!file_exists($root . '/config/connections.php')) {
    header('Content-Type: text/css');
    echo '/* CommentsPress not configured */';
    exit;
}

require_once $root . '/config/connections.php';
require_once $root . '/library/functions.php';
require_once $root . '/model/configuration-model.php';
require_once $root . '/model/clients-model.php';
require_once $root . '/library/embed.php';

$slug = isset($_GET['client']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['client']) : '';
$client = false;
// Degrade to defaults if the clients table is absent (e.g. pre-migration).
try {
    if ($slug !== '' && function_exists('getClientBySlug')) {
        $client = getClientBySlug($slug);
    }
    if (!$client && function_exists('getDefaultClient')) {
        $client = getDefaultClient();
    }
} catch (\Throwable $e) {
    $client = false;
}

header('Content-Type: text/css; charset=utf-8');
header('Cache-Control: public, max-age=300');
echo embed_build_css(embed_theme_from_client($client));
