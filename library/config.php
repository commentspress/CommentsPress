<?php
/**
 * Lightweight configuration loader for CommentsPress.
 *
 * Resolution precedence (highest wins):
 *   1. Environment variable  (getenv)
 *   2. config/env.php        (a PHP file returning an associative array)
 *   3. Provided default
 *
 * This keeps secrets (JWT SECRET, DB credentials, allowed origins) out of
 * committed PHP files. config/env.php is git-ignored; config/env.sample.php
 * is the committed template.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

if (!function_exists('cpress_env_file_path')) {
    /**
     * Absolute path to the local env file. Overridable via the CPRESS_ENV_FILE
     * environment variable (used by tests and non-standard deployments).
     */
    function cpress_env_file_path()
    {
        $override = getenv('CPRESS_ENV_FILE');
        if ($override !== false && $override !== '') {
            return $override;
        }
        return dirname(__DIR__) . '/config/env.php';
    }
}

if (!function_exists('cpress_env_file_values')) {
    /**
     * Load and cache the env-file array. Returns an empty array when the file
     * is absent or does not return an array.
     *
     * @param bool $reload Force re-reading the file (used by tests).
     * @return array<string,mixed>
     */
    function cpress_env_file_values($reload = false)
    {
        static $cache = null;
        if ($cache !== null && !$reload) {
            return $cache;
        }
        $path = cpress_env_file_path();
        $values = array();
        if (is_file($path)) {
            $loaded = require $path;
            if (is_array($loaded)) {
                $values = $loaded;
            }
        }
        $cache = $values;
        return $cache;
    }
}

if (!function_exists('cpress_config')) {
    /**
     * Resolve a single configuration value using the precedence documented above.
     *
     * @param string     $key        Config key / environment variable name.
     * @param mixed      $default    Returned when the key is found nowhere.
     * @param array|null $fileValues Optional explicit env-file array. When null,
     *                               the cached config/env.php values are used.
     *                               Passing this makes the function pure and
     *                               unit-testable without touching the filesystem.
     * @return mixed
     */
    function cpress_config($key, $default = null, $fileValues = null)
    {
        // 1. Environment variable wins. getenv() returns false when unset;
        //    an explicitly-set empty string is treated as a real value.
        $env = getenv($key);
        if ($env !== false) {
            return $env;
        }
        // 2. Local env file.
        if ($fileValues === null) {
            $fileValues = cpress_env_file_values();
        }
        if (is_array($fileValues) && array_key_exists($key, $fileValues)) {
            return $fileValues[$key];
        }
        // 3. Default.
        return $default;
    }
}
