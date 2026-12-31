<?php
/**
 * SSO OAuth2 / OIDC driver (provider-agnostic).
 *
 * Providers are described in library/sso_providers.php; this file implements the
 * generic authorize-URL / token-exchange / userinfo flow that works for any of
 * them. Google and Facebook keep dedicated wrapper functions for backward
 * compatibility. Configuration is resolved per client (falling back to the
 * global configuration table), so each tenant can have its own credentials.
 *
 * Config can be passed explicitly (for testing / mocking).
 */
if (!defined('APP_INIT')) {
    require_once __DIR__ . '/defaultRouting.php';
}
require_once __DIR__ . '/sso_providers.php';

if (!function_exists('ssoConfigValue')) {
    /**
     * Read a stored SSO config value. When a client is supplied and the
     * multi-client layer is present, per-client settings win over the global
     * configuration table (clientSetting already implements that fallback).
     */
    function ssoConfigValue($name, $client = null)
    {
        if ($client !== null && function_exists('clientSetting')) {
            return (string) clientSetting($client, $name, '');
        }
        if (function_exists('getConfigData')) {
            $row = getConfigData($name);
            return ($row && isset($row['data'])) ? $row['data'] : '';
        }
        return '';
    }
}

if (!function_exists('ssoStoredKeys')) {
    /** The stored config key names for a provider (provider-specific). */
    function ssoStoredKeys($provider)
    {
        $def = sso_provider_def($provider);
        if ($def === null) {
            return array();
        }
        $keys = array_values($def['configKeys']); // e.g. app_id/app_secret or client_id/client_secret
        $keys[] = 'redirect_uri';
        $keys[] = 'scopes';
        if ($provider === 'generic') {
            $keys[] = 'auth_url';
            $keys[] = 'token_url';
            $keys[] = 'userinfo_url';
        }
        return $keys;
    }
}

if (!function_exists('isSsoCredential')) {
    /** Whether a setting is the ID or secret of a provider, which is entered once and not shown again. */
    function isSsoCredential($name)
    {
        foreach (sso_providers() as $provider => $def) {
            foreach ($def['configKeys'] as $storedKey) {
                if ($name === 'sso_' . $provider . '_' . $storedKey) {
                    return true;
                }
            }
        }
        return false;
    }
}

if (!function_exists('ssoIdEnding')) {
    /** The last four characters that tell one client ID from another. Every Google ID ends with the same domain. */
    function ssoIdEnding($clientId)
    {
        $id = preg_replace('/\.apps\.googleusercontent\.com$/', '', (string) $clientId);
        return strlen($id) >= 12 ? substr($id, -4) : '';
    }
}

if (!function_exists('ssoRedirectIsHere')) {
    /**
     * Whether the provider sends people back to the host they are on now. The
     * sign-in is kept in that host's session, and a popup can only answer a
     * page on its own host.
     */
    function ssoRedirectIsHere($redirectUri)
    {
        $to = parse_url((string) $redirectUri);
        $host = isset($to['host']) ? $to['host'] . (isset($to['port']) ? ':' . $to['port'] : '') : '';
        return isset($_SERVER['HTTP_HOST']) && strcasecmp($host, $_SERVER['HTTP_HOST']) === 0;
    }
}

if (!function_exists('ssoGetConfig')) {
    /**
     * Get raw (provider-specific) SSO config for a provider from storage, or
     * return $overrides as-is when provided (testing). Facebook returns app_id/
     * app_secret; other providers use client_id/client_secret.
     *
     * @param string     $provider
     * @param array|null $overrides
     * @param array|null $client    resolved client row for per-client config
     * @return array
     */
    function ssoGetConfig($provider, $overrides = null, $client = null)
    {
        if (is_array($overrides)) {
            return $overrides;
        }
        $out = array();
        foreach (ssoStoredKeys($provider) as $storedKey) {
            $out[$storedKey] = ssoConfigValue('sso_' . $provider . '_' . $storedKey, $client);
        }
        return $out;
    }
}

