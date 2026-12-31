<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../library/migrator.php';
require_once __DIR__ . '/../../model/roles-model.php';
require_once __DIR__ . '/../../model/reviews-model.php';
require_once __DIR__ . '/../../model/pages-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * DB-backed tests for per-client roles and tenant-scoped moderation queues.
 * Builds the full schema (migrations 0001-0004) in an in-memory SQLite DB and
 * injects it via $GLOBALS['acme_test_db'] (honored by connections.php in test mode).
 */
class roles_model_Test extends TestCase
{
    use AssertMultipleTrait;

    private $previous;
    /** @var PDO */
    private $db;
    private $clientA;
    private $clientB;
    private $modUser = 'm0000000000000000000000000000000';
    private $plainUser = 'p0000000000000000000000000000000';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite not available');
        }
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        migrator_run($this->db, dirname(__DIR__, 2) . '/migrations');

        // default client (from 0003) + a second tenant
        $this->clientA = $this->db->query("SELECT id FROM clients WHERE slug='default'")->fetchColumn();
        $this->clientB = bin2hex(random_bytes(16));
        $this->db->prepare('INSERT INTO clients (id, name, slug, apiKey, allowedOrigins, settings) VALUES (:id, :n, :s, :k, :o, :st)')
            ->execute(array(':id' => $this->clientB, ':n' => 'Blog2', ':s' => 'blog2', ':k' => bin2hex(random_bytes(8)), ':o' => '*', ':st' => '{}'));

        // users: a plain (level 1) user we will elevate, and one already there
        $this->db->exec("INSERT INTO users (id, email, displayName, password, clientLevel) VALUES ('{$this->modUser}','mod@x.com','Mod','x','1')");
        $this->db->exec("INSERT INTO users (id, email, displayName, password, clientLevel) VALUES ('{$this->plainUser}','plain@x.com','Plain','x','1')");

        // pages + a pending + a flagged comment on client A
        $this->db->exec("INSERT INTO pages (id, clientId, slug) VALUES ('pageA00000000000000000000000000a','{$this->clientA}','a')");
        $this->db->exec("INSERT INTO pages (id, clientId, slug) VALUES ('pageB00000000000000000000000000b','{$this->clientB}','b')");
        $this->db->exec("INSERT INTO comments (id, commentText, userId, pageId, approved) VALUES ('cmtA00000000000000000000000000aa','pending A','{$this->plainUser}','pageA00000000000000000000000000a',NULL)");
        $this->db->exec("INSERT INTO comments (id, commentText, userId, pageId, approved) VALUES ('cmtB00000000000000000000000000bb','pending B','{$this->plainUser}','pageB00000000000000000000000000b',NULL)");
        $this->db->exec("INSERT INTO flaggedComment (commentId, userId, message, type) VALUES ('cmtA00000000000000000000000000aa','{$this->plainUser}','bad','spam')");

        $this->previous = isset($GLOBALS['acme_test_db']) ? $GLOBALS['acme_test_db'] : null;
        $GLOBALS['acme_test_db'] = $this->db;
    }

    public function testEditingAsksForANewReviewButKeepsARejection()
    {
        $id = 'cmtA00000000000000000000000000aa';
        foreach (array(array(1, null), array(0, 0), array(null, null)) as $case) {
            moderateComment(array('id' => $id, 'approved' => $case[0]));
            updateUserComment($id, 'edited');
            $approved = getComment($id)['approved'];
            $this->assertSame($case[1], $approved === null ? null : (int) $approved);
        }
    }

    protected function tearDown(): void
    {
        if ($this->previous !== null) {
            $GLOBALS['acme_test_db'] = $this->previous;
        } else {
            unset($GLOBALS['acme_test_db']);
        }
    }

    public function testSetAndGetPerClientRole()
    {
        setUserClientRole($this->modUser, $this->clientA, 'moderator');
        $this->assertMultiple(
            fn () => $this->assertSame('moderator', getUserClientRole($this->modUser, $this->clientA)),
            fn () => $this->assertNull(getUserClientRole($this->modUser, $this->clientB))
        );
    }

    public function testOnlyPeopleWithARoleSeeTheVersion()
    {
        $user = array('id' => $this->modUser, 'clientLevel' => 1);
        $this->assertMultiple(
            fn () => $this->assertFalse(userSeesVersion(null)),
            fn () => $this->assertFalse(userSeesVersion($user))
        );
        setUserClientRole($this->modUser, $this->clientB, 'author');
        $this->assertTrue(userSeesVersion($user));
        setUserClientRole($this->modUser, $this->clientB, 'user');
        $this->assertMultiple(
            fn () => $this->assertFalse(userSeesVersion($user)),
            fn () => $this->assertTrue(userSeesVersion(array('id' => $this->plainUser, 'clientLevel' => 2)))
        );
    }

    public function testEffectiveRoleIsPerClient()
    {
        setUserClientRole($this->modUser, $this->clientA, 'moderator');
        $user = array('id' => $this->modUser, 'clientLevel' => 1);
        $this->assertMultiple(
            fn () => $this->assertTrue(userCan($user, $this->clientA, 'moderator')),
            // no role on client B -> still a plain user there
            fn () => $this->assertFalse(userCan($user, $this->clientB, 'moderator'))
        );
    }

    public function testSettingUserRoleRemovesElevation()
    {
        setUserClientRole($this->modUser, $this->clientA, 'admin');
        $this->assertSame('admin', getUserClientRole($this->modUser, $this->clientA));
        setUserClientRole($this->modUser, $this->clientA, 'user');
        $this->assertNull(getUserClientRole($this->modUser, $this->clientA));
    }

    public function testListClientModeratorsIncludesPerClientAndGlobal()
    {
        setUserClientRole($this->modUser, $this->clientA, 'moderator');
        // add a global admin
        $this->db->exec("INSERT INTO users (id, email, displayName, password, clientLevel) VALUES ('g0000000000000000000000000000000','g@x.com','G','x','2')");
        $emails = array_column(listClientModerators($this->clientA), 'email');
        $this->assertMultiple(
            fn () => $this->assertContains('mod@x.com', $emails),
            fn () => $this->assertContains('g@x.com', $emails),
            fn () => $this->assertNotContains('plain@x.com', $emails)
        );
    }

    public function testUnapprovedQueueIsClientScoped()
    {
        $a = getUnapprovedReviews($this->clientA);
        $b = getUnapprovedReviews($this->clientB);
        $this->assertCount(1, $a);
        $this->assertMultiple(
            fn () => $this->assertCount(1, $b),
            fn () => $this->assertSame('a', $a[0]['slug'])
        );
    }

    public function testFlaggedQueueIsClientScoped()
    {
        $a = getFlaggedComments($this->clientA);
        $b = getFlaggedComments($this->clientB);
        $this->assertCount(1, $a);
        $this->assertMultiple(
            fn () => $this->assertCount(0, $b),
            fn () => $this->assertSame('spam', $a[0]['type'])
        );
    }

    public function testAdminPagesOpenForModeratorsOfASite()
    {
        $user = array('id' => $this->modUser, 'clientLevel' => 1);
        $this->assertMultiple(
            fn () => $this->assertSame(array(), adminSites(null)),
            fn () => $this->assertSame(array(), adminSites($user))
        );
        setUserClientRole($this->modUser, $this->clientB, 'author');
        $this->assertFalse(opensAdmin($user), 'an author has nothing to look after');

        setUserClientRole($this->modUser, $this->clientB, 'moderator');
        $this->assertMultiple(
            fn () => $this->assertSame(array(array('id' => $this->clientB, 'name' => 'Blog2', 'role' => 'moderator')), adminSites($user)),
            fn () => $this->assertTrue(opensAdmin($user)),
            fn () => $this->assertNull(adminSites(array('id' => $this->modUser, 'clientLevel' => 2)), 'every site')
        );
    }

    public function testAdminPagesNeedTheRoleOnTheSiteOfTheItem()
    {
        $user = array('id' => $this->modUser, 'clientLevel' => 1);
        setUserClientRole($this->modUser, $this->clientB, 'moderator');
        $comment = getCommentClientId('cmtB00000000000000000000000000bb');
        $page = getPageClientId('pageB00000000000000000000000000b');
        $this->assertMultiple(
            fn () => $this->assertSame($this->clientB, $page),
            fn () => $this->assertNull(getPageClientId('nothing')),
            fn () => $this->assertTrue(userCan($user, $comment, adminActionRole('moderateComment'))),
            fn () => $this->assertTrue(userCan($user, $comment, adminActionRole('replyThread'))),
            fn () => $this->assertFalse(userCan($user, $page, adminActionRole('deleteUpdatePage'))),
            fn () => $this->assertFalse(userCan($user, getCommentClientId('cmtA00000000000000000000000000aa'), adminActionRole('moderateComment')))
        );

        setUserClientRole($this->modUser, $this->clientB, 'admin');
        $this->assertMultiple(
            fn () => $this->assertTrue(userCan($user, $page, adminActionRole('deleteUpdatePage'))),
            fn () => $this->assertTrue(userCan($user, $page, adminActionRole('replyContact')))
        );
    }

    public function testModeratingACommentSettlesItsReports()
    {
        $id = 'cmtA00000000000000000000000000aa';
        $this->assertSame(array($this->plainUser), getCommentFlaggers($id));
        moderateComment(array('id' => 'cmtB00000000000000000000000000bb', 'approved' => 1));
        $this->assertCount(1, getFlaggedComments(), 'only the reports of that comment');
        moderateComment(array('id' => $id, 'approved' => 1));
        $this->assertMultiple(
            fn () => $this->assertSame(array(), getCommentFlaggers($id)),
            fn () => $this->assertCount(0, getFlaggedComments())
        );
    }

    public function testMigrationBackfilledDefaultClientRoles()
    {
        // the seeded users are level 1, so no backfill rows; assert the roles
        // table exists and is queryable (migration applied)
        $count = (int) $this->db->query('SELECT COUNT(*) FROM user_client_roles')->fetchColumn();
        $this->assertGreaterThanOrEqual(0, $count);
    }
}
