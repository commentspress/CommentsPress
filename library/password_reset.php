<?php
/**
 * Password reset by email: a signed link that works for an hour and stops
 * working once the password changes.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

/** Whether a reset link can be sent: email works and the site knows its address. */
function password_reset_available()
{
    $mail = (defined('MAILMETHOD') && MAILMETHOD !== 'disabled') || is_file(__DIR__ . '/mailFunctions.php');
    return $mail && password_reset_site() !== '';
}

/**
 * The stored site address. The request's Host header is not used, since
 * whoever asks for the reset chooses it and would receive the link.
 */
function password_reset_site()
{
    $row = getConfigData('site_url');
    return $row ? rtrim(trim((string) $row['data']), '/') : '';
}

/** @param array $client a row from getClient() */
function password_reset_token(array $client, $now = null)
{
    return account_link_token($client, 'reset', 3600, $now);
}

/** The account a reset link belongs to, or null when the link no longer works. */
function password_reset_client($token)
{
    return account_link_client($token, 'reset');
}

/**
 * A signed token for a link in an email. It stops working when the password changes.
 *
 * @param array  $client a row from getClient()
 * @param string $type   what the link is for
 */
function account_link_token(array $client, $type, $seconds, $now = null)
{
    $jwt = new Ahc\Jwt\JWT(SECRET);
    return $jwt->encode(array(
        'typ'   => $type,
        'email' => $client['email'],
        'pv'    => passwordStamp($client['password']),
        'exp'   => ($now === null ? time() : (int) $now) + $seconds,
    ));
}

/** The account such a token belongs to, or null when it does not work or is for something else. */
function account_link_client($token, $type)
{
    try {
        $jwt = new Ahc\Jwt\JWT(SECRET);
        $payload = $jwt->decode((string) $token);
    } catch (\Throwable $th) {
        return null;
    }
    if (!isset($payload['typ'], $payload['email'], $payload['pv']) || $payload['typ'] !== $type) {
        return null;
    }
    $client = getClient($payload['email']);
    return $client && !accountBlocked($client) && passwordStampMatches($payload['pv'], $client['password']) ? $client : null;
}

/**
 * Three requests an hour for one address and ten from one visitor, counted the
 * same whether or not the address has an account.
 */
function password_reset_allowed(CacheStore $store, $email, $ip, $now = null, $type = 'reset')
{
    $visitor = rate_limit_check($store, $type . ':' . $ip, 10, 3600, $now);
    return $visitor['allowed'] && rate_limit_check($store, $type . ':' . strtolower((string) $email), 3, 3600, $now)['allowed'];
}

/** The HTML of the email. */
function password_reset_message(array $client, $site)
{
    $link = htmlspecialchars($site . '/accounts/?action=resetPassword&token=' . rawurlencode(password_reset_token($client)), ENT_QUOTES);
    return '<p>Hello ' . htmlspecialchars($client['displayName'], ENT_QUOTES) . ',</p>'
        . '<p>Someone asked to reset your password on ' . htmlspecialchars($site, ENT_QUOTES) . '. To choose a new one, open this link within an hour:</p>'
        . '<p><a href="' . $link . '">' . $link . '</a></p>'
        . '<p>If it was not you, ignore this email. Your password stays the same.</p>';
}
