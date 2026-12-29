<?php
/**
 * CommentsPress local environment overrides — TEMPLATE.
 *
 * Copy to config/env.php (git-ignored) and fill in real values, OR set the
 * equivalent environment variables in your web server / container. Environment
 * variables take precedence over anything returned here (see library/config.php).
 *
 * Every key is optional; unset keys fall back to the application defaults.
 */

return array(
    // ---- Application ----
    'SECRET'          => '',                                  // signs tokens; required, 32 random characters or more
    'ALLOWED_ORIGINS' => '*',                                 // CORS: '*' or comma-separated origins
    'ALLOWED_METHODS' => 'GET,POST',
    'DEBUG'           => false,
    'DEMO'            => false,
    // disabled | sendgrid | default | mail | phpmailer
    'MAILMETHOD'      => 'disabled',

    // ---- Database ----
    // Driver support beyond mysql (sqlite, pgsql) arrives in a later milestone;
    // for now 'mysql' is the only production driver.
    'DB_DRIVER'   => 'mysql',
    'DB_SERVER'   => 'localhost',
    'DB_PORT'     => '3306',
    'DB_NAME'     => 'commentspress',
    'DB_USERNAME' => 'root',
    'DB_PASSWORD' => '',
    // For sqlite (future): absolute path to the database file.
    'DB_SQLITE_PATH' => '',

    // ---- Mail (SMTP) ----
    'MAIL_HOST'         => '',
    'MAIL_PORT'         => '587',
    'MAIL_USERNAME'     => '',
    'MAIL_PASSWORD'     => '',
    'MAIL_FROM'         => 'noreply@example.com',
    'MAIL_REPLY_TO'     => '',
    'MAIL_SENDGRID_KEY' => '',
);
