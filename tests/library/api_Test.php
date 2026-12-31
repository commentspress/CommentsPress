<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/api.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the pure REST helpers (pagination, depth pruning, sorting,
 * token issue/refresh). No HTTP or DB.
 */
class api_Test extends TestCase
{
    use AssertMultipleTrait;

    private function tree()
    {
        // 3 top-level; first has nested children 2 deep
        return array(
            array('id' => 'a', 'created_at' => '2026-01-01', 'children' => array(
                array('id' => 'a1', 'created_at' => '2026-01-02', 'children' => array(
                    array('id' => 'a1x', 'created_at' => '2026-01-03'),
                )),
            )),
            array('id' => 'b', 'created_at' => '2026-01-05'),
            array('id' => 'c', 'created_at' => '2026-01-04'),
        );
    }

    public function testPageNameComesFromThePathOrTheQuery()
    {
        $_GET['slug'] = '/2026/12/my-post/?p=1';
        $fromQuery = api_page_slug(array());
        $fromPath = api_page_slug(array('slug' => 'hello'));
        unset($_GET['slug']);
        $this->assertMultiple(
            fn () => $this->assertSame('/2026/12/my-post/?p=1', $fromQuery),
            fn () => $this->assertSame('hello', $fromPath)
        );
    }

    public function testPaginateSlicesAndReportsTotal()
    {
        $all = array(1, 2, 3, 4, 5);
        $p = api_paginate($all, 2, 2);
        $this->assertMultiple(
            fn () => $this->assertSame(array(3, 4), $p['items']),
            fn () => $this->assertSame(5, $p['total']),
            fn () => $this->assertSame(2, $p['page'])
        );
    }

    public function testPaginateClampsPageToMinimum()
    {
        $p = api_paginate(array(1, 2, 3), 0, 2);
        $this->assertMultiple(
            fn () => $this->assertSame(1, $p['page']),
            fn () => $this->assertSame(array(1, 2), $p['items'])
        );
    }

    public function testACommentHasOneSetOfNamesAndRealTypes()
    {
        $row = array('id' => 'a', 'commentText' => 'Hi', 'parentId' => null, 'displayName' => 'Ana', 'approved' => '0', 'held' => false, 'created_at' => 'x');
        $comment = api_comment($row + array('pageid' => 'p', 'children' => array(array('id' => 'b', 'commentText' => 'Yo', 'approved' => null))));
        $this->assertMultiple(
            fn () => $this->assertSame(array(
                'id' => 'a', 'body' => 'Hi', 'parent_id' => null, 'display_name' => 'Ana', 'approved' => false, 'held' => false, 'created_at' => 'x',
                'children' => array(array('id' => 'b', 'body' => 'Yo', 'approved' => null)),
            ), $comment),
            fn () => $this->assertSame(
                array('id' => 'u', 'display_name' => 'Ana', 'email' => 'a@example.com', 'client_level' => 3),
                api_user(array('id' => 'u', 'displayName' => 'Ana', 'email' => 'a@example.com', 'clientLevel' => '3', 'password' => 'hash'))
            ),
            fn () => $this->assertSame(
                array('id' => 7, 'message' => 'Hi', 'from_moderator' => true, 'created_at' => 'x'),
                api_message(array('id' => '7', 'message' => 'Hi', 'userId' => 'u', 'created_at' => 'x'))
            )
        );
    }

    public function testStoredYesAndNoBecomeBooleans()
    {
        foreach (array('1', 1, 'true', true) as $yes) {
            $this->assertTrue(api_bool($yes));
        }
        foreach (array('0', 0, 'false', false, '') as $no) {
            $this->assertFalse(api_bool($no));
        }
        $this->assertNull(api_bool(null));
    }

    public function testListEnvelopeMeta()
    {
        $env = api_list(array('x'), 5, 1, 2);
        $this->assertMultiple(
            fn () => $this->assertSame(5, $env['meta']['total']),
            fn () => $this->assertSame(3, $env['meta']['total_pages']),
            fn () => $this->assertSame(2, $env['meta']['per_page'])
        );
    }

    public function testPruneDepthZeroDropsAllChildren()
    {
        $pruned = api_prune_depth($this->tree(), 0);
        $this->assertArrayNotHasKey('children', $pruned[0]);
    }

    public function testPruneDepthOneKeepsFirstLevelChildrenOnly()
    {
        $pruned = api_prune_depth($this->tree(), 1);
        $this->assertMultiple(
            fn () => $this->assertArrayHasKey('children', $pruned[0]),
            // grandchild pruned
            fn () => $this->assertArrayNotHasKey('children', $pruned[0]['children'][0])
        );
    }

    public function testPruneDepthNullIsUnlimited()
    {
        $pruned = api_prune_depth($this->tree(), null);
        $this->assertArrayHasKey('children', $pruned[0]['children'][0]);
    }

    public function testSortNewestFirst()
    {
        $sorted = api_sort_tree($this->tree(), 'newest');
        $this->assertMultiple(
            fn () => $this->assertSame('b', $sorted[0]['id']), // 2026-01-05 is newest
            fn () => $this->assertSame('a', $sorted[2]['id'])
        );
    }

    public function testSortOldestFirst()
    {
        $sorted = api_sort_tree($this->tree(), 'oldest');
        $this->assertMultiple(
            fn () => $this->assertSame('a', $sorted[0]['id']),
            fn () => $this->assertSame('b', $sorted[2]['id'])
        );
    }

    public function testIssueTokensProducesDistinctAccessAndRefresh()
    {
        $tokens = cp_issue_tokens(array('id' => 'u1', 'email' => 'x@y.com'), 'secret');
        $this->assertMultiple(
            fn () => $this->assertArrayHasKey('access_token', $tokens),
            fn () => $this->assertArrayHasKey('refresh_token', $tokens),
            fn () => $this->assertSame('Bearer', $tokens['token_type']),
            fn () => $this->assertNotSame($tokens['access_token'], $tokens['refresh_token'])
        );
    }

    public function testRefreshTokenDecodesAndAccessTokenRejected()
    {
        $tokens = cp_issue_tokens(array('id' => 'u1', 'email' => 'x@y.com'), 'secret');
        $payload = cp_decode_refresh($tokens['refresh_token'], 'secret');
        $this->assertNotNull($payload);
        $this->assertMultiple(
            fn () => $this->assertSame('x@y.com', $payload['email']),
            // an access token is not a valid refresh token
            fn () => $this->assertNull(cp_decode_refresh($tokens['access_token'], 'secret'))
        );
    }

    public function testRefreshRejectsWrongSecretAndGarbage()
    {
        $tokens = cp_issue_tokens(array('id' => 'u1', 'email' => 'x@y.com'), 'secret');
        $this->assertMultiple(
            fn () => $this->assertNull(cp_decode_refresh($tokens['refresh_token'], 'other-secret')),
            fn () => $this->assertNull(cp_decode_refresh('not-a-token', 'secret')),
            fn () => $this->assertNull(cp_decode_refresh('', 'secret'))
        );
    }
}