if (!function_exists('ssoNormalizeConfig')) {
    /**
     * Normalize a raw/provider-specific config into a common shape:
     * client_id, client_secret, redirect_uri, scopes, auth_url, token_url,
     * userinfo_url. Endpoints come from the provider definition, or from config
     * for the generic provider.
     */
    function ssoNormalizeConfig($provider, array $raw)
    {
        $def = sso_provider_def($provider);
        if ($def === null) {
            return array('client_id' => '', 'client_secret' => '', 'redirect_uri' => '', 'scopes' => '', 'auth_url' => '', 'token_url' => '', 'userinfo_url' => '');
        }
        $idKey = $def['configKeys']['client_id'];
        $secretKey = $def['configKeys']['client_secret'];
        $scopes = isset($raw['scopes']) && $raw['scopes'] !== '' ? $raw['scopes'] : $def['defaultScopes'];
        $url = function ($fixed, $key) use ($raw) {
            if ($fixed !== null) {
                return $fixed;
            }
            return isset($raw[$key]) ? $raw[$key] : '';
        };
        return array(
            'client_id'     => isset($raw[$idKey]) ? $raw[$idKey] : '',
            'client_secret' => isset($raw[$secretKey]) ? $raw[$secretKey] : '',
            'redirect_uri'  => isset($raw['redirect_uri']) ? $raw['redirect_uri'] : '',
            'scopes'        => $scopes,
            'auth_url'      => $url($def['authUrl'], 'auth_url'),
            'token_url'     => $url($def['tokenUrl'], 'token_url'),
            'userinfo_url'  => $url($def['userInfoUrl'], 'userinfo_url'),
        );
    }
}

if (!function_exists('ssoAuthUrl')) {
    /**
     * Build the authorization-request URL for any provider. Returns '' when the
     * provider is unknown or the minimum config (client_id, redirect_uri, and an
     * auth endpoint) is missing.
     *
     * @param string     $provider
     * @param string     $state
     * @param array|null $config   raw config; when null, resolved from storage
     * @param array|null $client   resolved client row
     */
    function ssoAuthUrl($provider, $state, $config = null, $client = null)
    {
        $def = sso_provider_def($provider);
        if ($def === null) {
            return '';
        }
        $raw = $config !== null ? $config : ssoGetConfig($provider, null, $client);
        $c = ssoNormalizeConfig($provider, $raw);
        if ($c['client_id'] === '' || $c['redirect_uri'] === '' || $c['auth_url'] === '') {
            return '';
        }
        $params = array(
            'client_id'     => $c['client_id'],
            'redirect_uri'  => $c['redirect_uri'],
            'state'         => $state,
            'scope'         => $c['scopes'],
            'response_type' => 'code',
        );
        foreach ($def['authExtra'] as $k => $v) {
            $params[$k] = $v;
        }
        return $c['auth_url'] . '?' . http_build_query($params);
    }
}

/** Backward-compatible wrapper. */
if (!function_exists('ssoFacebookAuthUrl')) {
    function ssoFacebookAuthUrl($state, $config = null, $client = null)
    {
        return ssoAuthUrl('facebook', $state, $config, $client);
    }
}
/** Backward-compatible wrapper. */
if (!function_exists('ssoGoogleAuthUrl')) {
    function ssoGoogleAuthUrl($state, $config = null, $client = null)
    {
        return ssoAuthUrl('google', $state, $config, $client);
    }
}

if (!function_exists('ssoEnabledProviders')) {
    /**
     * Provider ids that are configured (client_id + redirect_uri present) for
     * the given client, in registry order. Used to render login buttons.
     *
     * @return string[]
     */
    function ssoEnabledProviders($client = null)
    {
        $enabled = array();
        foreach (array_keys(sso_providers()) as $provider) {
            $c = ssoNormalizeConfig($provider, ssoGetConfig($provider, null, $client));
            if ($c['client_id'] !== '' && $c['redirect_uri'] !== '') {
                $enabled[] = $provider;
            }
        }
        return $enabled;
    }
}

