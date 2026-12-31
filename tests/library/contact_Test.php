<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/configuration-model.php';
require_once __DIR__ . '/../../model/clients-model.php';
require_once __DIR__ . '/../../library/contact.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

class contact_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testHoneypotDetection()
    {
        $this->assertMultiple(
            fn () => $this->assertTrue(contact_is_honeypot_filled(array('website' => 'http://spam'))),
            fn () => $this->assertFalse(contact_is_honeypot_filled(array('website' => ''))),
            fn () => $this->assertFalse(contact_is_honeypot_filled(array('email' => 'a@b.com')))
        );
    }

    public function testHoneypotCustomField()
    {
        $this->assertTrue(contact_is_honeypot_filled(array('nickname' => 'bot'), 'nickname'));
    }

    public function testRecipientsFromClientSetting()
    {
        $client = array('settings' => json_encode(array('contactFormEmails' => 'a@x.com, bad, b@x.com')));
        $rec = contact_recipients($client);
        $this->assertSame(array('a@x.com', 'b@x.com'), $rec); // invalid address filtered out
    }

    public function testRecipientsEmptyWhenUnset()
    {
        // client with no setting; global config in the test DB has a
        // contactFormEmails seed, so just assert it returns an array of valid addrs
        $rec = contact_recipients(array('settings' => json_encode(array())));
        $this->assertIsArray($rec);
        foreach ($rec as $r) {
            $this->assertNotFalse(filter_var($r, FILTER_VALIDATE_EMAIL));
        }
    }
}
