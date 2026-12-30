<?php
/**
 * Migration 0005 - room for real messages and addresses.
 *
 * Contact and chat messages were limited to 255 characters and email addresses
 * to 40, so MySQL and PostgreSQL refused longer ones. SQLite does not enforce
 * column lengths and needs no change.
 */

return array(
    'up' => function ($db, $driver) {
        $columns = array(
            array('contactForms', 'email', 'VARCHAR(191)'),
            array('contactForms', 'subject', 'VARCHAR(191)'),
            array('contactForms', 'message', 'TEXT'),
            array('conversations', 'message', 'TEXT'),
            array('users', 'email', 'VARCHAR(191)'),
            array('users', 'displayName', 'VARCHAR(191)'),
        );
        foreach ($columns as $c) {
            list($table, $column, $type) = $c;
            if ($driver === 'mysql') {
                $db->exec("ALTER TABLE $table MODIFY $column $type NOT NULL");
            } elseif ($driver === 'pgsql') {
                $db->exec("ALTER TABLE $table ALTER COLUMN $column TYPE $type");
            }
        }
    },
    'down' => function ($db, $driver) {
        // Shortening the columns again could cut stored text, so they stay as they are.
    },
);
