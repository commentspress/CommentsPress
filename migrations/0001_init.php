<?php
/**
 * Migration 0001 — initial schema.
 *
 * Loads the driver-appropriate base schema (sql/schema/sqlite.sql,
 * sql/schema/pgsql.sql, or sql/acme-db.sql for MySQL). On existing installs this
 * migration is baseline-adopted by the migrator rather than executed.
 */

require_once __DIR__ . '/../library/migrator.php';

return array(
    'up' => function ($db, $driver) {
        migrator_run_sql_file($db, migrator_schema_path($driver));
    },
    'down' => function ($db, $driver) {
        $tables = array(
            'flaggedComment', 'commentVotes', 'comments', 'conversations',
            'threads', 'pages', 'contactForms', 'configuration', 'users',
        );
        foreach ($tables as $table) {
            try {
                $db->exec('DROP TABLE IF EXISTS ' . $table);
            } catch (Exception $e) {
                // best-effort teardown
            }
        }
    },
);
