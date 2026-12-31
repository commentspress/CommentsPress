<?php
/**
 * SSO provider registry.
 *
 * Each provider is described declaratively so adding a new OAuth2/OIDC provider
 * is (mostly) a matter of configuration rather than code. Google and Facebook
 * are built in; GitHub, Microsoft and a fully generic OIDC provider ship as
 * ready-to-configure definitions.
 *
 * A definition's shape:
 *   label          human name
 *   authUrl        authorization endpoint (null => taken from config 'auth_url')
 *   tokenUrl       token endpoint         (null => config 'token_url')
 *   userInfoUrl    userinfo endpoint      (null => config 'userinfo_url')
 *   tokenMethod    'GET' | 'POST'
 *   userInfoAuth   'query' (?access_token=) | 'header' (Authorization: Bearer)
 *   defaultScopes  scope string used when none configured
 *   authExtra      extra query params on the authorize URL
 *   configKeys     map of common key => stored key
 *                    ('client_id','client_secret' — Facebook stores app_id/app_secret)
 *   emailsUrl      list of the person's addresses, for a provider whose userinfo
 *                    leaves out a private one
 *   fields         userinfo field paths: email/name/picture. A value may be a
 *                    dotted path ('picture.data.url') or an array of candidate
 *                    paths tried in order.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

if (!defined('SSO_OPENID_SCOPES')) {
    define('SSO_OPENID_SCOPES', 'openid email profile');
}

if (!function_exists('sso_providers')) {
    /** @return array<string,array> provider definitions keyed by id */
    function sso_providers()
    {
        return array(
            'google' => array(
                'label'         => 'Google',
                'authUrl'       => 'https://accounts.google.com/o/oauth2/v2/auth',
                'tokenUrl'      => 'https://oauth2.googleapis.com/token',
                'userInfoUrl'   => 'https://www.googleapis.com/oauth2/v2/userinfo',
                'tokenMethod'   => 'POST',
                'userInfoAuth'  => 'query',
                'defaultScopes' => SSO_OPENID_SCOPES,
                'authExtra'     => array('access_type' => 'offline', 'prompt' => 'consent'),
                'configKeys'    => array('client_id' => 'client_id', 'client_secret' => 'client_secret'),
                'fields'        => array('email' => 'email', 'name' => array('name', 'given_name'), 'picture' => 'picture'),
            ),
            'facebook' => array(
                'label'         => 'Facebook',
                'authUrl'       => 'https://www.facebook.com/v12.0/dialog/oauth',
                'tokenUrl'      => 'https://graph.facebook.com/v12.0/oauth/access_token',
                'userInfoUrl'   => 'https://graph.facebook.com/me?fields=id,email,name,picture',
                'tokenMethod'   => 'GET',
                'userInfoAuth'  => 'query',
                'defaultScopes' => 'email,public_profile',
                'authExtra'     => array(),
                // Facebook historically stores app_id / app_secret.
                'configKeys'    => array('client_id' => 'app_id', 'client_secret' => 'app_secret'),
                'fields'        => array('email' => 'email', 'name' => 'name', 'picture' => 'picture.data.url'),
            ),
            'github' => array(
                'label'         => 'GitHub',
                'authUrl'       => 'https://github.com/login/oauth/authorize',
                'tokenUrl'      => 'https://github.com/login/oauth/access_token',
                'userInfoUrl'   => 'https://api.github.com/user',
                'emailsUrl'     => 'https://api.github.com/user/emails',
                'tokenMethod'   => 'POST',
                'userInfoAuth'  => 'header',
                'defaultScopes' => 'read:user user:email',
                'authExtra'     => array(),
                'configKeys'    => array('client_id' => 'client_id', 'client_secret' => 'client_secret'),
                'fields'        => array('email' => 'email', 'name' => array('name', 'login'), 'picture' => 'avatar_url'),
            ),
            'microsoft' => array(
                'label'         => 'Microsoft',
                'authUrl'       => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
                'tokenUrl'      => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
                'userInfoUrl'   => 'https://graph.microsoft.com/oidc/userinfo',
                'tokenMethod'   => 'POST',
                'userInfoAuth'  => 'header',
                'defaultScopes' => SSO_OPENID_SCOPES,
                'authExtra'     => array(),
                'configKeys'    => array('client_id' => 'client_id', 'client_secret' => 'client_secret'),
                'fields'        => array('email' => 'email', 'name' => 'name', 'picture' => 'picture'),
                // Any Azure tenant can put any address on an account, so the
                // email counts only with the ID token's claim that its domain was
                // verified (an optional claim, added in the app registration).
                'emailProof'    => 'xms_edov',
            ),
            'generic' => array(
                'label'         => 'Generic OIDC',
                // endpoints come from config (auth_url/token_url/userinfo_url)
                'authUrl'       => null,
                'tokenUrl'      => null,
                'userInfoUrl'   => null,
                'tokenMethod'   => 'POST',
                'userInfoAuth'  => 'header',
                'defaultScopes' => SSO_OPENID_SCOPES,
                'authExtra'     => array(),
                'configKeys'    => array('client_id' => 'client_id', 'client_secret' => 'client_secret'),
                'fields'        => array('email' => 'email', 'name' => array('name', 'preferred_username'), 'picture' => 'picture'),
            ),
        );
    }
}

if (!function_exists('sso_provider_def')) {
    /** @return array|null the definition for $provider, or null if unknown */
    function sso_provider_def($provider)
    {
        $all = sso_providers();
        $provider = strtolower((string) $provider);
        return isset($all[$provider]) ? $all[$provider] : null;
    }
}

if (!function_exists('sso_provider_exists')) {
    function sso_provider_exists($provider)
    {
        return sso_provider_def($provider) !== null;
    }
}

if (!function_exists('sso_email_trusted')) {
    /**
     * Whether the provider vouches for the address in its userinfo. Accounts
     * are matched by email, so an address the provider says is unverified, or
     * one from a provider that needs a proof claim and did not send it, would
     * let its sender into someone else's account.
     */
    function sso_email_trusted(array $def, array $data)
    {
        $claims = array('email_verified', 'verified_email');
        foreach ($claims as $claim) {
            if (array_key_exists($claim, $data) && !filter_var($data[$claim], FILTER_VALIDATE_BOOLEAN)) {
                return false;
            }
        }
        if (isset($def['emailProof'])) {
            $proof = isset($data[$def['emailProof']]) ? $data[$def['emailProof']] : false;
            return filter_var($proof, FILTER_VALIDATE_BOOLEAN);
        }
        return true;
    }
}

if (!function_exists('sso_extract_field')) {
    /**
     * Pull a value out of a decoded userinfo array following a dotted path or a
     * list of candidate paths. Returns '' when nothing matches.
     *
     * @param array        $data
     * @param string|array $path 'a.b.c' or array of such paths (first hit wins)
     * @return string
     */
    function sso_extract_field(array $data, $path)
    {
        if (is_array($path)) {
            foreach ($path as $candidate) {
                $val = sso_extract_field($data, $candidate);
                if ($val !== '') {
                    return $val;
                }
            }
            return '';
        }
        $node = $data;
        foreach (explode('.', (string) $path) as $seg) {
            $node = is_array($node) && array_key_exists($seg, $node) ? $node[$seg] : '';
        }
        return is_string($node) ? trim($node) : '';
    }
}
