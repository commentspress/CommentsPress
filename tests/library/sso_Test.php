<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/configuration-model.php';
require_once __DIR__ . '/../../library/sso.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

class sso_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testSsoGetConfigWithOverrides()
    {
        $overrides = array(
            'app_id' => 'test_fb_id',
            'app_secret' => 'test_fb_secret',
            'redirect_uri' => 'https://example.com/cb',
            'scopes' => 'email',
        );
        $result = ssoGetConfig('facebook', $overrides);
        $this->assertMultiple(
            fn () => $this->assertEquals('test_fb_id', $result['app_id']),
            fn () => $this->assertEquals('test_fb_secret', $result['app_secret']),
            fn () => $this->assertEquals('https://example.com/cb', $result['redirect_uri'])
        );
    }

    public function testSsoFacebookAuthUrlWithConfig()
    {
        $config = array(
            'app_id' => 'my_app_id',
            'app_secret' => 'secret',
            'redirect_uri' => 'https://site.com/callback',
            'scopes' => 'email',
        );
        $url = ssoFacebookAuthUrl('state123', $config);
        $this->assertMultiple(
            fn () => $this->assertNotEmpty($url),
            fn () => $this->assertStringContainsString('facebook.com', $url),
            fn () => $this->assertStringContainsString('client_id=my_app_id', $url),
            fn () => $this->assertStringContainsString('state=state123', $url),
            fn () => $this->assertStringContainsString('redirect_uri=', $url)
        );
    }

    public function testSsoGoogleAuthUrlWithConfig()
    {
        $config = array(
            'client_id' => 'my_client_id',
            'client_secret' => 'secret',
            'redirect_uri' => 'https://site.com/callback',
            'scopes' => 'openid email',
        );
        $url = ssoGoogleAuthUrl('state456', $config);
        $this->assertMultiple(
            fn () => $this->assertNotEmpty($url),
            fn () => $this->assertStringContainsString('accounts.google.com', $url),
            fn () => $this->assertStringContainsString('client_id=my_client_id', $url),
            fn () => $this->assertStringContainsString('state=state456', $url)
        );
    }

    public function testSsoFacebookAuthUrlEmptyWhenNotConfigured()
    {
        $config = array('app_id' => '', 'redirect_uri' => 'https://x.com');
        $url = ssoFacebookAuthUrl('s', $config);
        $this->assertSame('', $url);
    }
}
