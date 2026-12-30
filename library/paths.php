<?php
/**
 * URLs inside the app. The app can sit at the root of a domain or in a folder
 * such as example.com/comments/, so no page writes a link that starts with "/".
 *
 * PHP 7.4 compatible. No side effects on include.
 */

if (!function_exists('cp_base_from')) {
    /**
     * Work out the URL folder the app is served from.
     *
     * The running script's URL ends with its path inside the app, so whatever
     * comes before that is the folder: /comments/cp-manage/index.php for
     * cp-manage/index.php gives /comments/.
     *
     * @param string $appRoot    absolute path of the app
     * @param string $scriptFile absolute path of the running script
     * @param string $scriptName the script's URL path ($_SERVER['SCRIPT_NAME'])
     * @return string starts and ends with "/"; "/" when it cannot be told
     */
    function cp_base_from($appRoot, $scriptFile, $scriptName)
    {
        $appRoot = rtrim(str_replace('\\', '/', (string) $appRoot), '/') . '/';
        $scriptFile = str_replace('\\', '/', (string) $scriptFile);
        $scriptName = str_replace('\\', '/', (string) $scriptName);
        // Windows paths can differ in case between the two sources.
        $same = DIRECTORY_SEPARATOR === '\\' ? 'strncasecmp' : 'strncmp';
        if ($same($scriptFile, $appRoot, strlen($appRoot)) !== 0) {
            return '/';
        }
        $inside = '/' . substr($scriptFile, strlen($appRoot));
        if (substr($scriptName, -strlen($inside)) !== $inside) {
            return '/';
        }
        $folder = trim(substr($scriptName, 0, -strlen($inside)), '/');
        if ($folder === '') {
            return '/';
        }
        return '/' . implode('/', array_map('rawurlencode', explode('/', $folder))) . '/';
    }
}

if (!function_exists('cp_base')) {
    /** The URL folder this request's app is served from, e.g. "/" or "/comments/". */
    function cp_base()
    {
        static $base = null;
        if ($base === null) {
            $file = isset($_SERVER['SCRIPT_FILENAME']) ? realpath($_SERVER['SCRIPT_FILENAME']) : false;
            $name = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
            $base = $file === false ? '/' : cp_base_from(realpath(dirname(__DIR__)), $file, $name);
        }
        return $base;
    }
}

if (!function_exists('cp_request_site')) {
    /**
     * The app's full address as this visitor sees it. Only a suggestion for an
     * admin to confirm: the visitor's browser sends the host name.
     */
    function cp_request_site()
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $scheme = $https ? 'https://' : 'http://';
        return isset($_SERVER['HTTP_HOST']) ? $scheme . $_SERVER['HTTP_HOST'] . rtrim(cp_base(), '/') : '';
    }
}

if (!function_exists('cp_url')) {
    /**
     * A link to a path inside the app.
     *
     * @param string $path relative to the app, e.g. "accounts/?action=login"
     * @return string
     */
    function cp_url($path = '')
    {
        return cp_base() . ltrim($path, '/');
    }
}

if (!function_exists('cp_redirect')) {
    /**
     * Send the visitor to another address. The caller still has to stop the script.
     *
     * @param string $url an address from cp_url(), or a full one
     */
    function cp_redirect($url)
    {
        header('Location: ' . $url);
    }
}
