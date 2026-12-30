<?php
/**
 * acme controller
 */
// Create or access a Session 
define('APP_INIT', true);
session_start(array('cookie_httponly' => true, 'cookie_samesite' => 'Lax'));
$GLOBALS['root'] = "";
require_once __DIR__ . '/library/paths.php';
if (!file_exists(__DIR__ . '/config/db.php')) {
    header('Location: ' . cp_url('install/'));
    exit;
}
$action = filter_input(INPUT_POST, 'action');
if ($action == NULL) {
    $action = filter_input(INPUT_GET, 'action');
}
// Get the database connection file
if (!file_exists(__DIR__ . '/config/connections.php')) {
    // If missing, redirect to installer so the user can set up the DB and connections
    header('Location: ' . cp_url('install/'));
    exit;
}
require_once 'config/connections.php';
require_once 'library/functions.php';

// Build a navigation bar using the $categories array
$directoryURI = $_SERVER['REQUEST_URI'];
if ($action == NULL) {
    include 'view/home.php';
    exit;
}

switch ($action) {
    case 'home':
        include 'view/home.php';
        break;
    case 'bootstrap':
        include 'view/bootstrap.php';
        break;
    case 'docs':
        header('Location: ' . cp_url('docs/'));
        exit;
    default:
        include 'view/404.php';
}
