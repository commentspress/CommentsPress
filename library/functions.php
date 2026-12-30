<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once 'error_responses.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/paths.php';
require_once 'jwt/ValidatesJWT.php';
require_once 'jwt/JWTException.php';
require_once 'jwt/JWT.php';
require_once __DIR__ . '/mail.php';

use Ahc\Jwt\JWT;

function generateUuid()
{
    // 32-char hex identifier (128 bits of entropy), matching the varchar(32)
    // id columns. Generated in PHP so it is independent of the database driver
    // (the old implementation ran MySQL's uuid(), which is not portable to
    // SQLite or PostgreSQL).
    return bin2hex(random_bytes(16));
}

/**
 * Checks if a folder exist and return canonicalized absolute pathname (sort version)
 * @param string $folder the path being checked.
 * @return mixed returns the canonicalized absolute pathname on success otherwise FALSE is returned
 */
function folder_exist($folder)
{
    // Get canonicalized absolute pathname
    $path = realpath($folder);

    // If it exist, check if it's a directory
    return ($path !== false && is_dir($path)) ? $path : false;
}

/**
 * Get header Authorization
 * */
function getAuthorizationHeader()
{
    $headers = null;
    if (isset($_SERVER['Authorization'])) {
        $headers = trim($_SERVER["Authorization"]);
    } elseif (isset($_SERVER['HTTP_AUTHORIZATION'])) { //Nginx or fast CGI
        $headers = trim($_SERVER["HTTP_AUTHORIZATION"]);
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) { //Set in api/.htaccess, renamed by the rewrite
        $headers = trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    } elseif (function_exists('apache_request_headers')) {
        $requestHeaders = apache_request_headers();
        // Server-side fix for bug in old Android versions (a nice side-effect of this fix means we don't care about capitalization for Authorization)
        $requestHeaders = array_combine(array_map('ucwords', array_keys($requestHeaders)), array_values($requestHeaders));
        if (isset($requestHeaders['Authorization'])) {
            $headers = trim($requestHeaders['Authorization']);
        }
    }
    return $headers;
}
/**
 * get access token from header
 * */
function getBearerToken()
{
    $headers = getAuthorizationHeader();
    // HEADER: Get the access token from the header
    if (!empty($headers) && preg_match('/Bearer\s(\S+)/', $headers, $matches)) {
        return $matches[1];
    }
    return null;
}

/**
 *
 */
function IsLoggedInAndHasAccess($clientLevel = null)
{
    if (!isset($_SESSION['loggedin'])) {
        $message = "<p class='error'>Sign in to see that page.</p>";
        $_SESSION['message'] = $message;
        return false;
    }
    if (isset($_SESSION['clientData']) && isset($_SESSION['clientData']['id'])) {

        // check client level
        if (
            $clientLevel != null &&
            $_SESSION['clientData']['clientLevel'] < $clientLevel
        ) {
            $message = "<p class='error'>Your account does not have access to that page.</p>";
            $_SESSION['message'] = $message;
            return false;
        }
    } else {
        return false;
    }

    return true;
}

/**
 * Mark that changes when the password does. Tokens and sessions carry it, so
 * changing a password signs every other device out.
 */
function passwordStamp($hash)
{
    return substr(hash_hmac('sha256', (string) $hash, SECRET), 0, 16);
}

/**
 * Whether a token or session mark still matches the stored password.
 */
function passwordStampMatches($stamp, $hash)
{
    return is_string($stamp) && hash_equals(passwordStamp($hash), $stamp);
}

function getJwtToken($clientData)
{
    $client = getClient($clientData['email']);
    $clientData['typ'] = 'access';
    $clientData['pv'] = passwordStamp($client['password']);
    $jwt = new JWT(SECRET);
    return $jwt->encode($clientData);
}

function getJwtPayload($token = null)
{
    if ($token == null) {
        $token = getBearerToken();
    }
    $jwt = new JWT(SECRET);
    try {
        $payload = $jwt->decode($token);
    } catch (\Throwable $th) {
        $errorStatus = App\ErrorStatus::getInstance();
        $errorStatus->response(403, 'Invalid jwt token, likely expired');
    }
    $client = isset($payload['email']) ? getClient($payload['email']) : null;
    if (
        (isset($payload['typ']) && $payload['typ'] !== 'access')
        || !$client
        || !passwordStampMatches(isset($payload['pv']) ? $payload['pv'] : null, $client['password'])
    ) {
        App\ErrorStatus::getInstance()->response(403, 'Invalid jwt token, likely expired');
    }
    return $payload;
}

function checkEmail($clientEmail)
{
    return filter_var($clientEmail, FILTER_VALIDATE_EMAIL);
}

// Check the password for a minimum of 8 characters,
// at least one 1 capital letter, at least 1 number and
// at least 1 special character
function checkPassword($clientPassword)
{
    $pattern = '/^(?=.*[[:digit:]])(?=.*[[:punct:]])(?=.*[A-Z])(?=.*[a-z])([^\s]){8,}$/';
    return preg_match($pattern, $clientPassword);
}

/**
 * Check a typed password against a stored hash. Older versions escaped the
 * special characters before hashing on the web pages, but not in the API, so
 * both forms are accepted.
 */
function passwordMatches($typed, $hash)
{
    if (!is_string($typed) || $typed === '' || !is_string($hash)) {
        return false;
    }
    return password_verify($typed, $hash)
        || password_verify(filter_var($typed, FILTER_SANITIZE_FULL_SPECIAL_CHARS), $hash);
}

function sentTestEmail($formEmails)
{
    return sendEmail('test email', $formEmails['data'], 'test email successful');
}
