<?php

/**
 * account controller
 */
// Create or access a Session 
define('APP_INIT', true);
session_start(array('cookie_httponly' => true, 'cookie_samesite' => 'Lax'));
$GLOBALS['root'] = "../";
require_once __DIR__ . '/../library/paths.php';
if (!file_exists(__DIR__ . '/../config/db.php')) {
    header('Location: ' . cp_url('install/'));
    exit;
}
$action = filter_input(INPUT_POST, 'action');
if ($action == NULL) {
    $action = filter_input(INPUT_GET, 'action');
}
// Get the database connection file
require_once '../config/connections.php';
require_once '../library/functions.php';
require_once '../library/rate_limit.php';
// Get the acme model for use as needed
require_once '../model/form-model.php';
require_once '../model/accounts-model.php';
require_once '../model/pages-model.php';
require_once '../model/reviews-model.php';
require_once '../model/configuration-model.php';
require_once '../model/clients-model.php';
require_once '../library/sso.php';

refreshUserSession();

$directoryURI = $_SERVER['REQUEST_URI'];

$adminActions = array('moderate', 'testEmail', 'updateConfig', 'moderateComment', 'deleteUpdatePage', 'updateConfigData', 'addPage', 'addConfigData', 'contactForms', 'managePages');
if (in_array($action, $adminActions) && IsLoggedInAndHasAccess(2)) {
    header('Location: ' . cp_url('admin/?action=') . $action);
    exit;
}

