<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
//should contain app meta data such as version
// Single source of truth is the VERSION file at the project root; the literal
// below is only a fallback if that file is missing from a deployment.
$cpVersionFile = dirname(__DIR__) . '/VERSION';
$cpVersion = '0.10.0';
if (is_file($cpVersionFile)) {
    $cpFileVersion = trim((string) file_get_contents($cpVersionFile));
    if ($cpFileVersion !== '') {
        $cpVersion = $cpFileVersion;
    }
}
define('APP_VERSION', $cpVersion);

define('APP_Name','CommentsPress');
// comment out this line if you don't want this meta response header
header('x-powered-by: ' . APP_Name . '/' . APP_VERSION);
