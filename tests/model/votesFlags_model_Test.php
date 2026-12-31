<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/reviews-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Exercises voteComment/flagComment against a real SQLite database built from
 * sql/schema/sqlite.sql (the testing connection's inline schema omits the
 * commentVotes/flaggedComment tables). The DB is injected via the
 * $GLOBALS['acme_test_db'] hook that connections.php honors in testing mode.
 */
class votesFlags_model_Test extends TestCase
{
    use AssertMultipleTrait;

    /** @var mixed */
    private $previous;
    /** @var PDO */
    private $db;
    private $userId = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private $user2  = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private $pageId = 'cccccccccccccccccccccccccccccccc';
    private $commentId = 'dddddddddddddddddddddddddddddddd';

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite not available');
        }
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // load the real schema
        $content = file_get_contents(dirname(__DIR__, 2) . '/sql/schema/sqlite.sql');
        $commands = '';
        foreach (explode("\n", $content) as $line) {
            $line = trim($line);
            if ($line !== '' && substr($line, 0, 2) !== '--') {
                $commands .= $line . "\n";
            }
        }
        foreach (explode(';', $commands) as $sql) {
            $sql = trim($sql);
            if ($sql !== '') {
                $this->db->exec($sql);
            }
        }
        // seed users, page, comment
        $this->db->exec("INSERT INTO users (id, email, displayName, password, clientLevel) VALUES ('{$this->userId}','u1@x.com','U1','x','1')");
        $this->db->exec("INSERT INTO users (id, email, displayName, password, clientLevel) VALUES ('{$this->user2}','u2@x.com','U2','x','1')");
        $this->db->exec("INSERT INTO pages (id, slug, lockedComments) VALUES ('{$this->pageId}','p',0)");
        $this->db->exec("INSERT INTO comments (id, commentText, userId, pageId) VALUES ('{$this->commentId}','hi','{$this->userId}','{$this->pageId}')");

        $this->previous = isset($GLOBALS['acme_test_db']) ? $GLOBALS['acme_test_db'] : null;
        $GLOBALS['acme_test_db'] = $this->db;
    }

    protected function tearDown(): void
    {
        // Restore whatever connection was in place so other test classes are unaffected.
        if ($this->previous !== null) {
            $GLOBALS['acme_test_db'] = $this->previous;
        } else {
            unset($GLOBALS['acme_test_db']);
        }
    }

    public function testVoteInsertsAndReturnsScore()
    {
        $score = voteComment($this->commentId, $this->userId, 1);
        $this->assertMultiple(
            fn () => $this->assertSame(1, $score),
            fn () => $this->assertSame(1, getCommentVoteScore($this->commentId))
        );
    }

    public function testChangingVoteUpdatesRatherThanDuplicates()
    {
        voteComment($this->commentId, $this->userId, 1);
        $score = voteComment($this->commentId, $this->userId, -1);
        $this->assertSame(-1, $score);
        $count = (int) $this->db->query("SELECT COUNT(*) FROM commentVotes WHERE commentId='{$this->commentId}'")->fetchColumn();
        $this->assertSame(1, $count, 'one row per user per comment');
    }

    public function testScoreAggregatesAcrossUsers()
    {
        voteComment($this->commentId, $this->userId, 1);
        voteComment($this->commentId, $this->user2, 1);
        $this->assertSame(2, getCommentVoteScore($this->commentId));
    }

    public function testFlagInserts()
    {
        $rows = flagComment($this->commentId, $this->userId, 'spammy', 'spam');
        $this->assertSame(1, $rows);
        $type = $this->db->query("SELECT type FROM flaggedComment WHERE commentId='{$this->commentId}'")->fetchColumn();
        $this->assertSame('spam', $type);
    }

    public function testFlagCoercesInvalidType()
    {
        flagComment($this->commentId, $this->userId, 'bad', 'nonsense');
        $type = $this->db->query("SELECT type FROM flaggedComment WHERE commentId='{$this->commentId}'")->fetchColumn();
        $this->assertSame('spam', $type);
    }

    public function testFlagAcceptsOffensive()
    {
        flagComment($this->commentId, $this->user2, 'rude', 'offensive');
        $type = $this->db->query("SELECT type FROM flaggedComment WHERE userId='{$this->user2}'")->fetchColumn();
        $this->assertSame('offensive', $type);
    }
}
