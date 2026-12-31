<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/rate_limit.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

class rate_limit_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testAllowsUpToLimitThenBlocks()
    {
        $store = new ArrayCacheStore();
        $now = 1000;
        for ($i = 0; $i < 3; $i++) {
            $r = rate_limit_check($store, 'ip:1', 3, 60, $now);
            $this->assertTrue($r['allowed'], "hit $i should be allowed");
        }
        $r = rate_limit_check($store, 'ip:1', 3, 60, $now);
        $this->assertMultiple(
            fn () => $this->assertFalse($r['allowed']),
            fn () => $this->assertSame(0, $r['remaining']),
            fn () => $this->assertGreaterThan(0, $r['retry_after'])
        );
    }

    public function testRemainingCountsDown()
    {
        $store = new ArrayCacheStore();
        $r1 = rate_limit_check($store, 'k', 5, 60, 100);
        $this->assertSame(4, $r1['remaining']);
        $r2 = rate_limit_check($store, 'k', 5, 60, 100);
        $this->assertSame(3, $r2['remaining']);
    }

    public function testWindowResetsAfterExpiry()
    {
        $store = new ArrayCacheStore();
        rate_limit_check($store, 'k', 1, 60, 120);
        $blocked = rate_limit_check($store, 'k', 1, 60, 150); // still in window
        $this->assertFalse($blocked['allowed']);
        $fresh = rate_limit_check($store, 'k', 1, 60, 180); // window elapsed
        $this->assertTrue($fresh['allowed']);
    }

    public function testKeysAreIndependent()
    {
        $store = new ArrayCacheStore();
        rate_limit_check($store, 'a', 1, 60, 100);
        $b = rate_limit_check($store, 'b', 1, 60, 100);
        $this->assertTrue($b['allowed']);
    }

    public function testWaitMessageCountsMinutes()
    {
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('1 minute.', login_wait_message(40)),
            fn () => $this->assertStringContainsString('2 minutes.', login_wait_message(61))
        );
    }

    public function testWindowsFollowTheClock()
    {
        $hit = rate_limit_check(new ArrayCacheStore(), 'k', 1, 60, 130);
        $this->assertSame(180, $hit['reset']);
    }

    public function testNowhereToCountLetsVisitorsThrough()
    {
        $broken = new class extends ArrayCacheStore {
            public function add($key, $by, $seconds)
            {
                return false;
            }
        };
        // The files are used instead, so the limit still holds.
        $key = 'spare' . getmypid() . microtime();
        $this->assertMultiple(
            fn () => $this->assertTrue(rate_limit_check($broken, $key, 1, 60, 100)['allowed']),
            fn () => $this->assertFalse(rate_limit_check($broken, $key, 1, 60, 100)['allowed'])
        );
    }

    public function testForwardedAddressNeedsATrustedProxy()
    {
        $sent = array('REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7');
        $this->assertMultiple(
            fn () => $this->assertSame('203.0.113.9', request_address($sent, array())),
            fn () => $this->assertSame('203.0.113.9', request_address($sent, array('10.0.0.0/8'))),
            fn () => $this->assertSame('198.51.100.7', request_address($sent, array('203.0.113.0/24')))
        );
    }

    public function testAddressesAVisitorMakesUpAreNotUsed()
    {
        $sent = array('REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 198.51.100.7, 10.0.0.2');
        $this->assertSame('198.51.100.7', request_address($sent, array('10.0.0.0/8')));
        $sent['HTTP_X_FORWARDED_FOR'] = 'nonsense';
        $this->assertMultiple(
            fn () => $this->assertSame('10.0.0.1', request_address($sent, array('10.0.0.0/8'))),
            fn () => $this->assertSame('10.0.0.1', request_address(array('REMOTE_ADDR' => '::ffff:10.0.0.1'), array())),
            fn () => $this->assertSame('', request_address(array(), array('10.0.0.0/8')))
        );
    }

    public function testRanges()
    {
        $this->assertMultiple(
            fn () => $this->assertTrue(ip_in_list('10.1.2.3', array('192.0.2.1', '10.0.0.0/8'))),
            fn () => $this->assertTrue(ip_in_list('172.31.255.255', array('172.16.0.0/12'))),
            fn () => $this->assertFalse(ip_in_list('172.32.0.0', array('172.16.0.0/12'))),
            fn () => $this->assertTrue(ip_in_list('2001:db8:1::5', array('2001:db8::/32'))),
            fn () => $this->assertFalse(ip_in_list('2001:db9::1', array('2001:db8::/32'))),
            fn () => $this->assertFalse(ip_in_list('2001:db8::1', array('10.0.0.0/8')))
        );
    }

    public function testCleanProxies()
    {
        $this->assertMultiple(
            fn () => $this->assertSame('10.0.0.1, 2001:db8::/32', clean_proxies("10.0.0.1\n2001:db8::/32, 10.0.0.1")),
            fn () => $this->assertSame('', clean_proxies(' '))
        );
        foreach (array('proxy.example', '10.0.0.0/33', '10.0.0.0/0', '10.0.0.0/x') as $bad) {
            $this->assertFalse(clean_proxies($bad), $bad);
        }
    }

    public function testOneIpv6CustomerIsOneVisitor()
    {
        $before = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null;
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:aaaa::1';
        $this->assertSame('2001:db8:1:2::/64', visitor_address());
        $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
        $this->assertSame('198.51.100.7', visitor_address());
        if ($before === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $before;
        }
    }
}