if (!function_exists('ssoExchangeCodeForToken')) {
    /**
     * Exchange an authorization code for an access token (any provider).
     *
     * @return array ['access_token'=>...] or ['error'=>...], with 'unreachable'
     *               when this server could not connect to the provider
     */
    function ssoExchangeCodeForToken($provider, $code, $state, $config = null, $client = null)
    {
        $def = sso_provider_def($provider);
        if ($def === null) {
            return array('error' => 'Unknown SSO provider');
        }
        $c = ssoNormalizeConfig($provider, $config !== null ? $config : ssoGetConfig($provider, null, $client));
        if ($c['client_id'] === '' || $c['client_secret'] === '' || $c['redirect_uri'] === '' || $c['token_url'] === '') {
            return array('error' => ucfirst($provider) . ' SSO not configured');
        }
        $fields = array(
            'client_id'     => $c['client_id'],
            'client_secret' => $c['client_secret'],
            'redirect_uri'  => $c['redirect_uri'],
            'code'          => $code,
            'grant_type'    => 'authorization_code',
        );

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        // GitHub/most token endpoints reply with form-encoding unless we ask for JSON.
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Accept: application/json'));
        curl_setopt($ch, CURLOPT_USERAGENT, 'CommentsPress');
        if ($def['tokenMethod'] === 'GET') {
            curl_setopt($ch, CURLOPT_URL, $c['token_url'] . '?' . http_build_query($fields));
        } else {
            curl_setopt($ch, CURLOPT_URL, $c['token_url']);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
        $response = curl_exec($ch);
        $err = curl_error($ch);
        if ($err) {
            return array('error' => $err, 'unreachable' => true);
        }
        $data = json_decode($response, true);
        if (!is_array($data)) {
            // Some providers return querystring-encoded bodies.
            parse_str((string) $response, $data);
        }
        if (!$data) {
            return array('error' => 'Invalid token response');
        }
        if (isset($data['error'])) {
            // Facebook sends an object here, the others a code and a description.
            $error = isset($data['error']['message']) ? $data['error']['message'] : $data['error'];
            return array('error' => isset($data['error_description']) ? $data['error_description'] : $error);
        }
        $accessToken = isset($data['access_token']) ? $data['access_token'] : '';
        if ($accessToken === '') {
            return array('error' => 'No access token');
        }
        return array(
            'access_token' => $accessToken,
            'id_token'     => isset($data['id_token']) ? (string) $data['id_token'] : '',
        );
    }
}

if (!function_exists('ssoConnectionError')) {
    /**
     * Why this server cannot connect to a provider, empty when it can. Some
     * hosts block outgoing connections, and then nobody can sign in with one.
     * Any answer counts, as these addresses refuse a request without a sign-in.
     */
    function ssoConnectionError($provider)
    {
        $c = ssoNormalizeConfig($provider, ssoGetConfig($provider));
        foreach (array($c['token_url'], $c['userinfo_url']) as $url) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_NOBODY, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            curl_setopt($ch, CURLOPT_USERAGENT, 'CommentsPress');
            curl_exec($ch);
            if (curl_errno($ch)) {
                return curl_error($ch) ?: 'No connection.';
            }
        }
        return '';
    }
}

if (!function_exists('ssoIdTokenClaims')) {
    /**
     * Claims of an ID token. The signature is not checked: the token comes
     * straight from the provider's token endpoint over TLS, which OpenID
     * Connect accepts as proof of who issued it. Never pass one that came from
     * the browser.
     *
     * @return array empty when the token cannot be read
     */
    function ssoIdTokenClaims($idToken)
    {
        $parts = explode('.', (string) $idToken);
        if (count($parts) !== 3) {
            return array();
        }
        $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);
        return is_array($claims) ? $claims : array();
    }
}