if ($action === 'oauth_start') {
    $provider = strtolower(filter_input(INPUT_GET, 'provider', FILTER_SANITIZE_SPECIAL_CHARS));
    if (!sso_provider_exists($provider)) {
        $_SESSION['message'] = '<p class="error">Invalid provider.</p>';
        header('Location: ' . cp_url('accounts/?action=login'));
        exit;
    }
    // Optional per-client SSO: a client slug resolves that tenant's credentials.
    $clientSlug = filter_input(INPUT_GET, 'client', FILTER_SANITIZE_SPECIAL_CHARS);
    $ssoClient = ($clientSlug && function_exists('getClientBySlug')) ? getClientBySlug($clientSlug) : null;
    $popup = filter_input(INPUT_GET, 'mode', FILTER_SANITIZE_SPECIAL_CHARS) === 'popup';

    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state'] = $state;
    $_SESSION['oauth_provider'] = $provider;
    $_SESSION['oauth_client_slug'] = $clientSlug ?: '';
    $_SESSION['oauth_mode'] = $popup ? 'popup' : 'redirect';
    $url = ssoAuthUrl($provider, $state, null, $ssoClient);
    if ($url === '') {
        $_SESSION['message'] = '<p class="error">SSO is not configured for this provider.</p>';
        header('Location: ' . cp_url('accounts/?action=login'));
        exit;
    }
    header('Location: ' . $url);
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
        header('Location: ' . cp_url('accounts/?action=login'));
        exit;
    };

    if (!sso_provider_exists($provider) || $state === null || $state === '' || $code === null || $code === '') {
        $ssoFail('Invalid OAuth callback.');
    }
    if (!isset($_SESSION['oauth_state']) || $_SESSION['oauth_state'] !== $state) {
        $ssoFail('Invalid state. Please try again.');
    }
    unset($_SESSION['oauth_state'], $_SESSION['oauth_provider'], $_SESSION['oauth_mode'], $_SESSION['oauth_client_slug']);
    $tokenResult = ssoExchangeCodeForToken($provider, $code, $state, null, $ssoClient);
    if (!is_array($tokenResult) || !isset($tokenResult['access_token'])) {
        $ssoFail(isset($tokenResult['error']) ? $tokenResult['error'] : 'Token exchange failed');
    }
    $userInfo = ssoGetUserInfo($provider, $tokenResult['access_token'], null, $ssoClient, $tokenResult['id_token']);
    if (!$userInfo || empty($userInfo['email'])) {
        $ssoFail('The provider did not give a verified email address.');
    }
    $clientData = findOrCreateUserByEmail(
        $userInfo['email'],
        $userInfo['name'],
        isset($userInfo['picture']) ? $userInfo['picture'] : null
    );
    if (!$clientData) {
        $ssoFail('Could not create or find your account.');
    }
    if ($mode === 'popup') {
        // Hand a bearer token back to the opening window/iframe (see M7 embeds).
        $token = getJwtToken($clientData);
        echo ssoPopupResponseHtml(array('type' => 'cp-sso', 'ok' => true, 'token' => $token, 'user' => $clientData));
        exit;
    }
    startUserSession(getClient($clientData['email']), true);
    header('Location: ' . cp_url('accounts/'));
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
        header('Location: ' . cp_url());
        break;
    case 'register_user':
        // echo 'You are in the register case statement.';
    $clientDisplayName = trim((string) filter_input(INPUT_POST, 'clientDisplayName'));
        $clientEmail = filter_input(INPUT_POST, 'clientEmail', FILTER_SANITIZE_EMAIL);
    $clientPassword = (string) filter_input(INPUT_POST, 'clientPassword');

        // validate
        $clientEmail = checkEmail($clientEmail);
        $checkPassword = checkPassword($clientPassword);

        $existingEmail = checkExistingEmail($clientEmail);

        // Check for existing email address in the table
        if ($existingEmail) {
            $_SESSION['message'] = '<p class="notice">That email address already exists. Do you want to login instead?</p>';
            include '../view/login.php';
            exit;
        }
        if (empty($clientDisplayName) || empty($clientEmail) || empty($checkPassword)) {
            $_SESSION['message'] = '<p class="error">Please provide information for all empty form fields.</p>';
            include '../view/registration.php';
            exit;
        } else {
            try {
                // Hash the checked password
                $hashedPassword = password_hash($clientPassword, PASSWORD_DEFAULT);

                // Send the data to the model
                $regOutcome = regClient($clientEmail, $clientDisplayName, $hashedPassword);
                if ($regOutcome === 1) {
                    setcookie('displayName', $clientDisplayName, strtotime('+1 year'), '/');
                    $_SESSION['message'] = '<p>Thanks for registering, ' . htmlspecialchars($clientDisplayName) . '. Please sign in with your email and password.</p>';
                    header('Location: ' . cp_url('accounts/?action=login'));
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
    case 'confirmEmail':
        include '../view/confirmEmail.php';
        break;
    case 'resetPassword':
        include '../view/changePassword.php';
        break;
    case 'forgotPassword':
        include '../view/forgotPassword.php';
        break;
    case 'login':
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
        $attempts = rate_limit_default_store();
        $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        $wait = login_wait($attempts, $clientEmail, $ip);
        if ($wait > 0) {
            http_response_code(429);
            header('Retry-After: ' . $wait);
            $_SESSION['message'] = '<p class="error">Too many wrong passwords. Try again in ' . (int) ceil($wait / 60) . ' minutes.</p>';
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
            login_failed($attempts, $clientEmail, $ip);
            $_SESSION['message'] = '<p class="error">Please check your password and try again.</p>';
            include '../view/login.php';
            exit;
        }

        // A valid user exists, log them in
        login_succeeded($attempts, $clientEmail, $ip);
        startUserSession($clientData);
        // Send them to the admin view
        include '../view/admin.php';

        break;
    case 'modClient':
        $clientId = $_SESSION['clientData']['id'];
        include '../view/client-update.php';
        break;
    case 'updateClient':
        if (!IsLoggedInAndHasAccess()) {
            include '../view/client-update.php';
            exit();
        }
        // only allow display name update
    $clientDisplayName = trim((string) filter_input(INPUT_POST, 'clientDisplayName'));
        // $clientLastname = filter_input(INPUT_POST, 'clientLastname', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        // $clientEmail = filter_input(INPUT_POST, 'clientEmail', FILTER_SANITIZE_EMAIL);
        // $clientPassword = (string) filter_input(INPUT_POST, 'clientPassword');

        // validate
        // $clientEmail = checkEmail($clientEmail);
        // $checkPassword = checkPassword($clientPassword);

        // $existingEmail = checkExistingEmail($clientEmail);

    // $clientId = filter_input(INPUT_POST, 'clientId', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $clientId = $_SESSION['clientData']['id'];

        // exit();
    if (empty($clientDisplayName)) {
            $_SESSION['message'] = '<p class="error">Please provide a display name.</p>';
            include '../view/client-update.php';
            exit;
        }

        $updateResult = updateClient(
            $clientDisplayName,
            $clientId
        );

        if ($updateResult) {
            $message = '<p class="notice">' . htmlspecialchars($clientDisplayName) . ', your update was successful.</p>';
            $_SESSION['message'] = $message;
            $clientEmail = isset($_SESSION['clientData']['email']) ? $_SESSION['clientData']['email'] : '';
            $clientData = $clientEmail ? getClient($clientEmail) : $_SESSION['clientData'];
            if ($clientData && isset($clientData['password'])) {
                array_pop($clientData);
            }
            // Store the array into the session
            $_SESSION['clientData'] = $clientData;
            header('Location: ' . cp_url('accounts/'));
            exit;
        } else {
            $message = '<p class="notice">Error. ' . htmlspecialchars($clientDisplayName) . ' was not updated.</p>';
            $_SESSION['message'] = $message;
            include '../view/client-update.php';
            exit;
        }
        break;
    case 'updatePassword':
        if (!IsLoggedInAndHasAccess()) {
            include '../view/client-update.php';
            exit();
        }
        $clientPassword = (string) filter_input(INPUT_POST, 'clientPassword');

        // An account made through a sign-in provider has no password its owner knows.
        if (empty($_SESSION['viaSso'])) {
            $attempts = rate_limit_default_store();
            $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
            $clientEmail = $_SESSION['clientData']['email'];
            $stored = getClient($clientEmail);
            $wait = login_wait($attempts, $clientEmail, $ip);
            if ($wait > 0 || !passwordMatches((string) filter_input(INPUT_POST, 'currentPassword'), $stored['password'])) {
                if ($wait === 0) {
                    login_failed($attempts, $clientEmail, $ip);
                }
                $_SESSION['message'] = $wait > 0
                    ? '<p class="error">Too many wrong passwords. Try again in ' . (int) ceil($wait / 60) . ' minutes.</p>'
                    : '<p class="error">Your current password is not right. The password was not changed.</p>';
                include '../view/client-update.php';
                exit;
            }
        }

        // validate
        $checkPassword = checkPassword($clientPassword);
        $clientId = $_SESSION['clientData']['id'];
        if (empty($checkPassword)) {
            $_SESSION['message'] = '<p class="error">Please provide information for all empty form fields.</p>';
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
            $message = "<p class='notice'>Your password update was successful.</p>";
            $_SESSION['message'] = $message;
            header('Location: ' . cp_url('accounts/'));
            exit;
        } else {
            $message = "<p class='notice'>Error. Password was not updated.</p>";
            include '../view/client-update.php';
            exit;
        }
        break;
    default:
        include '../view/admin.php';
        // include '../view/404.php';
}
