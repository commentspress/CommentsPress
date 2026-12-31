<?php
/**
 * Lightweight, driver-aware database migrator for CommentsPress.
 *
 * Migrations live in migrations/NNNN_name.php and each returns:
 *   array('up' => function (PDO $db, string $driver) {...},
 *         'down' => function (PDO $db, string $driver) {...})  // down optional
 *
 * Applied migrations are recorded in the schema_version table. Running the
 * migrator is idempotent: already-applied versions are skipped, and a legacy
 * database that already contains the schema (but no schema_version rows) has its
 * first migration "baseline-adopted" rather than re-run.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

require_once __DIR__ . '/db.php';

if (!function_exists('migrator_dir')) {
    /** Default migrations directory. */
    function migrator_dir()
    {
        return dirname(__DIR__) . '/migrations';
    }
}

if (!function_exists('migrator_schema_path')) {
    /** Absolute path to the base schema file for a driver (used by 0001_init). */
    function migrator_schema_path($driver)
    {
        $root = dirname(__DIR__);
        if ($driver === 'sqlite') {
            return $root . '/sql/schema/sqlite.sql';
        }
        if ($driver === 'pgsql') {
            return $root . '/sql/schema/pgsql.sql';
        }
        return $root . '/sql/acme-db.sql';
    }
}

