<?php
/**
 * Database dialect helpers for CommentsPress.
 *
 * The application talks to PDO with plain prepared statements. Only a handful of
 * constructs differ between MySQL/MariaDB, PostgreSQL and SQLite; this file
 * centralizes those so the models can stay driver-agnostic.
 *
 * Supported drivers: 'mysql' (also MariaDB), 'pgsql', 'sqlite'.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

if (!function_exists('db_driver')) {
    /**
     * Return the active PDO driver name ('mysql' | 'pgsql' | 'sqlite'), or '' if
     * it cannot be determined (e.g. a test double).
     *
     * @param mixed $db
     * @return string
     */
    function db_driver($db)
    {
        try {
            if ($db instanceof PDO) {
                return (string) $db->getAttribute(PDO::ATTR_DRIVER_NAME);
            }
        } catch (Exception $e) {
            // fall through
        }
        return '';
    }
}

if (!function_exists('db_build_dsn')) {
    /**
     * Build a PDO DSN from a connection-config array.
     *
     * Expected keys: driver, server, port, dbname; for sqlite: sqlite_path (or
     * dbname is treated as the file path).
     *
     * @param array $config
     * @return string
     */
    function db_build_dsn(array $config)
    {
        $driver = isset($config['driver']) && $config['driver'] !== '' ? $config['driver'] : 'mysql';

        if ($driver === 'sqlite') {
            $path = '';
            if (isset($config['sqlite_path']) && $config['sqlite_path'] !== '') {
                $path = $config['sqlite_path'];
            } elseif (isset($config['dbname'])) {
                $path = $config['dbname'];
            }
            // 'sqlite::memory:' when no path — handy for tests.
            return 'sqlite:' . $path;
        }

        $server = isset($config['server']) ? $config['server'] : 'localhost';
        $dbname = isset($config['dbname']) ? $config['dbname'] : '';
        $defaultPort = $driver === 'pgsql' ? '5432' : '3306';
        $port   = isset($config['port']) && $config['port'] !== '' ? $config['port'] : $defaultPort;

        if ($driver === 'pgsql') {
            return 'pgsql:host=' . $server . ';port=' . $port . ';dbname=' . $dbname;
        }
        // mysql / mariadb
        return 'mysql:host=' . $server . ';port=' . $port . ';dbname=' . $dbname;
    }
}

if (!function_exists('db_now')) {
    /**
     * Portable "current timestamp" SQL expression.
     * CURRENT_TIMESTAMP is understood by MySQL, PostgreSQL and SQLite alike, so
     * prefer it over MySQL's NOW().
     *
     * @return string
     */
    function db_now()
    {
        return 'CURRENT_TIMESTAMP';
    }
}

if (!function_exists('db_upsert_sql')) {
    /**
     * Build an "insert or update on unique-key conflict" statement using named
     * placeholders (:col) for every inserted column.
     *
     * @param mixed    $db             PDO connection (used to detect the driver).
     * @param string   $table          Target table.
     * @param string[] $columns        Columns to insert (also the placeholder names).
     * @param string[] $conflictColumns Unique-key column(s) that define a conflict.
     * @param string[] $updateColumns  Columns to overwrite when a conflict occurs.
     * @return string
     */
    function db_upsert_sql($db, $table, array $columns, array $conflictColumns, array $updateColumns)
    {
        $driver = db_driver($db);
        $cols   = implode(', ', $columns);
        $params = ':' . implode(', :', $columns);

        if ($driver === 'pgsql') {
            $conflict = implode(', ', $conflictColumns);
            $sets = array();
            foreach ($updateColumns as $c) {
                $sets[] = $c . ' = EXCLUDED.' . $c;
            }
            return 'INSERT INTO ' . $table . ' (' . $cols . ') VALUES (' . $params . ')'
                . ' ON CONFLICT (' . $conflict . ') DO UPDATE SET ' . implode(', ', $sets);
        }

        if ($driver === 'sqlite') {
            // Relies on the table's UNIQUE/PRIMARY KEY constraint on $conflictColumns.
            return 'INSERT OR REPLACE INTO ' . $table . ' (' . $cols . ') VALUES (' . $params . ')';
        }

        // mysql / mariadb (default)
        $sets = array();
        foreach ($updateColumns as $c) {
            $sets[] = $c . ' = VALUES(' . $c . ')';
        }
        return 'INSERT INTO ' . $table . ' (' . $cols . ') VALUES (' . $params . ')'
            . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $sets);
    }
}
