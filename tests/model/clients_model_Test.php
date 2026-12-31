<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../library/migrator.php';
require_once __DIR__ . '/../../model/clients-model.php';
require_once __DIR__ . '/../../model/pages-model.php';
require_once __DIR__ . '/../../model/reviews-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Multi-tenant behavior: builds a fully-migrated SQLite database, then verifies
 * client resolution, per-client settings, and cross-tenant data isolation
 * (two clients using the same page slug must not see each other's comments).
 */
class clients_model_Test extends TestCase
{
    use AssertMultipleTrait;

    /** @var mixed */
    private $previous;
    /** @var PDO */
    private $db;
    private $clientA;
    private $clientB;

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

        // two tenants
        $this->clientA = createClient('Blog A', 'blog-a', 'https://a.example', array('moderateComments' => true));
        $this->clientB = createClient('Blog B', 'blog-b', 'https://b.example', array());

        // a user to author comments
        $this->db->exec("INSERT INTO users (id, email, displayName, password, clientLevel) VALUES ('u1','u1@x.com','U1','x','1')");

        // both tenants have a page with the SAME slug 'shared'
        createPage('shared', $this->clientA['id']);
        createPage('shared', $this->clientB['id']);
        $pageA = getPageStatus('shared', $this->clientA['id']);
        $pageB = getPageStatus('shared', $this->clientB['id']);
        // a comment on each
        createComment('u1', $pageA['id'], null, 'hello from A');
        createComment('u1', $pageB['id'], null, 'hello from B');
    }

    protected function tearDown(): void
    {
        if ($this->previous !== null) {
            $GLOBALS['acme_test_db'] = $this->previous;
        } else {
            unset($GLOBALS['acme_test_db']);
        }
    }

    public function testDefaultClientExists()
    {
        $default = getDefaultClient();
        $this->assertMultiple(
            fn () => $this->assertSame('default', $default['slug']),
            fn () => $this->assertSame($default['id'], defaultClientId())
        );
    }

    public function testResolveByApiKey()
    {
        $found = getClientByApiKey($this->clientA['apiKey']);
        $this->assertSame($this->clientA['id'], $found['id']);
    }

    public function testResolveByOrigin()
    {
        $found = getClientByOrigin('https://b.example');
        $this->assertSame($this->clientB['id'], $found['id']);
    }

    public function testUnknownApiKeyResolvesToNothing()
    {
        $this->assertMultiple(
            fn () => $this->assertFalse(getClientByApiKey('deadbeef')),
            fn () => $this->assertFalse(getClientByOrigin('https://unknown.example'))
        );
    }

    public function testSameSlugIsIsolatedPerClient()
    {
        $pageA = getPageStatus('shared', $this->clientA['id']);
        $pageB = getPageStatus('shared', $this->clientB['id']);
        $this->assertNotSame($pageA['id'], $pageB['id'], 'each client has its own page row for the same slug');
    }

    public function testCommentsAreIsolatedPerClient()
    {
        $aComments = getPageComments('shared', false, null, false, $this->clientA['id']);
        $bComments = getPageComments('shared', false, null, false, $this->clientB['id']);
        $this->assertMultiple(
            fn () => $this->assertCount(1, $aComments),
            fn () => $this->assertCount(1, $bComments),
            fn () => $this->assertSame('hello from A', $aComments[0]['commentText']),
            fn () => $this->assertSame('hello from B', $bComments[0]['commentText'])
        );
    }

    public function testRejectedCommentsAreHiddenWithoutModeration()
    {
        $id = getPageComments('shared', false, null, false, $this->clientB['id'])[0]['id'];
        moderateComment(array('id' => $id, 'approved' => 0));
        $this->assertMultiple(
            fn () => $this->assertCount(0, getPageComments('shared', false, null, false, $this->clientB['id'])),
            fn () => $this->assertCount(1, getPageComments('shared', false, null, true, $this->clientB['id']), 'moderators still see it')
        );
    }

    public function testReviewQueueNamesTheAuthorAndTheCommentAnswered()
    {
        $page = getPageStatus('shared', $this->clientA['id']);
        $first = getUnapprovedReviews($this->clientA['id'])[0];
        createComment('u1', $page['id'], $first['id'], 'a reply');
        $replies = array_values(array_filter(getUnapprovedReviews($this->clientA['id']), function ($c) {
            return $c['commentText'] === 'a reply';
        }));
        $this->assertMultiple(
            fn () => $this->assertSame('U1', $replies[0]['displayName']),
            fn () => $this->assertSame('hello from A', $replies[0]['parentText']),
            fn () => $this->assertNull($first['parentText'])
        );
    }

    public function testUnscopedQuerySeesAllTenants()
    {
        // clientId=null (legacy) is not tenant-filtered: both 'shared' comments surface.
        $all = getPageComments('shared', false, null, false, null);
        $this->assertCount(2, $all);
    }

    public function testGetPagesScopedByClient()
    {
        $pagesA = getPages($this->clientA['id']);
        $this->assertCount(1, $pagesA);
        $this->assertSame('shared', $pagesA[0]['slug']);
    }

    public function testClientSettingReadsJsonAndBool()
    {
        $this->assertMultiple(
            fn () => $this->assertTrue(clientSettingBool($this->clientA, 'moderateComments', false)),
            fn () => $this->assertFalse(clientSettingBool($this->clientB, 'moderateComments', false)),
            // unknown key falls back to provided default
            fn () => $this->assertSame('x', clientSetting($this->clientB, 'nope', 'x'))
        );
    }

    public function testResolveFromRequestPrefersApiKeyThenOriginThenDefault()
    {
        $_SERVER['HTTP_X_CLIENT_KEY'] = $this->clientA['apiKey'];
        $this->assertSame($this->clientA['id'], resolveClientFromRequest()['id']);
        unset($_SERVER['HTTP_X_CLIENT_KEY']);

        $_SERVER['HTTP_ORIGIN'] = 'https://b.example';
        $this->assertSame($this->clientB['id'], resolveClientFromRequest()['id']);
        unset($_SERVER['HTTP_ORIGIN']);

        $this->assertSame('default', resolveClientFromRequest()['slug']);
    }

    /** The key wins over the slug, the slug header over ?client=, and both over the origin. */
    public function testResolveClientBySlugAndOrder()
    {
        $_SERVER['HTTP_ORIGIN'] = 'https://b.example';
        $_GET['client'] = ' ' . $this->clientA['slug'] . '! ';
        try {
            $this->assertSame($this->clientA['id'], resolveClientFromRequest()['id']);
            $_SERVER['HTTP_X_CLIENT_SLUG'] = $this->clientB['slug'];
            $this->assertSame($this->clientB['id'], resolveClientFromRequest()['id']);
            $_SERVER['HTTP_X_CLIENT_KEY'] = $this->clientA['apiKey'];
            $this->assertSame($this->clientA['id'], resolveClientFromRequest()['id']);
            $_SERVER['HTTP_X_CLIENT_KEY'] = 'no such key';
            $_SERVER['HTTP_X_CLIENT_SLUG'] = 'no-such-slug';
            $_SERVER['HTTP_ORIGIN'] = 'https://a.example.invalid';
            $this->assertSame('default', resolveClientFromRequest()['slug']);
        } finally {
            unset($_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_X_CLIENT_SLUG'], $_SERVER['HTTP_X_CLIENT_KEY'], $_GET['client']);
        }
    }
}
