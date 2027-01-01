<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../library/api.php';
require_once __DIR__ . '/../../library/rate_limit.php';
require_once __DIR__ . '/../../library/password_reset.php';
require_once __DIR__ . '/../../library/sso.php';
require_once __DIR__ . '/../../library/migrator.php';
require_once __DIR__ . '/../../model/accounts-model.php';
require_once __DIR__ . '/../../model/clients-model.php';
require_once __DIR__ . '/../../model/configuration-model.php';
require_once __DIR__ . '/../../model/pages-model.php';
require_once __DIR__ . '/../../model/reviews-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Who stays signed in, how often a password may be guessed, and which comments
 * a moderator reaches.
 */
class session_token_Test extends TestCase
{
    use AssertMultipleTrait;

    private $previous;
    /** @var PDO */
    private $db;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite not available');
        }
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->previous = isset($GLOBALS['acme_test_db']) ? $GLOBALS['acme_test_db'] : null;
        $GLOBALS['acme_test_db'] = $this->db;
        migrator_run($this->db, dirname(__DIR__, 2) . '/migrations');
        regClient('pat@example.com', 'Pat', password_hash('First&Pass1', PASSWORD_BCRYPT, array('cost' => 4)));
    }

    protected function tearDown(): void
    {
        $GLOBALS['acme_test_db'] = $this->previous;
        $_SESSION = array();
    }

    private function changePassword()
    {
        $client = getClient('pat@example.com');
        updatePassword(password_hash('Second&Pass2', PASSWORD_BCRYPT, array('cost' => 4)), $client['id']);
    }

    private function signedIn()
    {
        $client = getClient('pat@example.com');
        $_SESSION = array('loggedin' => true, 'passwordStamp' => passwordStamp($client['password']));
        unset($client['password']);
        $_SESSION['clientData'] = $client;
    }

    public function testResetLinkWorksOnceAndForAnHour()
    {
        $client = getClient('pat@example.com');
        $token = password_reset_token($client);
        $this->assertMultiple(
            fn () => $this->assertSame($client['id'], password_reset_client($token)['id']),
            fn () => $this->assertNull(password_reset_client(password_reset_token($client, time() - 3700)), 'too old'),
            fn () => $this->assertNull(password_reset_client($token . 'x'), 'changed'),
            fn () => $this->assertNull(password_reset_client(''), 'empty')
        );
        $this->changePassword();
        $this->assertNull(password_reset_client($token), 'already used');
    }

    public function testBlockingEndsEverySignInAndCanBeUndone()
    {
        $before = getClient('pat@example.com');
        $reset = password_reset_token($before);
        $this->signedIn();

        $this->assertTrue(setAccountBlocked('pat@example.com', true));
        refreshUserSession();
        $blocked = getClient('pat@example.com');
        $this->assertMultiple(
            fn () => $this->assertArrayNotHasKey('loggedin', $_SESSION, 'open session'),
            fn () => $this->assertTrue(accountBlocked($blocked)),
            fn () => $this->assertFalse(passwordMatches('First&Pass1', $blocked['password']), 'password'),
            fn () => $this->assertFalse(passwordStampMatches(passwordStamp($before['password']), $blocked['password']), 'tokens'),
            fn () => $this->assertNull(password_reset_client($reset), 'reset link from before'),
            fn () => $this->assertNull(password_reset_client(password_reset_token($blocked)), 'reset link made while blocked'),
            fn () => $this->assertFalse(setAccountBlocked('pat@example.com', true), 'blocked twice'),
            fn () => $this->assertSame(array('pat@example.com'), array_column(listBlockedAccounts(), 'email'))
        );

        $this->assertMultiple(
            fn () => $this->assertTrue(setAccountBlocked('pat@example.com', false)),
            fn () => $this->assertSame($before['password'], getClient('pat@example.com')['password']),
            fn () => $this->assertFalse(setAccountBlocked('pat@example.com', false), 'not blocked'),
            fn () => $this->assertSame(array(), listBlockedAccounts())
        );
    }

    public function testSuperadminsAndGuestsAreNotBlocked()
    {
        $this->db->exec("UPDATE users SET clientLevel = 3 WHERE email = 'pat@example.com'");
        findOrCreateGuest('guest@example.com', 'Gast');
        $this->assertMultiple(
            fn () => $this->assertFalse(setAccountBlocked('pat@example.com', true), 'superadmin'),
            fn () => $this->assertFalse(setAccountBlocked('nobody@example.com', true), 'no account'),
            fn () => $this->assertSame(array(), listBlockedAccounts(), 'guests')
        );
    }

    public function testOnlyAResetTokenResetsAPassword()
    {
        $client = getClient('pat@example.com');
        $this->assertNull(password_reset_client(getJwtToken(array('email' => $client['email']))));
    }

    public function testResetEmailUsesTheStoredAddress()
    {
        $this->assertSame('', password_reset_site());
        setConfigValue('site_url', 'https://example.com/comments/');
        $_SERVER['HTTP_HOST'] = 'evil.example';
        $html = email_render('reset', password_reset_values(array('displayName' => '<b>Pat') + getClient('pat@example.com'), password_reset_site()))['html'];
        unset($_SERVER['HTTP_HOST']);
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('href="https://example.com/comments/accounts/?action=resetPassword&amp;token=', $html),
            fn () => $this->assertStringNotContainsString('evil.example', $html),
            fn () => $this->assertStringNotContainsString('<b>', $html)
        );
    }

    public function testResetRequestsAreLimited()
    {
        $store = new ArrayCacheStore();
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue(password_reset_allowed($store, 'pat@example.com', '10.0.0.' . $i, 100));
        }
        $this->assertFalse(password_reset_allowed($store, 'Pat@Example.com', '10.0.0.9', 100));
        for ($i = 0; $i < 10; $i++) {
            password_reset_allowed($store, 'n' . $i . '@example.com', '10.0.1.1', 100);
        }
        $this->assertFalse(password_reset_allowed($store, 'new@example.com', '10.0.1.1', 100));
    }

    public function testSessionEndsWhenThePasswordChanges()
    {
        $this->signedIn();
        refreshUserSession();
        $this->assertMultiple(
            fn () => $this->assertTrue($_SESSION['loggedin']),
            fn () => $this->assertArrayNotHasKey('password', $_SESSION['clientData'])
        );

        $this->changePassword();
        refreshUserSession();
        $this->assertMultiple(
            fn () => $this->assertArrayNotHasKey('loggedin', $_SESSION),
            fn () => $this->assertArrayNotHasKey('clientData', $_SESSION)
        );
    }

    public function testSessionPicksUpALowerLevel()
    {
        $this->db->exec("UPDATE users SET clientLevel = '3'");
        $this->signedIn();
        $this->db->exec("UPDATE users SET clientLevel = '1'");
        refreshUserSession();
        $this->assertSame(1, (int) $_SESSION['clientData']['clientLevel']);
    }

    public function testTokenCarriesTheStampOfThePassword()
    {
        $client = getClient('pat@example.com');
        $hash = $client['password'];
        unset($client['password']);
        $payload = (new \Ahc\Jwt\JWT(SECRET))->decode(getJwtToken($client));
        $this->assertMultiple(
            fn () => $this->assertSame('access', $payload['typ']),
            fn () => $this->assertTrue(passwordStampMatches($payload['pv'], $hash)),
            fn () => $this->assertStringNotContainsString($payload['pv'], $hash)
        );

        $this->changePassword();
        $client = getClient('pat@example.com');
        $this->assertMultiple(
            fn () => $this->assertFalse(passwordStampMatches($payload['pv'], $client['password'])),
            fn () => $this->assertFalse(passwordStampMatches(null, $client['password']), 'a token from before this check')
        );
    }

    public function testRefreshTokenKeepsTheStamp()
    {
        $tokens = cp_issue_tokens(array('id' => 'u1', 'email' => 'pat@example.com', 'pv' => 'abc'), 'secret');
        $payload = cp_decode_refresh($tokens['refresh_token'], 'secret');
        $this->assertSame('abc', $payload['pv']);
    }

    public function testWrongPasswordsAreLimitedPerAccountAndAddress()
    {
        $store = new ArrayCacheStore();
        for ($i = 0; $i < 10; $i++) {
            $this->assertSame(0, login_attempt($store, 'Pat@example.com', '1.1.1.1', 100));
        }
        $this->assertMultiple(
            fn () => $this->assertSame(800, login_attempt($store, 'pat@example.com', '1.1.1.1', 100)),
            fn () => $this->assertSame(0, login_attempt($store, 'pat@example.com', '2.2.2.2', 100), 'the owner elsewhere is not locked out'),
            fn () => $this->assertSame(0, login_attempt($store, 'sam@example.com', '1.1.1.1', 100)),
            fn () => $this->assertSame(0, login_attempt($store, 'pat@example.com', '1.1.1.1', 900))
        );

        for ($i = 0; $i < 39; $i++) {
            $this->assertSame(0, login_attempt($store, "user$i@example.com", '1.1.1.1', 100));
        }
        $this->assertGreaterThan(0, login_attempt($store, 'new@example.com', '1.1.1.1', 100), 'one address, many accounts');
    }

    public function testRightPasswordClearsTheAccountCount()
    {
        $store = new ArrayCacheStore();
        for ($i = 0; $i < 9; $i++) {
            login_attempt($store, 'pat@example.com', '1.1.1.1', 100);
        }
        login_succeeded($store, 'pat@example.com', '1.1.1.1', 100);
        for ($i = 0; $i < 10; $i++) {
            $this->assertSame(0, login_attempt($store, 'pat@example.com', '1.1.1.1', 100));
        }
    }

    public function testRightPasswordsDoNotUseUpTheAddress()
    {
        $store = new ArrayCacheStore();
        for ($i = 0; $i < 80; $i++) {
            $this->assertSame(0, login_attempt($store, "user$i@example.com", '1.1.1.1', 100));
            login_succeeded($store, "user$i@example.com", '1.1.1.1', 100);
        }
    }

    public function testCommentBelongsToTheSiteOfItsPage()
    {
        $user = getClient('pat@example.com');
        $site = createClient('Blog', 'blog');
        createPage('hello', $site['id']);
        $page = getPageStatus('hello', $site['id']);
        $comment = createComment($user['id'], $page['id'], null, 'Hi');
        $this->assertMultiple(
            fn () => $this->assertSame($site['id'], getCommentClientId($comment['lastId'])),
            fn () => $this->assertNull(getCommentClientId('no-such-comment'))
        );
    }

    public function testMigrationGivesPagesWithoutASiteToTheDefaultOne()
    {
        $default = getClientBySlug('default');
        createPage('lonely');
        createPage('both');
        createPage('both', $default['id']);
        $migration = require dirname(__DIR__, 2) . '/migrations/0006_page_clients.php';
        $migration['up']($this->db, 'sqlite');
        $status = getPageStatus('lonely', $default['id']);
        $this->assertNotEmpty($status['id']);
        $left = $this->db->query('SELECT slug FROM pages WHERE clientId IS NULL')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(array('both'), $left);
    }

    public function testOnlyCredentialsCountAsSecret()
    {
        foreach (array('app_secret', 'facebookToken', 'sso_google_client_secret', 'smtp_password', 'apiKey') as $name) {
            $this->assertTrue(isSecretConfig($name), $name);
        }
        foreach (array('contactFormEmails', 'sso_google_client_id', 'mail_from', 'moderateComments', 'sso_generic_token_url') as $name) {
            $this->assertFalse(isSecretConfig($name), $name);
        }
    }

    public function testProviderIdsAndSecretsAreCredentials()
    {
        foreach (array('sso_google_client_id', 'sso_github_client_secret', 'sso_facebook_app_id') as $name) {
            $this->assertTrue(isSsoCredential($name), $name);
        }
        foreach (array('sso_google_redirect_uri', 'sso_generic_token_url', 'client_id', 'app_secret') as $name) {
            $this->assertFalse(isSsoCredential($name), $name);
        }
    }

    public function testOnlyTheEndOfAClientIdIsShown()
    {
        $this->assertMultiple(
            fn () => $this->assertSame('wxyz', ssoIdEnding('1019-abcdefwxyz.apps.googleusercontent.com')),
            fn () => $this->assertSame('9fGh', ssoIdEnding('Ov23liAbCdEf12349fGh')),
            fn () => $this->assertSame('', ssoIdEnding('short'))
        );
    }

    public function testMainEmailHasToBeVerified()
    {
        $other = array('email' => 'old@b.c', 'primary' => false, 'verified' => true);
        $this->assertMultiple(
            fn () => $this->assertSame('a@b.c', ssoMainEmail(array($other, array('email' => 'a@b.c', 'primary' => true, 'verified' => true)))),
            fn () => $this->assertSame('', ssoMainEmail(array($other, array('email' => 'a@b.c', 'primary' => true, 'verified' => false)))),
            fn () => $this->assertSame('', ssoMainEmail(array('message' => 'Bad credentials'))),
            fn () => $this->assertSame('', ssoMainEmail(null))
        );
    }

    public function testRedirectAddressIsComparedByHost()
    {
        $before = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : null;
        $_SERVER['HTTP_HOST'] = 'Example.com:8080';
        $this->assertMultiple(
            fn () => $this->assertTrue(ssoRedirectIsHere('https://example.com:8080/accounts/?action=oauth_callback')),
            fn () => $this->assertFalse(ssoRedirectIsHere('https://www.example.com:8080/accounts/')),
            fn () => $this->assertFalse(ssoRedirectIsHere(''))
        );
        $_SERVER['HTTP_HOST'] = $before;
    }

    public function testUnverifiedProviderAddressIsNotTrusted()
    {
        $google = sso_provider_def('google');
        $this->assertMultiple(
            fn () => $this->assertTrue(sso_email_trusted($google, array('email' => 'a@b.c', 'verified_email' => true))),
            fn () => $this->assertFalse(sso_email_trusted($google, array('email' => 'a@b.c', 'verified_email' => false))),
            fn () => $this->assertFalse(sso_email_trusted(sso_provider_def('generic'), array('email' => 'a@b.c', 'email_verified' => 'false')))
        );

        $microsoft = sso_provider_def('microsoft');
        $this->assertMultiple(
            fn () => $this->assertFalse(sso_email_trusted($microsoft, array('email' => 'a@b.c'))),
            fn () => $this->assertTrue(sso_email_trusted($microsoft, array('email' => 'a@b.c', 'xms_edov' => true))),
            fn () => $this->assertTrue(sso_email_trusted($microsoft, array('email' => 'a@b.c', 'xms_edov' => '1')))
        );
    }

    public function testIdTokenClaimsAreRead()
    {
        $body = rtrim(strtr(base64_encode('{"email":"a@b.c","xms_edov":true}'), '+/', '-_'), '=');
        $this->assertMultiple(
            fn () => $this->assertSame(array('email' => 'a@b.c', 'xms_edov' => true), ssoIdTokenClaims("h.$body.s")),
            fn () => $this->assertSame(array(), ssoIdTokenClaims('nonsense')),
            fn () => $this->assertSame(array(), ssoIdTokenClaims(''))
        );
    }

    public function testTokenIsFoundWhenARewriteRenamedTheHeader()
    {
        $this->assertNull(getBearerToken());
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer abc.def.ghi';
        try {
            $this->assertSame('abc.def.ghi', getBearerToken());
        } finally {
            unset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
        }
    }
}
