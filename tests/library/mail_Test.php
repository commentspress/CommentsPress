<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/mail.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Mail goes through the method chosen at install. Nothing here opens a
 * connection: the cases stop before a message would leave.
 */
class mail_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testMethodIsNormalised()
    {
        $cases = array(
            'smtp' => 'smtp', 'SMTP ' => 'smtp', 'phpmailer' => 'smtp', 'default' => 'smtp',
            'mail' => 'mail', 'sendgrid' => 'sendgrid',
            'disabled' => 'disabled', '' => 'disabled', 'carrier-pigeon' => 'disabled',
        );
        foreach ($cases as $stored => $expected) {
            $this->assertSame($expected, mail_method($stored), "stored value '$stored'");
        }
        $this->assertSame('disabled', mail_method(null));
    }

    public function testRecipientsDropEmptyAndInvalidEntries()
    {
        $this->assertMultiple(
            fn () => $this->assertSame(
                array('a@example.com', 'b@example.com'),
                mail_recipients(' a@example.com, ,not-an-address,b@example.com')
            ),
            fn () => $this->assertSame(array(), mail_recipients('guest'))
        );
    }

    public function testDisabledSendsNothing()
    {
        $config = array('From' => 'noreply@example.com', 'Host' => 'smtp.example.com');
        $this->assertMultiple(
            fn () => $this->assertFalse(mail_send('disabled', $config, 'Hello', 'a@example.com', 'Body')),
            fn () => $this->assertFalse(mail_send('nonsense', $config, 'Hello', 'a@example.com', 'Body'))
        );
    }

    public function testNoValidRecipientSendsNothing()
    {
        $config = array('From' => 'noreply@example.com', 'Host' => 'smtp.example.com');
        $this->assertFalse(mail_send('smtp', $config, 'Hello', 'guest', 'Body'));
    }

    public function testSendGridWithoutAKeySendsNothing()
    {
        $log = ini_set('error_log', tempnam(sys_get_temp_dir(), 'cpmail'));
        try {
            $this->assertFalse(mail_send('sendgrid', array('From' => 'noreply@example.com', 'SendGridKey' => ''), 'Hello', 'a@example.com', 'Body'));
        } finally {
            @unlink(ini_get('error_log'));
            ini_set('error_log', (string) $log);
        }
    }

    public function testSendGridPayloadSurvivesQuotesAndNewlines()
    {
        $json = mail_sendgrid_payload(
            'noreply@example.com',
            array('a@example.com', 'b@example.com'),
            'Re: "quoted" subject',
            "Line one\n<b>\"two\"</b>",
            'owner@example.com'
        );
        $body = json_decode($json, true);
        $this->assertIsArray($body, 'the payload must be valid JSON');
        $this->assertMultiple(
            fn () => $this->assertSame('Re: "quoted" subject', $body['subject']),
            fn () => $this->assertSame("Line one\n<b>\"two\"</b>", $body['content'][0]['value']),
            fn () => $this->assertSame('text/html', $body['content'][0]['type']),
            fn () => $this->assertSame(
                array(array('email' => 'a@example.com'), array('email' => 'b@example.com')),
                $body['personalizations'][0]['to']
            ),
            fn () => $this->assertSame('noreply@example.com', $body['from']['email']),
            fn () => $this->assertSame('owner@example.com', $body['reply_to']['email'])
        );
    }

    public function testPlainTextKeepsParagraphsAndLinks()
    {
        $html = '<p>Hello &lt;Pat&gt;,</p><p><a href="https://example.com/?a=1&amp;b=2">https://example.com/?a=1&amp;b=2</a></p>One<br>two';
        $this->assertSame("Hello <Pat>,\n\nhttps://example.com/?a=1&b=2\n\nOne\ntwo", mail_plain_text($html));
    }

    public function testSendGridPayloadOmitsAnEmptyReplyTo()
    {
        $body = json_decode(mail_sendgrid_payload('noreply@example.com', array('a@example.com'), 'Hi', 'Body'), true);
        $this->assertArrayNotHasKey('reply_to', $body);
    }
}
