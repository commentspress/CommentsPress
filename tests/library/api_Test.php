<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/api.php';

use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the pure REST helpers (pagination, depth pruning, sorting,
 * token issue/refresh). No HTTP or DB.
 */
class api_Test extends TestCase
{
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
        $this->assertSame('/2026/12/my-post/?p=1', $fromQuery);
        $this->assertSame('hello', $fromPath);
    }

    public function testPaginateSlicesAndReportsTotal()
    {
        $all = array(1, 2, 3, 4, 5);
        $p = api_paginate($all, 2, 2);
        $this->assertSame(array(3, 4), $p['items']);
        $this->assertSame(5, $p['total']);
        $this->assertSame(2, $p['page']);
    }

    public function testPaginateClampsPageToMinimum()
    {
        $p = api_paginate(array(1, 2, 3), 0, 2);
        $this->assertSame(1, $p['page']);
        $this->assertSame(array(1, 2), $p['items']);
    }

    public function testListEnvelopeMeta()
    {
        $env = api_list(array('x'), 5, 1, 2);
        $this->assertSame(5, $env['meta']['total']);
        $this->assertSame(3, $env['meta']['total_pages']);
        $this->assertSame(2, $env['meta']['per_page']);
    }

    public function testPruneDepthZeroDropsAllChildren()
    {
        $pruned = api_prune_depth($this->tree(), 0);
        $this->assertArrayNotHasKey('children', $pruned[0]);
    }

    public function testPruneDepthOneKeepsFirstLevelChildrenOnly()
    {
        $pruned = api_prune_depth($this->tree(), 1);
        $this->assertArrayHasKey('children', $pruned[0]);
        // grandchild pruned
        $this->assertArrayNotHasKey('children', $pruned[0]['children'][0]);
    }

    public function testPruneDepthNullIsUnlimited()
    {
        $pruned = api_prune_depth($this->tree(), null);
        $this->assertArrayHasKey('children', $pruned[0]['children'][0]);
    }

    public function testSortNewestFirst()
    {
        $sorted = api_sort_tree($this->tree(), 'newest');
        $this->assertSame('b', $sorted[0]['id']); // 2026-01-05 is newest
        $this->assertSame('a', $sorted[2]['id']);
    }

    public function testSortOldestFirst()
    {
        $sorted = api_sort_tree($this->tree(), 'oldest');
        $this->assertSame('a', $sorted[0]['id']);
        $this->assertSame('b', $sorted[2]['id']);
    }

    public function testIssueTokensProducesDistinctAccessAndRefresh()
    {
        $tokens = cp_issue_tokens(array('id' => 'u1', 'email' => 'x@y.com'), 'secret');
        $this->assertArrayHasKey('access_token', $tokens);
        $this->assertArrayHasKey('refresh_token', $tokens);
        $this->assertSame('Bearer', $tokens['token_type']);
        $this->assertNotSame($tokens['access_token'], $tokens['refresh_token']);
    }

    public function testRefreshTokenDecodesAndAccessTokenRejected()
    {
        $tokens = cp_issue_tokens(array('id' => 'u1', 'email' => 'x@y.com'), 'secret');
        $payload = cp_decode_refresh($tokens['refresh_token'], 'secret');
        $this->assertNotNull($payload);
        $this->assertSame('x@y.com', $payload['email']);
        // an access token is not a valid refresh token
        $this->assertNull(cp_decode_refresh($tokens['access_token'], 'secret'));
    }

    public function testRefreshRejectsWrongSecretAndGarbage()
    {
        $tokens = cp_issue_tokens(array('id' => 'u1', 'email' => 'x@y.com'), 'secret');
        $this->assertNull(cp_decode_refresh($tokens['refresh_token'], 'other-secret'));
        $this->assertNull(cp_decode_refresh('not-a-token', 'secret'));
        $this->assertNull(cp_decode_refresh('', 'secret'));
    }
}
