<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../library/rate_limit.php';
require_once __DIR__ . '/../../library/email_confirmation.php';
require_once __DIR__ . '/../../library/migrator.php';
require_once __DIR__ . '/../../model/accounts-model.php';
require_once __DIR__ . '/../../model/clients-model.php';
require_once __DIR__ . '/../../model/configuration-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/** Which accounts have to confirm their address, and what the link does. */
class email_confirmation_Test extends TestCase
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
        regClient('pat@example.com', 'Pat', $this->hash('First&Pass1'));
    }

    protected function tearDown(): void
    {
        $GLOBALS['acme_test_db'] = $this->previous;
    }

    private function hash($password)
    {
        return password_hash($password, PASSWORD_BCRYPT, array('cost' => 4));
    }

    public function testOnlyNewPasswordAccountsHaveToConfirm()
    {
        $this->db->exec("INSERT INTO users (id, email, displayName, password, clientLevel) VALUES ('old', 'old@example.com', 'Old', 'x', '1')");
        $viaProvider = findOrCreateUserByEmail('sam@example.com', 'Sam');
        $this->assertMultiple(
            fn () => $this->assertFalse(emailConfirmed(getClient('pat@example.com')['id']), 'registered with a password'),
            fn () => $this->assertTrue(emailConfirmed('old'), 'made before, or by the installer'),
            fn () => $this->assertTrue(emailConfirmed($viaProvider['id']), 'made through a provider'),
            fn () => $this->assertFalse(emailConfirmed('nobody'))
        );
    }

    public function testLinkWorksForADayAndOnlyForConfirming()
    {
        $client = getClient('pat@example.com');
        $token = email_confirmation_token($client);
        $this->assertMultiple(
            fn () => $this->assertSame($client['id'], email_confirmation_client($token)['id']),
            fn () => $this->assertNull(email_confirmation_client(email_confirmation_token($client, time() - 86500)), 'too old'),
            fn () => $this->assertNull(email_confirmation_client(password_reset_token($client)), 'a reset link'),
            fn () => $this->assertNull(password_reset_client($token), 'not a reset link'),
            fn () => $this->assertNull(email_confirmation_client($token . 'x'), 'changed')
        );
        setAccountBlocked('pat@example.com', true);
        $this->assertNull(email_confirmation_client($token), 'blocked');
    }

    public function testASiteAsksOnlyWhenItWantsToAndEmailWorks()
    {
        $site = createClient('Blog', 'confirm-blog', '*', array('confirmEmail' => true));
        $this->assertMultiple(
            fn () => $this->assertFalse(email_confirmation_on($site), 'the install does not know its address'),
            fn () => $this->assertFalse(email_confirmation_used())
        );
        $this->db->exec("INSERT INTO configuration (name, data) VALUES ('site_url', 'https://comments.example.com')");
        $works = password_reset_available(); // whether email is on depends on where the tests run
        $this->assertMultiple(
            fn () => $this->assertSame($works, email_confirmation_on($site)),
            fn () => $this->assertSame($works, email_confirmation_used()),
            fn () => $this->assertFalse(email_confirmation_on(getDefaultClient()), 'off unless a site turns it on')
        );
    }

    public function testLinkGoesToTheStoredAddress()
    {
        $html = email_render('confirm', email_confirmation_values(array('displayName' => '<b>Pat') + getClient('pat@example.com'), 'https://comments.example.com'))['html'];
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('&lt;b&gt;Pat', $html),
            fn () => $this->assertStringContainsString('https://comments.example.com/accounts/?action=confirmEmail&amp;token=', $html)
        );
    }
}
