<?php

/**
 * account controller
 */
// Create or access a Session
define('APP_INIT', true);
session_start(array('cookie_httponly' => true, 'cookie_samesite' => 'Lax'));
$GLOBALS['root'] = "../";
require_once __DIR__ . '/../library/paths.php';
const LOGIN_PAGE = 'accounts/?action=login';
if (!file_exists(__DIR__ . '/../config/db.php')) {
    cp_redirect(cp_url('install/'));
    exit;
}
$action = filter_input(INPUT_POST, 'action');
if ($action == null) {
    $action = filter_input(INPUT_GET, 'action');
}
// Get the database connection file
require_once '../config/connections.php';
require_once '../library/functions.php';
require_once '../library/rate_limit.php';
require_once '../library/email_confirmation.php';
// Get the acme model for use as needed
require_once '../model/form-model.php';
require_once '../model/accounts-model.php';
require_once '../model/pages-model.php';
require_once '../model/reviews-model.php';
require_once '../model/configuration-model.php';
require_once '../model/clients-model.php';
require_once '../model/roles-model.php';
require_once '../library/sso.php';

refreshUserSession();

/** Where a signed-in user starts. */
function account_home()
{
    return cp_url(opensAdmin($_SESSION['clientData']) ? 'cp-manage/' : 'accounts/');
}

/** Hand the sign-in to the embedded comments that opened this window, and end. */
function finish_popup(array $client)
{
    unset($client['password']);
    echo ssoPopupResponseHtml(array('type' => 'cp-sso', 'ok' => true, 'token' => getJwtToken($client), 'user' => $client));
    exit;
}

$popup = filter_input(INPUT_POST, 'popup') !== null || filter_input(INPUT_GET, 'popup') !== null;

$directoryURI = $_SERVER['REQUEST_URI'];

if ($action === 'oauth_start') {
    $provider = strtolower(filter_input(INPUT_GET, 'provider', FILTER_SANITIZE_SPECIAL_CHARS));
    if (!sso_provider_exists($provider)) {
        $_SESSION['message'] = '<p class="error">Invalid provider.</p>';
        cp_redirect(cp_url(LOGIN_PAGE));
        exit;
    }
    // Optional per-client SSO: a client slug resolves that tenant's credentials.
    $clientSlug = filter_input(INPUT_GET, 'client', FILTER_SANITIZE_SPECIAL_CHARS);
    $ssoClient = ($clientSlug && function_exists('getClientBySlug')) ? getClientBySlug($clientSlug) : null;
    $popup = filter_input(INPUT_GET, 'mode', FILTER_SANITIZE_SPECIAL_CHARS) === 'popup';

    // An install can have two addresses. Start on the one the provider returns to, once.
    $ssoConfig = ssoNormalizeConfig($provider, ssoGetConfig($provider, null, $ssoClient));
    if ($ssoConfig['client_id'] !== '' && !ssoRedirectIsHere($ssoConfig['redirect_uri']) && filter_input(INPUT_GET, 'moved') === null) {
        $start = strtok($ssoConfig['redirect_uri'], '?');
        if ($start) {
            cp_redirect($start . '?' . http_build_query(array('action' => 'oauth_start', 'provider' => $provider, 'client' => (string) $clientSlug, 'mode' => $popup ? 'popup' : '', 'moved' => 1)));
            exit;
        }
    }

    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state'] = $state;
    $_SESSION['oauth_provider'] = $provider;
    $_SESSION['oauth_client_slug'] = $clientSlug ?: '';
    $_SESSION['oauth_mode'] = $popup ? 'popup' : 'redirect';
    $url = ssoAuthUrl($provider, $state, null, $ssoClient);
    if ($url === '') {
        $_SESSION['message'] = '<p class="error">SSO is not configured for this provider.</p>';
        cp_redirect(cp_url(LOGIN_PAGE));
        exit;
    }
    cp_redirect($url);
    exit;
}

