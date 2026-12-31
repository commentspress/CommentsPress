<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/rate_limit.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Every store has to behave the same. Redis, Memcached and APCu are tested where
 * they are: set REDIS_SERVER and MEMCACHED_SERVER to an address.
 */
class cache_Test extends TestCase
{
    use AssertMultipleTrait;

    /** @var string */
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/cp_cache_test_' . getmypid();
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: array());
        @rmdir($this->dir);
    }

    private function stores()
    {
        $stores = array('array' => new ArrayCacheStore(), 'files' => new FileCacheStore($this->dir));
        if (function_exists('apcu_enabled') && apcu_enabled()) {
            $stores['apcu'] = new ApcuCacheStore();
        }
        foreach (array('redis' => 'REDIS_SERVER', 'memcached' => 'MEMCACHED_SERVER') as $driver => $variable) {
            if (getenv($variable)) {
                $stores[$driver] = cache_connect($driver, getenv($variable));
            }
        }
        return $stores;
    }

    public function testEveryStoreKeepsAndCounts()
    {
        foreach ($this->stores() as $name => $store) {
            $key = 'k' . bin2hex(random_bytes(6));
            $this->assertMultiple(
                fn () => $this->assertNull($store->get($key), $name),
                fn () => $this->assertTrue($store->set($key, "a\nb", 60), $name),
                fn () => $this->assertSame("a\nb", $store->get($key), $name)
            );
            $store->delete($key);
            $this->assertMultiple(
                fn () => $this->assertNull($store->get($key), $name),
                fn () => $this->assertSame(1, $store->add($key, 1, 60), $name),
                fn () => $this->assertSame(2, $store->add($key, 1, 60), $name),
                fn () => $this->assertSame(1, $store->add($key, -1, 60), $name),
                fn () => $this->assertSame('1', $store->get($key), $name)
            );
        }
    }

    public function testValuesExpire()
    {
        $stores = $this->stores();
        unset($stores['array'], $stores['apcu']); // APCu keeps the time of the request in a command
        $key = 'k' . bin2hex(random_bytes(6));
        foreach ($stores as $store) {
            $store->set($key, 'x', 1);
            $store->add($key . 'n', 5, 1);
        }
        sleep(3);
        foreach ($stores as $name => $store) {
            $this->assertMultiple(
                fn () => $this->assertNull($store->get($key), $name),
                fn () => $this->assertSame(1, $store->add($key . 'n', 1, 60), $name)
            );
        }
    }

    public function testExpiredFilesAreRemoved()
    {
        $store = new FileCacheStore($this->dir);
        $store->set('old', 'x', -5);
        $store->set('new', 'x', 60);
        $store->sweep();
        $this->assertMultiple(
            fn () => $this->assertCount(1, glob($this->dir . '/*')),
            fn () => $this->assertSame('x', $store->get('new'))
        );
    }

    /** Eight processes that hit the same limit at the same moment. */
    public function testRequestsThatArriveTogetherAreAllCounted()
    {
        $code = 'define("APP_INIT", true); require $argv[1]; $s = new FileCacheStore($argv[2]); $n = 0;'
            . 'while (microtime(true) < (float) $argv[3]) {}'
            . 'for ($i = 0; $i < 25; $i++) { $n += (int) rate_limit_check($s, "k", 60, 3600)["allowed"]; } echo $n;';
        $start = (string) (microtime(true) + 1);
        $processes = array();
        for ($i = 0; $i < 8; $i++) {
            $processes[] = popen(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, '-r', str_replace('"', "'", $code), '--', dirname(__DIR__, 2) . '/library/rate_limit.php', $this->dir, $start))), 'r');
        }
        $allowed = 0;
        foreach ($processes as $process) {
            $allowed += (int) stream_get_contents($process);
            pclose($process);
        }
        $this->assertSame(60, $allowed);
    }

    public function testAddresses()
    {
        $this->assertMultiple(
            fn () => $this->assertSame(array('127.0.0.1', 6379), cache_address(' 127.0.0.1 ', 6379)),
            fn () => $this->assertSame(array('cache.example', 7000), cache_address('cache.example:7000', 6379)),
            fn () => $this->assertSame(array('/home/me/redis.sock', 0), cache_address('/home/me/redis.sock', 6379)),
            fn () => $this->assertSame(array('[::1]', 6379), cache_address('[::1]:6379', 11211)),
            fn () => $this->assertNull(cache_address('', 6379)),
            fn () => $this->assertNull(cache_address('http://example.com/', 6379))
        );
    }

    public function testAServerThatDoesNotAnswerIsRefused()
    {
        $this->expectException(RuntimeException::class);
        cache_connect('redis', '127.0.0.1:1');
    }
}
