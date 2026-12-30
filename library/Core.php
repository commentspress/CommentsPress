<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
//should contain app meta data such as version
// Single source of truth is the VERSION file at the project root; the literal
// below is only a fallback if that file is missing from a deployment.
$cpVersionFile = dirname(__DIR__) . '/VERSION';
$cpVersion = '1.1.0';
if (is_file($cpVersionFile)) {
    $cpFileVersion = trim((string) file_get_contents($cpVersionFile));
    if ($cpFileVersion !== '') {
        $cpVersion = $cpFileVersion;
    }
}
define('APP_VERSION', $cpVersion);

define('APP_NAME','CommentsPress');
// No version here: it would tell anyone which known holes to try. This also
// replaces PHP's own header, which has PHP's version.
header('x-powered-by: ' . APP_NAME);