if (!function_exists('ssoGetJson')) {
    /** @return array|null the decoded answer, null when it is not JSON */
    function ssoGetJson($url, array $headers)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_USERAGENT, 'CommentsPress');
        $response = curl_exec($ch);
        $data = json_decode((string) $response, true);
        return is_array($data) ? $data : null;
    }
}

if (!function_exists('ssoMainEmail')) {
    /** The main address in a provider's list, empty when it is not verified. */
    function ssoMainEmail($list)
    {
        foreach (is_array($list) ? $list : array() as $entry) {
            if (is_array($entry) && !empty($entry['primary']) && !empty($entry['verified']) && isset($entry['email'])) {
                return (string) $entry['email'];
            }
        }
        return '';
    }
}

if (!function_exists('ssoGetUserInfo')) {
    /**
     * Fetch normalized user info (email, name, picture) for any provider. The
     * email is empty when the provider does not vouch for it.
     *
     * @param string $idToken from ssoExchangeCodeForToken()
     * @return array|false
     */
    function ssoGetUserInfo($provider, $accessToken, $config = null, $client = null, $idToken = '')
    {
        $def = sso_provider_def($provider);
        if ($def === null) {
            return false;
        }
        $c = ssoNormalizeConfig($provider, $config !== null ? $config : ssoGetConfig($provider, null, $client));
        $url = $c['userinfo_url'];
        if ($url === '') {
            return false;
        }
        $headers = array('Accept: application/json');
        if ($def['userInfoAuth'] === 'header') {
            $headers[] = 'Authorization: Bearer ' . $accessToken;
        } else {
            $url .= (strpos($url, '?') !== false ? '&' : '?') . 'access_token=' . urlencode($accessToken);
        }
        $data = ssoGetJson($url, $headers);
        if ($data === null || (isset($data['error']) && $data['error'])) {
            return false;
        }
        if (isset($def['emailsUrl'])) {
            $data['email'] = ssoMainEmail(ssoGetJson($def['emailsUrl'], $headers));
        }
        if (isset($def['emailProof'])) {
            $claims = ssoIdTokenClaims($idToken);
            $data['email'] = isset($claims['email']) ? $claims['email'] : '';
            $data[$def['emailProof']] = isset($claims[$def['emailProof']]) ? $claims[$def['emailProof']] : false;
        }
        return array(
            'email'   => sso_email_trusted($def, $data) ? sso_extract_field($data, $def['fields']['email']) : '',
            'name'    => sso_extract_field($data, $def['fields']['name']) ?: 'User',
            'picture' => sso_extract_field($data, $def['fields']['picture']),
        );
    }
}

if (!function_exists('ssoPopupResponseHtml')) {
    /**
     * HTML for the popup OAuth flow: post the result back to the window that
     * opened the popup, then close. Used by embedded widgets (see M7). The
     * message carries a sign-in token, so it only goes to a page on this site
     * (the embed frame that opened the popup), never to any other opener. With
     * nobody to tell, the window stays open and says how it went.
     *
     * @param array  $payload      e.g. ['type'=>'cp-sso','token'=>..., 'user'=>...]
     * @return string
     */
    function ssoPopupResponseHtml(array $payload)
    {
        $json = json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP);
        $text = !empty($payload['ok'])
            ? 'The page with the comments did not hear that you signed in. Close this window and try again there.'
            : (isset($payload['error']) ? $payload['error'] : 'The sign-in failed.') . ' You can close this window.';
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Sign in</title></head>'
            . '<body><script>(function(){'
            . 'var msg=' . $json . ',to=window.opener||(window.parent!==window?window.parent:null);'
            . 'if(!to){return;}'
            . 'try{to.postMessage(msg,location.origin);}catch(e){return;}window.close();})();</script>'
            . '<p>' . htmlspecialchars($text) . '</p></body></html>';
    }
}
