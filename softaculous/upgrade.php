<?php
/**
 * Softaculous runs __upgrade() after it has replaced the files. The app's own
 * upgrade page then applies the database migrations, which can safely run twice.
 */
if (!defined('SOFTACULOUS')) {
    die('Hacking Attempt');
}

function __upgrade($version_from)
{
    global $__settings, $error;

    $url = rtrim($__settings['softurl'], '/') . '/install/upgrade.php';
    $result = json_decode((string) swget($url), true);
    if (!is_array($result) || !isset($result['status']) || $result['status'] !== 'ok') {
        $error[] = '{{err_upgrade}} ' . $url;
        return false;
    }
}
