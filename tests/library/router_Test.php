<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/router.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

class router_Test extends TestCase
{
    use AssertMultipleTrait;

    /** @var Router */
    private $r;

    protected function setUp(): void
    {
        $this->r = new Router();
        $this->r->get('/v1/pages/{slug}/comments', function () { return 'list'; });
        $this->r->post('/v1/pages/{slug}/comments', function () { return 'create'; });
        $this->r->patch('/v1/comments/{id}', function () { return 'patch'; });
        $this->r->post('/v1/comments/{id}/vote', function () { return 'vote'; });
        $this->r->get('/v1/me', function () { return 'me'; });
    }

    public function testMatchesStaticRoute()
    {
        $m = $this->r->match('GET', '/v1/me');
        $this->assertNotNull($m);
        $this->assertMultiple(
            fn () => $this->assertSame('me', call_user_func($m['handler'], $m['params'])),
            fn () => $this->assertSame(array(), $m['params'])
        );
    }

    public function testExtractsSingleParam()
    {
        $m = $this->r->match('PATCH', '/v1/comments/abc123');
        $this->assertMultiple(
            fn () => $this->assertSame('abc123', $m['params']['id']),
            fn () => $this->assertSame('patch', call_user_func($m['handler'], $m['params']))
        );
    }

    public function testPageNameInTheQueryHasItsOwnRoute()
    {
        $this->r->get('/v1/pages/comments', function () { return 'by query'; });
        $m = $this->r->match('GET', '/v1/pages/comments');
        $this->assertSame('by query', call_user_func($m['handler'], $m['params']));
        // A page that is itself called "comments" is still reached by its path.
        $m = $this->r->match('GET', '/v1/pages/comments/comments');
        $this->assertSame('comments', $m['params']['slug']);
    }

    public function testExtractsNamedParamInMiddle()
    {
        $m = $this->r->match('GET', '/v1/pages/hello-world/comments');
        $this->assertSame('hello-world', $m['params']['slug']);
    }

    public function testUrlDecodesParams()
    {
        $m = $this->r->match('GET', '/v1/pages/a%2Fb/comments');
        $this->assertSame('a/b', $m['params']['slug']);
    }

    public function testTrailingSubResource()
    {
        $m = $this->r->match('POST', '/v1/comments/xyz/vote');
        $this->assertMultiple(
            fn () => $this->assertSame('xyz', $m['params']['id']),
            fn () => $this->assertSame('vote', call_user_func($m['handler'], $m['params']))
        );
    }

    public function testUnknownPathReturnsNull()
    {
        $this->assertNull($this->r->match('GET', '/v1/nope'));
    }

    public function testSegmentCountMustMatch()
    {
        $this->assertMultiple(
            fn () => $this->assertNull($this->r->match('GET', '/v1/pages/hello/comments/extra')),
            fn () => $this->assertNull($this->r->match('GET', '/v1/pages/hello'))
        );
    }

    public function testMethodMismatchReports405WithAllow()
    {
        $m = $this->r->match('DELETE', '/v1/me');
        $this->assertNotNull($m);
        $this->assertMultiple(
            fn () => $this->assertNull($m['handler']),
            fn () => $this->assertContains('GET', $m['allowed'])
        );
    }

    public function testMethodIsCaseInsensitive()
    {
        $m = $this->r->match('get', '/v1/me');
        $this->assertSame('me', call_user_func($m['handler'], $m['params']));
    }
}
