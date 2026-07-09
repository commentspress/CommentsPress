<?php
/**
 * Migration 0003 — multi-client (multi-tenant) support.
 *
 * Adds a `clients` table and a nullable `clientId` column to the content tables,
 * repoints the pages uniqueness from (slug) to (clientId, slug) so different
 * clients may reuse the same slug, then backfills a "default" client and assigns
 * all existing rows to it. `configuration` rows stay global (clientId NULL) and
 * act as fallbacks for per-client settings.
 */

return array(
    'up' => function ($db, $driver) {
        // --- 1. clients table + clientId columns + pages unique swap (per driver) ---
        if ($driver === 'sqlite') {
            $stmts = array(
                "CREATE TABLE clients (
                    id VARCHAR(32) NOT NULL PRIMARY KEY,
                    name VARCHAR(191) NOT NULL,
                    slug VARCHAR(191) NOT NULL,
                    apiKey VARCHAR(64) NOT NULL,
                    allowedOrigins TEXT,
                    settings TEXT,
                    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE (slug),
                    UNIQUE (apiKey)
                )",
                'ALTER TABLE comments ADD COLUMN clientId VARCHAR(32)',
                'ALTER TABLE threads ADD COLUMN clientId VARCHAR(32)',
                'ALTER TABLE contactForms ADD COLUMN clientId VARCHAR(32)',
                'ALTER TABLE configuration ADD COLUMN clientId VARCHAR(32)',
                // SQLite cannot drop an inline UNIQUE(slug); rebuild pages with a
                // composite (clientId, slug) unique instead.
                "CREATE TABLE pages_new (
                    id VARCHAR(32) NOT NULL PRIMARY KEY,
                    clientId VARCHAR(32),
                    slug VARCHAR(191) NOT NULL,
                    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                    deleted_at TEXT,
                    lockedComments INTEGER,
                    UNIQUE (clientId, slug)
                )",
                'INSERT INTO pages_new (id, slug, created_at, updated_at, deleted_at, lockedComments)
                    SELECT id, slug, created_at, updated_at, deleted_at, lockedComments FROM pages',
                'DROP TABLE pages',
                'ALTER TABLE pages_new RENAME TO pages',
            );
        } elseif ($driver === 'pgsql') {
            $stmts = array(
                "CREATE TABLE clients (
                    id VARCHAR(32) NOT NULL PRIMARY KEY,
                    name VARCHAR(191) NOT NULL,
                    slug VARCHAR(191) NOT NULL,
                    apiKey VARCHAR(64) NOT NULL,
                    allowedOrigins TEXT,
                    settings TEXT,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE (slug),
                    UNIQUE (apiKey)
                )",
                'ALTER TABLE comments ADD COLUMN clientId VARCHAR(32)',
                'ALTER TABLE threads ADD COLUMN clientId VARCHAR(32)',
                'ALTER TABLE contactForms ADD COLUMN clientId VARCHAR(32)',
                'ALTER TABLE configuration ADD COLUMN clientId VARCHAR(32)',
                'ALTER TABLE pages ADD COLUMN clientId VARCHAR(32)',
                'ALTER TABLE pages DROP CONSTRAINT IF EXISTS pages_slug_key',
                'ALTER TABLE pages ADD CONSTRAINT pages_client_slug_unique UNIQUE (clientId, slug)',
            );
        } else { // mysql / mariadb
            $stmts = array(
                "CREATE TABLE clients (
                    id VARCHAR(32) NOT NULL,
                    name VARCHAR(191) NOT NULL,
                    slug VARCHAR(191) NOT NULL,
                    apiKey VARCHAR(64) NOT NULL,
                    allowedOrigins TEXT,
                    settings TEXT,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    UNIQUE KEY clients_slug_unique (slug),
                    UNIQUE KEY clients_apikey_unique (apiKey)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                'ALTER TABLE comments ADD COLUMN clientId VARCHAR(32) NULL',
                'ALTER TABLE threads ADD COLUMN clientId VARCHAR(32) NULL',
                'ALTER TABLE contactForms ADD COLUMN clientId VARCHAR(32) NULL',
                'ALTER TABLE configuration ADD COLUMN clientId VARCHAR(32) NULL',
                'ALTER TABLE pages ADD COLUMN clientId VARCHAR(32) NULL',
                'ALTER TABLE pages DROP INDEX pages_slug_unique',
                'ALTER TABLE pages ADD UNIQUE KEY pages_client_slug_unique (clientId, slug)',
            );
        }
        foreach ($stmts as $sql) {
            $db->exec($sql);
        }

        // --- 2. Backfill a default client and assign existing rows to it ---
        $clientId = bin2hex(random_bytes(16));
        $apiKey = bin2hex(random_bytes(24));
        $defaults = json_encode(array(
            'anonymousComments' => false,
            'moderateComments'  => false,
            'unlimitedReplies'  => false,
            'theme'             => 'default',
            'locale'            => 'en',
        ));
        $ins = $db->prepare('INSERT INTO clients (id, name, slug, apiKey, allowedOrigins, settings) VALUES (:id, :name, :slug, :key, :origins, :settings)');
        $ins->execute(array(
            ':id' => $clientId,
            ':name' => 'Default',
            ':slug' => 'default',
            ':key' => $apiKey,
            ':origins' => '*',
            ':settings' => $defaults,
        ));

        foreach (array('pages', 'comments', 'threads', 'contactForms') as $table) {
            $upd = $db->prepare('UPDATE ' . $table . ' SET clientId = :cid WHERE clientId IS NULL');
            $upd->execute(array(':cid' => $clientId));
        }
    },

    'down' => function ($db, $driver) {
        try {
            $db->exec('DROP TABLE IF EXISTS clients');
        } catch (Exception $e) {
            // best effort; column drops are left in place (destructive on SQLite)
        }
    },
);
