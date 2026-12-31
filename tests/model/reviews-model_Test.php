<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
// $GLOBALS['root'] = "";
// run sql files
require_once 'config/connections.php';
require_once 'library/functions.php';
require_once 'model/reviews-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

class reviews_modelTest extends TestCase
{
    use AssertMultipleTrait;

    // protected $Average;

    public function setUp(): void
    {
        // $this->Average = new Average();
    }

    public function testPageComments()
    {
        $slug = "test";
        $moderatedComments = false;
        $isAdmin = true;
        $userId = null;
        $result = getPageComments($slug, $moderatedComments, $userId, $isAdmin);
        // $expected = array();
        // $this->assertEquals($expected, $comments);
        $this->assertEquals(6, count($result));
        // $this->assertEquals('[]',json_encode($result));
    }

    public function testgetPageStatus()
    {
        $slug = "test";
        $result = getPageStatus($slug);
        $result['id'] = null;
        $expected = array(
            'manualPages' => 'false',
            'unlimitedReplies' => 'false',
            'id' => null,
            'deletedAt' => null,
            'lockedComments' => '0',
            'moderateComments' => 'false'
        );
        $this->assertEquals($expected, $result);
    }

    public function testUserReviewsAreFoundByUserId()
    {
        $db = acmeConnect();
        $userId = $db->query('SELECT userId FROM comments')->fetchColumn();
        $rows = getUserReviews($userId);
        $this->assertNotEmpty($rows);
        $this->assertMultiple(
            fn () => $this->assertArrayHasKey('slug', $rows[0]),
            fn () => $this->assertSame(array(), getUserReviews('no-such-user'))
        );
    }

    public function testACommentHasTheSameKeysOnEveryDatabase()
    {
        $id = acmeConnect()->query('SELECT id FROM comments WHERE deleted_at IS NULL')->fetchColumn();
        foreach (array('commentText', 'userId', 'parentId') as $key) {
            $this->assertMultiple(
                fn () => $this->assertArrayHasKey($key, getComment($id)),
                fn () => $this->assertArrayHasKey($key, getReview($id))
            );
        }
        $this->assertArrayHasKey('pageId', getComment($id));
    }
}