if ($action === 'oauth_callback') {
    $provider = isset($_SESSION['oauth_provider']) ? $_SESSION['oauth_provider'] : '';
    $state = filter_input(INPUT_GET, 'state', FILTER_SANITIZE_SPECIAL_CHARS);
    $code = filter_input(INPUT_GET, 'code', FILTER_SANITIZE_SPECIAL_CHARS);
    $mode = isset($_SESSION['oauth_mode']) ? $_SESSION['oauth_mode'] : 'redirect';
    $clientSlug = isset($_SESSION['oauth_client_slug']) ? $_SESSION['oauth_client_slug'] : '';
    $ssoClient = ($clientSlug !== '' && function_exists('getClientBySlug')) ? getClientBySlug($clientSlug) : null;

    // Emit a popup postMessage response (embeds) or fall back to a redirect.
    $ssoFail = function ($msg) use ($mode) {
        if ($mode === 'popup') {
            echo ssoPopupResponseHtml(array('type' => 'cp-sso', 'ok' => false, 'error' => $msg));
            exit;
        }
        $_SESSION['message'] = '<p class="error">' . htmlspecialchars($msg) . '</p>';
        cp_redirect(cp_url(LOGIN_PAGE));
        exit;
    };

    if (filter_input(INPUT_GET, 'error') === 'access_denied') {
        $ssoFail('The sign-in was cancelled.');
    }
    if (!sso_provider_exists($provider) || $state === null || $state === '' || $code === null || $code === '') {
        $ssoFail('Invalid OAuth callback.');
    }
    if (!isset($_SESSION['oauth_state']) || $_SESSION['oauth_state'] !== $state) {
        $ssoFail('Invalid state. Please try again.');
    }
    unset($_SESSION['oauth_state'], $_SESSION['oauth_provider'], $_SESSION['oauth_mode'], $_SESSION['oauth_client_slug']);
    $label = sso_provider_def($provider)['label'];
    $tokenResult = ssoExchangeCodeForToken($provider, $code, $state, null, $ssoClient);
    if (!is_array($tokenResult) || !isset($tokenResult['access_token'])) {
        error_log('CommentsPress sign-in with ' . $provider . ': ' . $tokenResult['error']);
        $ssoFail(!empty($tokenResult['unreachable'])
            ? 'This site cannot connect to ' . $label . ', so signing in with it does not work. Please sign in another way.'
            : $label . ' did not accept the sign-in. Please try again or sign in another way.');
    }
    $userInfo = ssoGetUserInfo($provider, $tokenResult['access_token'], null, $ssoClient, $tokenResult['id_token']);
    if (!$userInfo) {
        error_log('CommentsPress sign-in with ' . $provider . ': no user info');
        $ssoFail($label . ' did not send your details. Please try again or sign in another way.');
    }
    if (empty($userInfo['email'])) {
        $ssoFail($label . ' did not give a verified email address.');
    }
    if (recordsFull() && !getClient($userInfo['email'])) {
        $ssoFail(recordsFullMessage());
    }
    email_confirmed_by_provider($userInfo['email']);
    $clientData = findOrCreateUserByEmail(
        $userInfo['email'],
        $userInfo['name'],
        isset($userInfo['picture']) ? $userInfo['picture'] : null
    );
    if (!$clientData) {
        $ssoFail('Could not create or find your account.');
    }
    if (accountBlocked(getClient($clientData['email']))) {
        $ssoFail('This account is blocked.');
    }
    if ($mode === 'popup') {
        finish_popup($clientData);
    }
    startUserSession(getClient($clientData['email']), true);
    cp_redirect(account_home());
    exit;
}

