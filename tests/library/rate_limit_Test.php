<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/rate_limit.php';

use PHPUnit\Framework\TestCase;

class rate_limit_Test extends TestCase
{
    public function testAllowsUpToLimitThenBlocks()
    {
        $store = new ArrayRateLimitStore();
        $now = 1000;
        for ($i = 0; $i < 3; $i++) {
            $r = rate_limit_check($store, 'ip:1', 3, 60, $now);
            $this->assertTrue($r['allowed'], "hit $i should be allowed");
        }
        $r = rate_limit_check($store, 'ip:1', 3, 60, $now);
        $this->assertFalse($r['allowed']);
        $this->assertSame(0, $r['remaining']);
        $this->assertGreaterThan(0, $r['retry_after']);
    }

    public function testRemainingCountsDown()
    {
        $store = new ArrayRateLimitStore();
        $r1 = rate_limit_check($store, 'k', 5, 60, 100);
        $this->assertSame(4, $r1['remaining']);
        $r2 = rate_limit_check($store, 'k', 5, 60, 100);
        $this->assertSame(3, $r2['remaining']);
    }

    public function testWindowResetsAfterExpiry()
    {
        $store = new ArrayRateLimitStore();
        rate_limit_check($store, 'k', 1, 60, 100);
        $blocked = rate_limit_check($store, 'k', 1, 60, 130); // still in window
        $this->assertFalse($blocked['allowed']);
        $fresh = rate_limit_check($store, 'k', 1, 60, 200); // window elapsed
        $this->assertTrue($fresh['allowed']);
    }

    public function testKeysAreIndependent()
    {
        $store = new ArrayRateLimitStore();
        rate_limit_check($store, 'a', 1, 60, 100);
        $b = rate_limit_check($store, 'b', 1, 60, 100);
        $this->assertTrue($b['allowed']);
    }

    public function testEachCopyKeepsItsOwnCounters()
    {
        new FileRateLimitStore();
        $this->assertDirectoryExists(sys_get_temp_dir() . '/cp_ratelimit_' . rate_limit_scope());
        $this->assertSame(substr(sha1(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'library'), 0, 12), rate_limit_scope());
    }

    public function testWaitMessageCountsMinutes()
    {
        $this->assertStringContainsString('1 minute.', login_wait_message(40));
        $this->assertStringContainsString('2 minutes.', login_wait_message(61));
    }

    public function testFileStoreRoundTrips()
    {
        $dir = sys_get_temp_dir() . '/cp_rl_test_' . getmypid();
        $store = new FileRateLimitStore($dir);
        $r1 = rate_limit_check($store, 'x', 2, 60, 100);
        $this->assertTrue($r1['allowed']);
        $r2 = rate_limit_check($store, 'x', 2, 60, 100);
        $r3 = rate_limit_check($store, 'x', 2, 60, 100);
        $this->assertFalse($r3['allowed']);
        // cleanup
        array_map('unlink', glob($dir . '/*.json'));
        @rmdir($dir);
    }
}
