<?php
/**
 * SSO (Facebook + Google) OAuth2 helpers. Config can be passed for testing (mock).
 */
if (!defined('APP_INIT')) {
    require_once __DIR__ . '/defaultRouting.php';
}

/**
 * Get SSO config for a provider from DB or from passed array.
 * @param string $provider 'facebook' or 'google'
 * @param array|null $overrides Optional config array for testing
 * @return array
 */
function ssoGetConfig($provider, $overrides = null)
{
    if (is_array($overrides)) {
        return $overrides;
    }
    $prefix = $provider === 'facebook' ? 'sso_facebook' : 'sso_google';
    $keys = $provider === 'facebook'
        ? array('app_id', 'app_secret', 'redirect_uri', 'scopes')
        : array('client_id', 'client_secret', 'redirect_uri', 'scopes');
    $out = array();
    foreach ($keys as $k) {
        $name = $prefix . '_' . $k;
        if (!function_exists('getConfigData')) {
            return array();
        }
        $row = getConfigData($name);
        $out[$k] = ($row && isset($row['data'])) ? $row['data'] : '';
    }
    return $out;
}

/**
 * Build Facebook OAuth authorization URL.
 * @param string $state CSRF state
 * @param array|null $config Optional config for testing
 * @return string
 */
function ssoFacebookAuthUrl($state, $config = null)
{
    $c = $config !== null ? $config : ssoGetConfig('facebook');
    if (empty($c['app_id']) || empty($c['redirect_uri'])) {
        return '';
    }
    $scopes = isset($c['scopes']) && $c['scopes'] !== '' ? $c['scopes'] : 'email,public_profile';
    $params = array(
        'client_id' => $c['app_id'],
        'redirect_uri' => $c['redirect_uri'],
        'state' => $state,
        'scope' => $scopes,
        'response_type' => 'code',
    );
    return 'https://www.facebook.com/v12.0/dialog/oauth?' . http_build_query($params);
}

/**
 * Build Google OAuth authorization URL.
 * @param string $state CSRF state
 * @param array|null $config Optional config for testing
 * @return string
 */
function ssoGoogleAuthUrl($state, $config = null)
{
    $c = $config !== null ? $config : ssoGetConfig('google');
    if (empty($c['client_id']) || empty($c['redirect_uri'])) {
        return '';
    }
    $scopes = isset($c['scopes']) && $c['scopes'] !== '' ? $c['scopes'] : 'openid email profile';
    $params = array(
        'client_id' => $c['client_id'],
        'redirect_uri' => $c['redirect_uri'],
        'state' => $state,
        'scope' => $scopes,
        'response_type' => 'code',
        'access_type' => 'offline',
        'prompt' => 'consent',
    );
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
}

/**
 * Exchange authorization code for access token.
 * @param string $provider 'facebook' or 'google'
 * @param string $code Authorization code from callback
 * @param string $state Must match session state
 * @param array|null $config Optional config for testing
 * @return array|false ['access_token' => ..., 'error' => ...] or false on failure
 */
function ssoExchangeCodeForToken($provider, $code, $state, $config = null)
{
    $c = $config !== null ? $config : ssoGetConfig($provider);
    if ($provider === 'facebook') {
        if (empty($c['app_id']) || empty($c['app_secret']) || empty($c['redirect_uri'])) {
            return array('error' => 'Facebook SSO not configured');
        }
        $url = 'https://graph.facebook.com/v12.0/oauth/access_token?'
            . http_build_query(array(
                'client_id' => $c['app_id'],
                'client_secret' => $c['app_secret'],
                'redirect_uri' => $c['redirect_uri'],
                'code' => $code,
            ));
    } else {
        if (empty($c['client_id']) || empty($c['client_secret']) || empty($c['redirect_uri'])) {
            return array('error' => 'Google SSO not configured');
        }
        $url = 'https://oauth2.googleapis.com/token';
        $post = array(
            'client_id' => $c['client_id'],
            'client_secret' => $c['client_secret'],
            'redirect_uri' => $c['redirect_uri'],
            'code' => $code,
            'grant_type' => 'authorization_code',
        );
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if ($provider === 'google') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/x-www-form-urlencoded'));
    }
    $response = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($err) {
        return array('error' => $err);
    }
    $data = json_decode($response, true);
    if (!$data) {
        return array('error' => 'Invalid token response');
    }
    if (isset($data['error'])) {
        return array('error' => isset($data['error_description']) ? $data['error_description'] : $data['error']);
    }
    $accessToken = isset($data['access_token']) ? $data['access_token'] : '';
    if ($accessToken === '') {
        return array('error' => 'No access token');
    }
    return array('access_token' => $accessToken);
}

/**
 * Get user info from provider using access token.
 * @param string $provider 'facebook' or 'google'
 * @param string $accessToken
 * @param array|null $config Optional config for testing
 * @return array|false ['email' => ..., 'name' => ..., 'picture' => ...] or false
 */
function ssoGetUserInfo($provider, $accessToken, $config = null)
{
    if ($provider === 'facebook') {
        $url = 'https://graph.facebook.com/me?fields=id,email,name,picture&access_token=' . urlencode($accessToken);
    } else {
        $url = 'https://www.googleapis.com/oauth2/v2/userinfo?access_token=' . urlencode($accessToken);
    }
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    curl_close($ch);
    $data = json_decode($response, true);
    if (!$data || (isset($data['error']) && $data['error'])) {
        return false;
    }
    $email = isset($data['email']) ? trim($data['email']) : '';
    $name = isset($data['name']) ? trim($data['name']) : (isset($data['given_name']) ? trim($data['given_name']) : 'User');
    $picture = '';
    if (isset($data['picture'])) {
        if (is_string($data['picture'])) {
            $picture = $data['picture'];
        } elseif (isset($data['picture']['data']['url'])) {
            $picture = $data['picture']['data']['url'];
        } elseif (isset($data['picture']['url'])) {
            $picture = $data['picture']['url'];
        }
    }
    return array('email' => $email, 'name' => $name, 'picture' => $picture);
}
