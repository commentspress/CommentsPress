<?php
/**
 * Softaculous runs __clone() for a clone or a staging copy, after it has copied
 * the files and the database and changed the site address stored in it.
 */
if (!defined('SOFTACULOUS')) {
    die('Hacking Attempt');
}
require_once __DIR__ . '/install.php';

function __clone()
{
    __database_settings();
    // With the original's secret, someone signed in there would be signed in on the copy too.
    if (__site_query("UPDATE configuration SET data = '" . __new_secret() . "' WHERE name = 'app_secret'") === false) {
        return false;
    }
    sconfigure('db.php', 'config/db.php');
}
