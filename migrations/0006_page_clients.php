<?php
/**
 * Migration 0006 - give every page to a client.
 *
 * Pages added in the dashboard or through the older comments endpoint were
 * saved without a client, so the embed never saw them or their comment lock.
 * A page whose slug the default client already has stays as it is, because the
 * two would clash.
 */

return array(
    'up' => function ($db, $driver) {
        $clientId = $db->query("SELECT id FROM clients WHERE slug = 'default'")->fetchColumn();
        if (!$clientId) {
            return;
        }
        $taken = $db->prepare('SELECT COUNT(*) FROM pages WHERE clientId = :cid AND slug = :slug');
        $assign = $db->prepare('UPDATE pages SET clientId = :cid WHERE id = :id');
        foreach ($db->query('SELECT id, slug FROM pages WHERE clientId IS NULL')->fetchAll(PDO::FETCH_ASSOC) as $page) {
            $taken->execute(array(':cid' => $clientId, ':slug' => $page['slug']));
            $count = (int) $taken->fetchColumn();
            $taken->closeCursor();
            if ($count === 0) {
                $assign->execute(array(':cid' => $clientId, ':id' => $page['id']));
            }
        }
    },
    'down' => function ($db, $driver) {
        // Nothing records which pages had no client before.
    },
);
