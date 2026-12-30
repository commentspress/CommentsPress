<?php
/**
 * Stand-ins for the functions Softaculous gives a package's scripts, written
 * from its developer documentation and from what version 6.5.2 does, so the
 * package can be run without a Softaculous server.
 */
if (!defined('SOFTACULOUS')) {
    define('SOFTACULOUS', 1);
}

function sparse($text)
{
    global $__settings;
    return preg_replace_callback('/\[\[(\w+)\]\]/', function ($m) use ($__settings) {
        return isset($__settings[$m[1]]) ? $__settings[$m[1]] : $m[0];
    }, $text);
}

function sconfigure($file, $to = '')
{
    global $__settings, $software;
    $target = $__settings['softpath'] . '/' . ($to !== '' ? $to : $file);
    return file_put_contents($target, sparse(file_get_contents($software['path'] . '/' . $file))) !== false;
}

function sdb_import($file)
{
    global $__settings, $software, $error;
    $host = explode(':', $__settings['softdbhost']);
    try {
        $db = new PDO(
            'mysql:host=' . $host[0] . ';port=' . (isset($host[1]) ? $host[1] : '3306') . ';dbname=' . $__settings['softdb'],
            $__settings['softdbuser'],
            $__settings['softdbpass'],
            array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
        );
        foreach (preg_split('/;\s*\n/', sparse(file_get_contents($software['path'] . '/' . $file))) as $sql) {
            if (trim($sql) !== '') {
                $db->exec($sql);
            }
        }
    } catch (PDOException $e) {
        $error[] = $e->getMessage();
    }
}

function emailvalidation($email)
{
    return strpos($email, "'") === false && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function srandstr($length)
{
    return substr(str_shuffle(str_repeat('abcdefghijklmnopqrstuvwxyz0123456789', 5)), 0, $length);
}

function sfile($path)
{
    return is_file($path) ? file_get_contents($path) : false;
}

function soft_mysql_connect($host, $user, $pass)
{
    $host = explode(':', $host);
    try {
        return new PDO('mysql:host=' . $host[0] . ';port=' . (isset($host[1]) ? $host[1] : '3306'), $user, $pass, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT));
    } catch (PDOException $e) {
        return false;
    }
}

function soft_mysql_select_db($name, $db)
{
    return $db->exec('USE `' . $name . '`') !== false;
}

function soft_mysql_query($sql, $db)
{
    $result = $db->query($sql);
    return $result && $result->columnCount() === 0 ? true : $result;
}

function soft_mysql_fetch_assoc($result)
{
    return $result->fetch(PDO::FETCH_ASSOC);
}

function soft_mysql_error($db)
{
    return $db->errorInfo()[2];
}

function soft_mysql_close($db)
{
}

function swget($url)
{
    return isset($GLOBALS['soft_wget']) ? call_user_func($GLOBALS['soft_wget'], $url) : @file_get_contents($url);
}
