<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
// $GLOBALS['root'] = "";
// run sql files
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/configuration-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

class configuration_modelTest extends TestCase
{
    use AssertMultipleTrait;


    public function setUp(): void
    {
    }

    public function testSetConfigValueAndGetConfigData()
    {
        $result = setConfigValue('test_key_phpunit', 'test_value_phpunit');
        $this->assertTrue($result);
        $row = getConfigData('test_key_phpunit');
        $this->assertNotFalse($row);
        $this->assertEquals('test_value_phpunit', $row['data']);
        setConfigValue('test_key_phpunit', 'updated_value');
        $row2 = getConfigData('test_key_phpunit');
        $this->assertEquals('updated_value', $row2['data']);
    }

    public function testSettingsAreReadOnce()
    {
        setConfigValue('test_key_phpunit', 'first');
        $this->assertSame('first', getConfigData('test_key_phpunit')['data']);
        acmeConnect()->exec("UPDATE configuration SET data = 'second' WHERE name = 'test_key_phpunit'");
        $this->assertSame('first', getConfigData('test_key_phpunit')['data']);
        settingsChanged();
        $this->assertMultiple(
            fn () => $this->assertSame('second', getConfigData('test_key_phpunit')['data']),
            fn () => $this->assertFalse(getConfigData('no_such_setting'))
        );
    }

    public function testRecordsFull()
    {
        $db = acmeConnect();
        $this->assertFalse(recordsFull());
        $total = 0;
        foreach (array('users', 'pages', 'comments', 'commentVotes', 'flaggedComment', 'contactForms', 'threads', 'conversations', 'clients', 'user_client_roles') as $table) {
            $total += (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        }
        // One request can add three.
        setConfigValue('max_records', (string) ($total + 3));
        $room = recordsFull();
        setConfigValue('max_records', (string) ($total + 2));
        $full = recordsFull();
        $db->exec("DELETE FROM configuration WHERE name = 'max_records'");
        settingsChanged();
        $this->assertMultiple(
            fn () => $this->assertFalse($room),
            fn () => $this->assertTrue($full)
        );
    }

    public function testEveryChangeOfACommentIsMarked()
    {
        $page = getPageStatus('test');
        $user = getClient('admin@me.com');
        $made = array();
        $changes = array(
            'write' => function () use (&$made, $user, $page) { $made = createComment($user['id'], $page['id'], null, 'Hi'); },
            'edit' => function () use (&$made) { updateUserComment($made['lastId'], 'Hello'); },
            'moderate' => function () use (&$made) { moderateComment(array('id' => $made['lastId'], 'approved' => 1)); },
            'delete' => function () use (&$made) { deleteUserComment($made['lastId']); },
            'erase' => function () use (&$made) { deleteReview($made['lastId']); },
            'rename the author' => function () use ($user) { updateClient($user['displayName'], $user['id']); },
            'lock the page' => function () use ($page) { updatePage(array('id' => $page['id'], 'slug' => 'test', 'lockedComments' => 0)); },
            'change a setting' => function () { setConfigValue('test_key_phpunit', 'x'); },
        );
        foreach ($changes as $what => $change) {
            $before = commentsVersion();
            $change();
            $this->assertNotSame($before, commentsVersion(), $what);
        }
    }

    public function testApiDocsAreOnUntilTurnedOff()
    {
        $forget = "DELETE FROM configuration WHERE name = 'apiDocs'";
        acmeConnect()->exec($forget);
        try {
            $this->assertTrue(apiDocsOn());
            setConfigValue('apiDocs', 'false');
            $this->assertFalse(apiDocsOn());
            setConfigValue('apiDocs', 'true');
            $this->assertTrue(apiDocsOn());
        } finally {
            acmeConnect()->exec($forget);
        }
    }

    public function testAnyWebsiteIsAllowedUntilTheAdminLimitsIt()
    {
        $forget = "DELETE FROM configuration WHERE name = 'allowedOrigins'";
        acmeConnect()->exec($forget);
        try {
            $this->assertSame('*', allowedWebsites());
            setConfigValue('allowedOrigins', 'https://a.com');
            $this->assertSame('https://a.com', allowedWebsites());
        } finally {
            acmeConnect()->exec($forget);
        }
    }

    public function testTypedWebsitesAreTidiedOrRefused()
    {
        $this->assertMultiple(
            fn () => $this->assertSame('https://a.com, http://localhost:5173', cleanWebsites(" https://A.com/ ,http://localhost:5173, https://a.com")),
            fn () => $this->assertSame('*', cleanWebsites('https://a.com, *')),
            fn () => $this->assertSame('*', cleanWebsites(' '))
        );
        foreach (array('a.com', 'https://a.com/blog', "https://a.com; script-src *", 'javascript://x') as $wrong) {
            $this->assertFalse(cleanWebsites($wrong), $wrong);
        }
    }

    public function testgetContactFormEmails()
    {
        $result = getContactFormEmails();
        $expected = "";
        $this->assertMultiple(
            fn () => $this->assertNotEquals(false, $result),
            fn () => $this->assertEquals($expected, $result['data'])
        );
    }

    public function testgetConfigDataManualPages()
    {
        $result = getConfigData("manualPages");
        $expected = "false";
        $this->assertMultiple(
            fn () => $this->assertNotEquals(false, $result),
            fn () => $this->assertEquals($expected, $result['data'])
        );
    }

    public function testgetConfigDataUnknown()
    {
        $result = getConfigData("unknown");
        $expected = false;
        $this->assertEquals($expected, $result);
    }

    public function testgetConfig()
    {
        $result = getConfig();
        $this->assertGreaterThanOrEqual(5, count($result));
    }
}
