<?php
/**
 * Migration 0007 - tell guests from people with an account.
 *
 * A guest comment used to be saved under whoever owned the address the guest
 * typed. Guests now get a row of their own, and the address they typed goes in
 * this column. Guests from before stay as they are, since nothing marks them.
 */

return array(
    'up' => function ($db, $driver) {
        $db->exec('ALTER TABLE users ADD COLUMN guestEmail VARCHAR(191) NULL');
    },
    'down' => function ($db, $driver) {
        $db->exec('ALTER TABLE users DROP COLUMN guestEmail');
    },
);
