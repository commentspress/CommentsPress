<?php
/**
 * Lets Softaculous take over an install that was made by hand: where its
 * database is and which version it runs. The files are read as text and never
 * run, since they belong to the customer and this is the control panel.
 */
if (!defined('SOFTACULOUS')) {
    die('Hacking Attempt');
}

/** @param string $path folder of the existing install */
function __import_commentspress($path)
{
    global $error;

    $config = array();
    preg_match_all("/'(\\w+)'\\s*=>\\s*'((?:[^'\\\\]|\\\\.)*)'/s", (string) sfile($path . '/config/db.php'), $found, PREG_SET_ORDER);
    foreach ($found as $pair) {
        $config[$pair[1]] = preg_replace("/\\\\(['\\\\])/", '$1', $pair[2]);
    }
    if (empty($config['dbname']) || empty($config['server']) || (isset($config['driver']) && $config['driver'] !== 'mysql')) {
        // Softaculous does not fill in translated texts here.
        $error[] = 'No CommentsPress install that uses MySQL or MariaDB was found in this folder';
        return false;
    }
    $port = isset($config['port']) ? $config['port'] : '';
    return array(
        'softdb' => $config['dbname'],
        'softdbuser' => isset($config['username']) ? $config['username'] : '',
        'softdbpass' => isset($config['password']) ? $config['password'] : '',
        'softdbhost' => $config['server'] . ($port === '' || $port === '3306' ? '' : ':' . $port),
    );
}

/** @param string $path folder of the existing install */
function __version_commentspress($path)
{
    return trim((string) sfile($path . '/VERSION'));
}
