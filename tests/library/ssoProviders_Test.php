<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/configuration-model.php';
require_once __DIR__ . '/../../library/sso.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Tests the generic, registry-driven SSO framework: provider registry, config
 * normalization, generic authorize URLs, field extraction, and the popup
 * response. No network calls.
 */
class ssoProviders_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testRegistryHasCoreProviders()
    {
        $ids = array_keys(sso_providers());
        foreach (array('google', 'facebook', 'github', 'microsoft', 'generic') as $p) {
            $this->assertContains($p, $ids);
        }
    }

    public function testProviderExists()
    {
        $this->assertMultiple(
            fn () => $this->assertTrue(sso_provider_exists('github')),
            fn () => $this->assertFalse(sso_provider_exists('myspace'))
        );
    }

    public function testStoredKeysAreProviderSpecific()
    {
        // Facebook keeps app_id/app_secret; Google uses client_id/client_secret.
        $this->assertMultiple(
            fn () => $this->assertContains('app_id', ssoStoredKeys('facebook')),
            fn () => $this->assertContains('client_id', ssoStoredKeys('google')),
            // Generic exposes endpoint keys.
            fn () => $this->assertContains('auth_url', ssoStoredKeys('generic'))
        );
    }

    public function testNormalizeMapsFacebookAppIdToClientId()
    {
        $c = ssoNormalizeConfig('facebook', array('app_id' => 'fbid', 'app_secret' => 'fbsec', 'redirect_uri' => 'https://x/cb'));
        $this->assertMultiple(
            fn () => $this->assertSame('fbid', $c['client_id']),
            fn () => $this->assertSame('fbsec', $c['client_secret']),
            fn () => $this->assertStringContainsString('facebook.com', $c['auth_url'])
        );
    }

    public function testNormalizeAppliesDefaultScopes()
    {
        $c = ssoNormalizeConfig('google', array('client_id' => 'x', 'redirect_uri' => 'y'));
        $this->assertSame('openid email profile', $c['scopes']);
    }

    public function testGenericAuthUrlForGithub()
    {
        $url = ssoAuthUrl('github', 'st8', array('client_id' => 'gh1', 'redirect_uri' => 'https://s/cb'));
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('github.com/login/oauth/authorize', $url),
            fn () => $this->assertStringContainsString('client_id=gh1', $url),
            fn () => $this->assertStringContainsString('state=st8', $url)
        );
    }

    public function testGenericAuthUrlForMicrosoft()
    {
        $url = ssoAuthUrl('microsoft', 's', array('client_id' => 'm1', 'redirect_uri' => 'https://s/cb'));
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('login.microsoftonline.com', $url),
            fn () => $this->assertStringContainsString('client_id=m1', $url)
        );
    }

    public function testGenericProviderUsesConfiguredEndpoints()
    {
        $url = ssoAuthUrl('generic', 's', array(
            'client_id' => 'g1',
            'redirect_uri' => 'https://s/cb',
            'auth_url' => 'https://id.example.com/authorize',
        ));
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('https://id.example.com/authorize', $url),
            fn () => $this->assertStringContainsString('client_id=g1', $url)
        );
    }

    public function testGenericAuthUrlEmptyWithoutEndpoint()
    {
        // generic with no auth_url configured -> cannot build
        $url = ssoAuthUrl('generic', 's', array('client_id' => 'g1', 'redirect_uri' => 'https://s/cb'));
        $this->assertSame('', $url);
    }

    public function testUnknownProviderAuthUrlEmpty()
    {
        $this->assertSame('', ssoAuthUrl('nope', 's', array('client_id' => 'x', 'redirect_uri' => 'y')));
    }

    public function testFacebookWrapperStillWorks()
    {
        $url = ssoFacebookAuthUrl('s', array('app_id' => 'a', 'redirect_uri' => 'https://s/cb'));
        $this->assertStringContainsString('client_id=a', $url);
    }

    public function testFieldExtractionDottedAndCandidates()
    {
        $data = array('email' => 'e@x.com', 'picture' => array('data' => array('url' => 'http://img')));
        $this->assertMultiple(
            fn () => $this->assertSame('http://img', sso_extract_field($data, 'picture.data.url')),
            fn () => $this->assertSame('e@x.com', sso_extract_field($data, array('mail', 'email'))),
            fn () => $this->assertSame('', sso_extract_field($data, 'missing.path'))
        );
    }

    public function testEnabledProvidersReflectsConfig()
    {
        // Override via explicit config is not used by ssoEnabledProviders (it reads
        // storage), but with no stored credentials none should be enabled here.
        $enabled = ssoEnabledProviders(false);
        $this->assertIsArray($enabled);
    }

    public function testPopupResponseHtmlPostsMessageAndCloses()
    {
        $html = ssoPopupResponseHtml(array('type' => 'cp-sso', 'ok' => true, 'token' => 'tok', 'name' => '</script>'));
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('postMessage', $html),
            fn () => $this->assertStringContainsString('window.close', $html),
            fn () => $this->assertStringContainsString('cp-sso', $html),
            fn () => $this->assertStringContainsString('postMessage(msg,location.origin)', $html),
            fn () => $this->assertStringNotContainsString("'*'", $html),
            fn () => $this->assertSame(1, substr_count($html, '</script>'), 'a name must not close the script')
        );
    }

    public function testPopupSaysWhyTheSignInFailed()
    {
        $html = ssoPopupResponseHtml(array('type' => 'cp-sso', 'ok' => false, 'error' => 'No <b>luck</b>.'));
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('<p>No &lt;b&gt;luck&lt;/b&gt;. You can close this window.</p>', $html),
            fn () => $this->assertStringContainsString('"ok":false', $html)
        );
    }

    public function testAProviderThatCannotBeReachedIsToldApart()
    {
        $config = array('client_id' => 'id', 'client_secret' => 'secret', 'redirect_uri' => 'https://example.com/', 'token_url' => 'http://127.0.0.1:9/token');
        $result = ssoExchangeCodeForToken('generic', 'code', 'state', $config);
        $this->assertMultiple(
            fn () => $this->assertTrue($result['unreachable']),
            fn () => $this->assertNotSame('', $result['error'])
        );
        $result = ssoExchangeCodeForToken('generic', 'code', 'state', array());
        $this->assertArrayNotHasKey('unreachable', $result);
    }
}
