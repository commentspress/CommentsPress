<?php
/**
 * Migration 0004 — per-client roles.
 *
 * Adds a `user_client_roles` table mapping (userId, clientId) -> role, where
 * role is one of: user, author, moderator, admin. Global `superadmin` continues
 * to be represented by users.clientLevel = 3 (kept for backward compatibility).
 *
 * Backfill: every existing user with clientLevel >= 2 is granted the 'admin'
 * role on the default client, so current admins keep their moderation access
 * after the roles layer is introduced.
 */

return array(
    'up' => function ($db, $driver) {
        if ($driver === 'pgsql') {
            $create = "CREATE TABLE user_client_roles (
                userId VARCHAR(32) NOT NULL,
                clientId VARCHAR(32) NOT NULL,
                role VARCHAR(20) NOT NULL DEFAULT 'user',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (userId, clientId)
            )";
        } elseif ($driver === 'sqlite') {
            $create = "CREATE TABLE user_client_roles (
                userId VARCHAR(32) NOT NULL,
                clientId VARCHAR(32) NOT NULL,
                role VARCHAR(20) NOT NULL DEFAULT 'user',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (userId, clientId)
            )";
        } else { // mysql / mariadb
            $create = "CREATE TABLE user_client_roles (
                userId VARCHAR(32) NOT NULL,
                clientId VARCHAR(32) NOT NULL,
                role VARCHAR(20) NOT NULL DEFAULT 'user',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (userId, clientId)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        }
        $db->exec($create);

        // Backfill: grant existing admins (clientLevel >= 2) the 'admin' role on
        // the default client, if one exists (created by migration 0003).
        $defaultId = null;
        try {
            $stmt = $db->query("SELECT id FROM clients WHERE slug = 'default'");
            if ($stmt) {
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                $defaultId = $row ? $row['id'] : null;
            }
        } catch (Exception $e) {
            $defaultId = null;
        }

        if ($defaultId !== null) {
            $users = $db->query("SELECT id, clientLevel FROM users")->fetchAll(PDO::FETCH_ASSOC);
            $ins = $db->prepare('INSERT INTO user_client_roles (userId, clientId, role) VALUES (:uid, :cid, :role)');
            foreach ($users as $u) {
                if ((int) $u['clientLevel'] >= 2) {
                    $ins->execute(array(':uid' => $u['id'], ':cid' => $defaultId, ':role' => 'admin'));
                }
            }
        }
    },

    'down' => function ($db, $driver) {
        try {
            $db->exec('DROP TABLE IF EXISTS user_client_roles');
        } catch (Exception $e) {
            // best effort
        }
    },
);