switch ($action) {
    case 'registration':
        include '../view/registration.php';

        break;
    case 'logout':
        // destroy session
        session_destroy();
        session_start(array('cookie_httponly' => true, 'cookie_samesite' => 'Lax'));
        cp_redirect(cp_url());
        break;
    case 'register_user':
    $clientDisplayName = trim((string) filter_input(INPUT_POST, 'clientDisplayName'));
        $clientEmail = filter_input(INPUT_POST, 'clientEmail', FILTER_SANITIZE_EMAIL);
    $clientPassword = (string) filter_input(INPUT_POST, 'clientPassword');

        // validate
        $clientEmail = checkEmail($clientEmail);
        $checkPassword = checkPassword($clientPassword);

        $complete = !empty($clientDisplayName) && !empty($clientEmail) && !empty($checkPassword);
        // Before the address is looked up, or this form would tell who has an account.
        $hit = $complete ? rate_limit_hit('register') : null;
        if ($hit && !$hit['allowed']) {
            http_response_code(429);
            header('Retry-After: ' . $hit['retry_after']);
            $_SESSION['message'] = '<p class="error">Too many new accounts from your network. Try again later.</p>';
            include '../view/registration.php';
            exit;
        }
        if ($complete && recordsFull()) {
            $_SESSION['message'] = '<p class="error">' . recordsFullMessage() . '</p>';
            include '../view/registration.php';
            exit;
        }
        $existingEmail = $complete && checkExistingEmail($clientEmail);

        // Check for existing email address in the table
        if ($existingEmail) {
            $_SESSION['message'] = '<p class="error">There is already an account with that email. Sign in instead.</p>';
            include '../view/login.php';
            exit;
        }
        if (!$complete) {
            $_SESSION['message'] = '<p class="error">Fill in every field. The password needs 8 characters with an upper-case letter, a lower-case letter, a number and a symbol.</p>';
            include '../view/registration.php';
            exit;
        } else {
            try {
                // Hash the checked password
                $hashedPassword = password_hash($clientPassword, PASSWORD_DEFAULT);

                // Send the data to the model
                $regOutcome = regClient($clientEmail, $clientDisplayName, $hashedPassword);
                if ($regOutcome === 1) {
                    setcookie('displayName', $clientDisplayName, array(
                        'expires' => strtotime('+1 year'),
                        'path' => '/',
                        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ));
                    $next = ' Please sign in with your email and password.';
                    if (email_confirmation_used()) {
                        $next = email_confirmation_send(getClient($clientEmail))
                            ? ' We sent a link to ' . htmlspecialchars($clientEmail) . '. Open it to confirm your address, then sign in.'
                            : ' The email to confirm your address could not be sent. Sign in and ask for it again when you comment.';
                    }
                    $_SESSION['message'] = '<p>Thanks for registering, ' . htmlspecialchars($clientDisplayName) . '.' . $next . '</p>';
                    cp_redirect(cp_url(LOGIN_PAGE . ($popup ? '&popup=1' : '')));
                    exit;
                } else {
                    $_SESSION['message'] = '<p class="error">Sorry, ' . htmlspecialchars($clientDisplayName) . ', but the registration failed. Please try again.</p>';
                    include '../view/registration.php';
                    exit;
                }
            } catch (\Throwable $th) {
                error_log('CommentsPress registration: ' . $th->getMessage());
                $_SESSION['message'] = '<p class="error">Sorry, the registration failed. Please try again.</p>';
                include '../view/registration.php';
                exit;
            }
        }
        break;
    case 'login':
        if ($popup && isset($_SESSION['loggedin'])) {
            finish_popup($_SESSION['clientData']);
        }
        include '../view/login.php';
        break;

    case 'login_user':
        $clientEmail = filter_input(INPUT_POST, 'clientEmail', FILTER_SANITIZE_EMAIL);
        $clientPassword = (string) filter_input(INPUT_POST, 'clientPassword');

        // validate
        $clientEmail = checkEmail($clientEmail);
        // Run basic checks, return if errors
        if (empty($clientEmail) || $clientPassword === '') {
            $_SESSION['message'] = '<p class="error">Please provide a valid email address and password.</p>';
            include '../view/login.php';
            exit;
        }
        // A valid password exists, proceed with the login process
        $attempts = cache_store();
        $ip = visitor_address();
        $wait = login_attempt($attempts, $clientEmail, $ip);
        if ($wait > 0) {
            http_response_code(429);
            header('Retry-After: ' . $wait);
            $_SESSION['message'] = '<p class="error">' . login_wait_message($wait) . '</p>';
            include '../view/login.php';
            exit;
        }
        // Query the client data based on the email address
        $clientData = getClient($clientEmail);
        // Compare the password just submitted against
        // the hashed password for the matching client
        $hashCheck = $clientData && passwordMatches($clientPassword, $clientData['password']);
        // If the hashes don't match create an error
        // and return to the login view
        if (!$hashCheck) {
            $_SESSION['message'] = '<p class="error">That email and password do not match an account.</p>';
            include '../view/login.php';
            exit;
        }

        // A valid user exists, log them in
        login_succeeded($attempts, $clientEmail, $ip);
        if ($popup) {
            finish_popup($clientData);
        }
        startUserSession($clientData);
        cp_redirect(account_home());
        exit;
    case 'forgotPassword':
    case 'sendReset':
        if (!password_reset_available()) {
            $_SESSION['message'] = '<p class="error">This site cannot send password emails. Ask its owner for help.</p>';
            cp_redirect(cp_url(LOGIN_PAGE));
            exit;
        }
        if ($action === 'forgotPassword') {
            include '../view/password-reset.php';
            exit;
        }
        $clientEmail = checkEmail(filter_input(INPUT_POST, 'clientEmail', FILTER_SANITIZE_EMAIL));
        if (empty($clientEmail)) {
            $_SESSION['message'] = '<p class="error">Please provide a valid email address.</p>';
            include '../view/password-reset.php';
            exit;
        }
        if (!password_reset_allowed(cache_store(), $clientEmail, visitor_address())) {
            http_response_code(429);
            $_SESSION['message'] = '<p class="error">Too many requests. Try again in an hour.</p>';
            include '../view/password-reset.php';
            exit;
        }
        $clientData = getClient($clientEmail);
        if ($clientData && !accountBlocked($clientData) && !sendEmail('Reset your password', $clientData['email'], password_reset_message($clientData, password_reset_site()))) {
            error_log('CommentsPress: a password reset email was not sent.');
        }
        // The same answer either way, so this page does not tell who has an account.
        $_SESSION['message'] = '<p class="notice">If ' . htmlspecialchars($clientEmail) . ' has an account, an email with a link is on its way. The link works for an hour.</p>';
        cp_redirect(cp_url(LOGIN_PAGE));
        exit;
    case 'resetPassword':
    case 'setPassword':
        $resetToken = (string) filter_input($action === 'setPassword' ? INPUT_POST : INPUT_GET, 'token');
        $clientData = password_reset_client($resetToken);
        if (!$clientData) {
            $_SESSION['message'] = '<p class="error">This link has expired or was already used. Ask for a new one.</p>';
            cp_redirect(cp_url('accounts/?action=forgotPassword'));
            exit;
        }
        if ($action === 'setPassword') {
            $clientPassword = (string) filter_input(INPUT_POST, 'clientPassword');
            if (checkPassword($clientPassword)) {
                updatePassword(password_hash($clientPassword, PASSWORD_DEFAULT), $clientData['id']);
                setEmailConfirmed($clientData['id']); // the link came by email
                login_forget(cache_store(), $clientData['email'], visitor_address());
                $_SESSION['message'] = '<p class="notice">Your password is changed. Sign in with the new one.</p>';
                cp_redirect(cp_url(LOGIN_PAGE));
                exit;
            }
            $_SESSION['message'] = '<p class="error">The password needs 8 characters with an upper-case letter, a lower-case letter, a number and a symbol.</p>';
        }
        include '../view/password-reset.php';
        exit;
    case 'confirmEmail':
    case 'setEmailConfirmed':
        $confirmToken = (string) filter_input($action === 'setEmailConfirmed' ? INPUT_POST : INPUT_GET, 'token');
        $clientData = email_confirmation_client($confirmToken);
        if (!$clientData) {
            $_SESSION['message'] = '<p class="error">This link has expired. Sign in where you wanted to comment and ask for a new one.</p>';
            cp_redirect(cp_url(LOGIN_PAGE));
            exit;
        }
        // Mail scanners open links, so opening it is not enough.
        if ($action === 'confirmEmail') {
            include '../view/confirm-email.php';
            exit;
        }
        setEmailConfirmed($clientData['id']);
        $_SESSION['message'] = '<p class="notice">Your email address is confirmed. Go back to the page you were on to comment.</p>';
        cp_redirect(cp_url(LOGIN_PAGE));
        exit;
    case 'updateClient':
        if (!IsLoggedInAndHasAccess()) {
            cp_redirect(cp_url(LOGIN_PAGE));
            exit;
        }
        if (DEMO) {
            $_SESSION['message'] = '<p class="error">Accounts cannot be changed on the demo.</p>';
            include_once '../view/client-update.php';
            exit;
        }
        // only allow display name update
        $clientDisplayName = trim((string) filter_input(INPUT_POST, 'clientDisplayName'));
        $clientId = $_SESSION['clientData']['id'];

        if (empty($clientDisplayName)) {
            $_SESSION['message'] = '<p class="error">Please provide a display name.</p>';
            include '../view/client-update.php';
            exit;
        }

        $updateResult = updateClient(
            $clientDisplayName,
            $clientId
        );

        // MySQL counts no changed row when the name is the same as before.
        if ($updateResult !== false) {
            $message = '<p class="notice">Your name is now ' . htmlspecialchars($clientDisplayName) . '.</p>';
            $_SESSION['message'] = $message;
            $clientEmail = isset($_SESSION['clientData']['email']) ? $_SESSION['clientData']['email'] : '';
            $clientData = $clientEmail ? getClient($clientEmail) : $_SESSION['clientData'];
            if ($clientData && isset($clientData['password'])) {
                array_pop($clientData);
            }
            // Store the array into the session
            $_SESSION['clientData'] = $clientData;
            cp_redirect(cp_url('accounts/?action=modClient'));
            exit;
        } else {
            $message = '<p class="error">Your name was not changed.</p>';
            $_SESSION['message'] = $message;
            include '../view/client-update.php';
            exit;
        }
        break;
    case 'updatePassword':
        if (!IsLoggedInAndHasAccess()) {
            cp_redirect(cp_url(LOGIN_PAGE));
            exit;
        }
        if (DEMO) {
            $_SESSION['message'] = '<p class="error">Accounts cannot be changed on the demo.</p>';
            include_once '../view/client-update.php';
            exit;
        }
        $clientPassword = (string) filter_input(INPUT_POST, 'clientPassword');

        // An account made through a sign-in provider has no password its owner knows.
        if (empty($_SESSION['viaSso'])) {
            $attempts = cache_store();
            $ip = visitor_address();
            $clientEmail = $_SESSION['clientData']['email'];
            $stored = getClient($clientEmail);
            $wait = login_attempt($attempts, $clientEmail, $ip);
            if ($wait > 0 || !passwordMatches((string) filter_input(INPUT_POST, 'currentPassword'), $stored['password'])) {
                $_SESSION['message'] = $wait > 0
                    ? '<p class="error">' . login_wait_message($wait) . '</p>'
                    : '<p class="error">Your current password is not right. The password was not changed.</p>';
                include '../view/client-update.php';
                exit;
            }
            login_succeeded($attempts, $clientEmail, $ip);
        }

        // validate
        $checkPassword = checkPassword($clientPassword);
        $clientId = $_SESSION['clientData']['id'];
        if (empty($checkPassword)) {
            $_SESSION['message'] = '<p class="error">Fill in every field. The password needs 8 characters with an upper-case letter, a lower-case letter, a number and a symbol.</p>';
            include '../view/client-update.php';
            exit;
        }

        $hashedPassword = password_hash($clientPassword, PASSWORD_DEFAULT);

        $updateResult = updatePassword(
            $hashedPassword,
            $clientId
        );

        if ($updateResult) {
            // Other devices are signed out by the new password; this one stays.
            startUserSession(getClient($_SESSION['clientData']['email']), !empty($_SESSION['viaSso']));
            $message = "<p class='notice'>Your password is changed.</p>";
            $_SESSION['message'] = $message;
            cp_redirect(cp_url('accounts/?action=modClient'));
            exit;
        } else {
            $_SESSION['message'] = '<p class="error">Your password was not changed. Try again.</p>';
            include '../view/client-update.php';
            exit;
        }
        break;
    default:
        if (!isset($_SESSION['loggedin'])) {
            cp_redirect(cp_url(LOGIN_PAGE));
            exit;
        }
        if ($action !== 'modClient' && account_home() !== cp_url('accounts/')) {
            cp_redirect(account_home());
            exit;
        }
        include '../view/client-update.php';
}
