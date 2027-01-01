<?php
/**
 * Confirming the email address of a new account with a link, for the sites
 * that ask for it. It only counts while the install can send email, so turning
 * email off never locks anyone out.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

require_once __DIR__ . '/password_reset.php';

/** @param array|false|null $site row from the clients table */
function email_confirmation_on($site)
{
    return clientSettingBool($site, 'confirmEmail', false) && password_reset_available();
}

/** Whether any site asks for it. Accounts belong to all sites together. */
function email_confirmation_used()
{
    if (!password_reset_available()) {
        return false;
    }
    foreach (listClients() as $site) {
        if (email_confirmation_on($site)) {
            return true;
        }
    }
    return false;
}

/** The link works for a day. */
function email_confirmation_token(array $client, $now = null)
{
    return account_link_token($client, 'confirm', 86400, $now);
}

/** The account a confirmation link belongs to, or null when the link no longer works. */
function email_confirmation_client($token)
{
    return account_link_client($token, 'confirm');
}

/** The HTML of the email. */
function email_confirmation_message(array $client, $site)
{
    $link = htmlspecialchars($site . '/accounts/?action=confirmEmail&token=' . rawurlencode(email_confirmation_token($client)), ENT_QUOTES);
    return '<p>Hello ' . htmlspecialchars($client['displayName'], ENT_QUOTES) . ',</p>'
        . '<p>Someone made an account with this address on ' . htmlspecialchars($site, ENT_QUOTES) . '. If it was you, open this link within a day and confirm it:</p>'
        . '<p><a href="' . $link . '">' . $link . '</a></p>'
        . '<p>If it was not you, ignore this email.</p>';
}

/** Send the link. False when the email could not be sent. */
function email_confirmation_send(array $client)
{
    $sent = sendEmail('Confirm your email address', $client['email'], email_confirmation_message($client, password_reset_site()));
    if (!$sent) {
        error_log('CommentsPress: a confirmation email was not sent.');
    }
    return (bool) $sent;
}

/**
 * A provider checked the address of someone who signs in. Whoever registered it
 * with a password before may be someone else, so that password stops working.
 */
function email_confirmed_by_provider($email)
{
    $client = getClient($email);
    if ($client && !accountBlocked($client) && !emailConfirmed($client['id']) && email_confirmation_used()) {
        updatePassword(password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $client['id']);
        setEmailConfirmed($client['id']);
    }
}
