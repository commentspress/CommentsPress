<?php
/**
 * Migration 0002 — indexes for comment lookups.
 *
 * The nested-comment queries (by page, by parent, by author) arriving in the
 * REST API v1 milestone benefit from these indexes. Written to be idempotent
 * across drivers: SQLite/PostgreSQL support CREATE INDEX IF NOT EXISTS; MySQL
 * 5.7 does not, so a duplicate-index error there is caught and ignored.
 */

return array(
    'up' => function ($db, $driver) {
        $indexes = array(
            'idx_comments_pageId'   => 'comments (pageId)',
            'idx_comments_parentId' => 'comments (parentId)',
            'idx_comments_userId'   => 'comments (userId)',
        );
        foreach ($indexes as $name => $target) {
            try {
                if ($driver === 'mysql') {
                    $db->exec('CREATE INDEX ' . $name . ' ON ' . $target);
                } else {
                    $db->exec('CREATE INDEX IF NOT EXISTS ' . $name . ' ON ' . $target);
                }
            } catch (Exception $e) {
                // index already exists (MySQL has no IF NOT EXISTS) — ignore
            }
        }
    },
    'down' => function ($db, $driver) {
        foreach (array('idx_comments_pageId', 'idx_comments_parentId', 'idx_comments_userId') as $name) {
            try {
                if ($driver === 'mysql') {
                    $db->exec('DROP INDEX ' . $name . ' ON comments');
                } else {
                    $db->exec('DROP INDEX IF EXISTS ' . $name);
                }
            } catch (Exception $e) {
                // best-effort
            }
        }
    },
);
