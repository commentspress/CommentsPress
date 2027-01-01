<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../library/email_templates.php';
require_once __DIR__ . '/../../library/mail.php';
require_once __DIR__ . '/../../library/migrator.php';
require_once __DIR__ . '/../../model/configuration-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/** The texts an admin can change, and what people's own words can do in them. */
class email_templates_Test extends TestCase
{
    use AssertMultipleTrait;

    private $previous;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite not available');
        }
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->previous = isset($GLOBALS['acme_test_db']) ? $GLOBALS['acme_test_db'] : null;
        $GLOBALS['acme_test_db'] = $db;
        migrator_run($db, dirname(__DIR__, 2) . '/migrations');
    }

    protected function tearDown(): void
    {
        $GLOBALS['acme_test_db'] = $this->previous;
    }

    public function testOriginalsAreValidAndLeaveNothingUnfilled()
    {
        foreach (email_templates() as $id => $template) {
            $mail = email_render($id, $template['values']);
            $this->assertMultiple(
                fn () => $this->assertSame('', email_template_problem($id, $template['subject'], $template['body']), $id),
                fn () => $this->assertDoesNotMatchRegularExpression('/\{[a-z]+\}/', $mail['subject'] . $mail['html'], $id)
            );
        }
    }

    public function testWhatPeopleWroteIsEscapedAndNotFilledInAgain()
    {
        $mail = email_render('contact', array('subject' => "Hi\r\nBcc: x@example.com", 'message' => "<img src=x>\n{from}", 'from' => 'pat@example.com'));
        $this->assertMultiple(
            fn () => $this->assertSame('[Contact] Hi Bcc: x@example.com', $mail['subject'], 'one line'),
            fn () => $this->assertStringContainsString("&lt;img src=x&gt;<br />\n{from}", $mail['html']),
            fn () => $this->assertStringNotContainsString('<img', $mail['html'])
        );
    }

    public function testPlainTextAndHtml()
    {
        $values = array('name' => 'Pat & Kim', 'site' => 'S', 'link' => 'https://example.com/?a=1&b=2');
        $plain = email_render('reset', $values, array('body' => "Hi {name} & co,\n\n{link}"))['html'];
        $html = email_render('reset', $values, array('body' => '<h1>Hi {name}</h1><a class="b" href="{link}">Go</a>'))['html'];
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('<p>Hi Pat &amp; Kim &amp; co,</p>', $plain),
            fn () => $this->assertStringContainsString('<a href="https://example.com/?a=1&amp;b=2">https://example.com/?a=1&amp;b=2</a>', $plain),
            fn () => $this->assertStringContainsString('<h1>Hi Pat &amp; Kim</h1><a class="b" href="https://example.com/?a=1&amp;b=2">Go</a>', $html)
        );
    }

    public function testStoredTextsAreUsedUntilTheyAreEmptied()
    {
        $original = email_templates()['reset'];
        email_text_save('reset_subject', "  New password \r\n", $original['subject']);
        email_text_save('layout', '<table><tr><td>{content}</td></tr></table>', email_look_defaults()['layout']);
        email_text_save('css', 'td { color: red; }</style><script>', email_look_defaults()['css']);
        $mail = email_render('reset', $original['values']);
        $this->assertMultiple(
            fn () => $this->assertSame('New password', $mail['subject']),
            fn () => $this->assertStringContainsString('<table><tr><td><p>Hello Pat,</p>', $mail['html']),
            fn () => $this->assertStringContainsString('td { color: red; }', $mail['html']),
            fn () => $this->assertSame(1, substr_count($mail['html'], '</style'), 'the CSS cannot end its own block')
        );
        email_text_save('reset_subject', '', $original['subject']);
        $this->assertSame($original['subject'], email_render('reset', $original['values'])['subject']);
        email_text_save('reset_body', str_replace("\n", "\r\n", $original['body']), $original['body']);
        $this->assertSame('', getConfigData('email_reset_body')['data'], 'an unchanged text is not stored');
    }

    public function testTextsThatCannotWorkAreRefused()
    {
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('{link}', email_template_problem('confirm', 'Hi', 'No link here')),
            fn () => $this->assertStringContainsString('{nmae}', email_template_problem('confirm', 'Hi {nmae}', '{link}')),
            fn () => $this->assertSame('', email_template_problem('confirm', '', ''), 'empty means the original'),
            fn () => $this->assertTrue(isManagedConfig('email_reset_body'))
        );
    }

    public function testPlainVersionLeavesOutTheCss()
    {
        $mail = email_render('reset', array('name' => 'Pat', 'site' => 'S', 'link' => 'https://example.com/?a=1&b=2'));
        $text = mail_plain_text($mail['html']);
        $this->assertMultiple(
            fn () => $this->assertStringStartsWith("Hello Pat,\n\nSomeone asked", $text),
            fn () => $this->assertStringContainsString("\n\nhttps://example.com/?a=1&b=2\n\n", $text)
        );
    }
}