if (!function_exists('migrator_ensure_version_table')) {
    /** Create the schema_version table if it does not exist (portable DDL). */
    function migrator_ensure_version_table($db)
    {
        $driver = db_driver($db);
        if ($driver === 'pgsql') {
            $sql = 'CREATE TABLE IF NOT EXISTS schema_version ('
                . 'version VARCHAR(20) PRIMARY KEY, '
                . 'name VARCHAR(191) NOT NULL, '
                . 'applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)';
        } elseif ($driver === 'sqlite') {
            $sql = 'CREATE TABLE IF NOT EXISTS schema_version ('
                . 'version VARCHAR(20) PRIMARY KEY, '
                . 'name VARCHAR(191) NOT NULL, '
                . 'applied_at TEXT DEFAULT CURRENT_TIMESTAMP)';
        } else {
            $sql = 'CREATE TABLE IF NOT EXISTS schema_version ('
                . 'version VARCHAR(20) NOT NULL, '
                . 'name VARCHAR(191) NOT NULL, '
                . 'applied_at DATETIME DEFAULT CURRENT_TIMESTAMP, '
                . 'PRIMARY KEY (version)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        }
        $db->exec($sql);
    }
}

if (!function_exists('migrator_applied_versions')) {
    /** @return string[] applied version ids, ascending */
    function migrator_applied_versions($db)
    {
        migrator_ensure_version_table($db);
        $stmt = $db->query('SELECT version FROM schema_version ORDER BY version');
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : array();
        return $rows ?: array();
    }
}

if (!function_exists('migrator_discover')) {
    /**
     * Discover migration files (NNNN_name.php) sorted by version.
     * @return array<int,array{version:string,name:string,file:string}>
     */
    function migrator_discover($dir)
    {
        $out = array();
        $files = glob($dir . '/*.php');
        if ($files === false) {
            return $out;
        }
        foreach ($files as $file) {
            $base = basename($file, '.php');
            if (preg_match('/^(\d+)_(.+)$/', $base, $m)) {
                $out[] = array('version' => $m[1], 'name' => $m[2], 'file' => $file);
            }
        }
        usort($out, function ($a, $b) {
            return strcmp($a['version'], $b['version']);
        });
        return $out;
    }
}

if (!function_exists('migrator_table_exists')) {
    /** Portable "does this table exist?" probe. */
    function migrator_table_exists($db, $table)
    {
        try {
            $db->query('SELECT 1 FROM ' . $table . ' LIMIT 1');
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }
}

if (!function_exists('migrator_mark_applied')) {
    function migrator_mark_applied($db, $version, $name)
    {
        $stmt = $db->prepare('INSERT INTO schema_version (version, name) VALUES (:v, :n)');
        $stmt->execute(array(':v' => $version, ':n' => $name));
    }
}

if (!function_exists('migrator_pending')) {
    /** @return array<int,array{version:string,name:string,file:string}> */
    function migrator_pending($db, $dir = null)
    {
        $dir = $dir ?: migrator_dir();
        $applied = migrator_applied_versions($db);
        $pending = array();
        foreach (migrator_discover($dir) as $mig) {
            if (!in_array($mig['version'], $applied, true)) {
                $pending[] = $mig;
            }
        }
        return $pending;
    }
}

if (!function_exists('migrator_run_sql_file')) {
    /**
     * Execute a .sql file of ';'-delimited statements, one at a time.
     */
    function migrator_run_sql_file($db, $path)
    {
        if (!is_file($path)) {
            throw new RuntimeException('Schema file not found: ' . $path);
        }
        $content = file_get_contents($path);
        $commands = '';
        foreach (explode("\n", $content) as $line) {
            $line = trim($line);
            if ($line !== '' && substr($line, 0, 2) !== '--') {
                $commands .= $line . "\n";
            }
        }
        foreach (explode(';', $commands) as $sql) {
            $sql = trim($sql);
            if ($sql !== '') {
                $db->exec($sql);
            }
        }
    }
}

if (!function_exists('migrator_apply')) {
    /** Apply one migration and record it. Returns its row of migrator_run()'s result. */
    function migrator_apply($db, array $mig, $log)
    {
        $driver = db_driver($db);
        try {
            $migration = require $mig['file'];
            if (is_array($migration) && isset($migration['up']) && is_callable($migration['up'])) {
                $migration['up']($db, $driver);
            }
            migrator_mark_applied($db, $mig['version'], $mig['name']);
            if ($log) {
                $log('Applied ' . $mig['version'] . '_' . $mig['name']);
            }
            return array('version' => $mig['version'], 'name' => $mig['name'], 'status' => 'applied');
        } catch (Exception $e) {
            if ($log) {
                $log('ERROR ' . $mig['version'] . ': ' . $e->getMessage());
            }
            return array('version' => $mig['version'], 'name' => $mig['name'], 'status' => 'error', 'message' => $e->getMessage());
        }
    }
}

if (!function_exists('migrator_run')) {
    /**
     * Apply all pending migrations in order. Idempotent.
     *
     * @param mixed         $db  PDO connection
     * @param string|null   $dir migrations directory (defaults to migrator_dir())
     * @param callable|null $log optional fn(string) progress logger
     * @return array<int,array{version:string,name:string,status:string,message?:string}>
     */
    function migrator_run($db, $dir = null, $log = null)
    {
        $dir = $dir ?: migrator_dir();
        $results = array();
        migrator_ensure_version_table($db);
        $applied = migrator_applied_versions($db);
        $all = migrator_discover($dir);

        // Baseline adoption: an existing (legacy) schema with no version rows.
        // The first migration is recorded as applied rather than re-run, so we
        // never try to recreate tables that already exist.
        if (empty($applied) && !empty($all) && migrator_table_exists($db, 'configuration')) {
            $first = $all[0];
            migrator_mark_applied($db, $first['version'], $first['name']);
            $applied[] = $first['version'];
            $results[] = array('version' => $first['version'], 'name' => $first['name'], 'status' => 'baseline-adopted');
            if ($log) {
                $log('Adopted existing schema as baseline ' . $first['version'] . '_' . $first['name']);
            }
        }

        foreach ($all as $mig) {
            if (in_array($mig['version'], $applied, true)) {
                continue;
            }
            $result = migrator_apply($db, $mig, $log);
            $results[] = $result;
            if ($result['status'] === 'error') {
                break; // stop on first failure; do not apply later migrations
            }
        }
        return $results;
    }
}

if (!function_exists('migrator_current_version')) {
    /** The highest applied migration id, or null if none. */
    function migrator_current_version($db)
    {
        $applied = migrator_applied_versions($db);
        return empty($applied) ? null : end($applied);
    }
}
