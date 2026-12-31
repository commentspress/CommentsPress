<?php
/**
 * Short-lived values shared between requests: the counters of the rate limiter
 * and the comments shown to visitors. Kept in Redis or Memcached when an admin
 * has set one up, otherwise in APCu, otherwise in files.
 *
 * Only strings and numbers are stored, and never anything secret, because other
 * accounts on a shared server may be able to read them.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

interface CacheStore
{
    /** @return string|null null when there is none */
    public function get($key);

    /** @return bool */
    public function set($key, $value, $seconds);

    /**
     * Add to a counter in one step, so requests that arrive together are all
     * counted. A counter that does not exist starts at 0.
     *
     * @return int|false the new count, false when the store failed
     */
    public function add($key, $by, $seconds);

    public function delete($key);
}

/**
 * Names this copy's values. Sites on one server can share a store, and two of
 * them may be in folders with the same path.
 */
function cache_scope()
{
    return substr(sha1(__DIR__ . (defined('SECRET') ? SECRET : '')), 0, 16);
}

/** The name a value is stored under. Hashed, since keys hold addresses. */
function cache_key($key)
{
    return 'cp_' . cache_scope() . '_' . sha1($key);
}

/** Lasts one request. For tests. */
class ArrayCacheStore implements CacheStore
{
    /** @var array<string,string> */
    private $data = array();

    public function get($key)
    {
        return isset($this->data[$key]) ? $this->data[$key] : null;
    }

    public function set($key, $value, $seconds)
    {
        $this->data[$key] = (string) $value;
        return true;
    }

    public function add($key, $by, $seconds)
    {
        $count = (int) $this->get($key) + $by;
        $this->set($key, $count, $seconds);
        return $count;
    }

    public function delete($key)
    {
        unset($this->data[$key]);
    }
}

class ApcuCacheStore implements CacheStore
{
    public function get($key)
    {
        $value = apcu_fetch(cache_key($key), $found);
        return $found ? (string) $value : null;
    }

    public function set($key, $value, $seconds)
    {
        return apcu_store(cache_key($key), (string) $value, $seconds);
    }

    public function add($key, $by, $seconds)
    {
        return apcu_inc(cache_key($key), $by, $done, $seconds);
    }

    public function delete($key)
    {
        apcu_delete(cache_key($key));
    }
}

/** One small file for each value: when it expires, a line break, the value. */
class FileCacheStore implements CacheStore
{
    /** @var string */
    private $dir;

    public function __construct($dir = null)
    {
        // A folder made by one system user cannot be written by another.
        $user = function_exists('posix_geteuid') ? '_' . posix_geteuid() : '';
        $this->dir = $dir ?: sys_get_temp_dir() . '/cp_cache_' . cache_scope() . $user;
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0700, true);
        }
    }

    public function get($key)
    {
        $file = @fopen($this->path($key), 'r');
        if (!$file) {
            return null;
        }
        flock($file, LOCK_SH);
        $value = $this->read($file);
        fclose($file);
        return $value;
    }

    public function set($key, $value, $seconds)
    {
        return $this->change($key, $seconds, function () use ($value) {
            return (string) $value;
        }) !== false;
    }

    public function add($key, $by, $seconds)
    {
        $count = $this->change($key, $seconds, function ($value) use ($by) {
            return (string) ((int) $value + $by);
        });
        return $count === false ? false : (int) $count;
    }

    public function delete($key)
    {
        @unlink($this->path($key));
    }

    /** Remove the files that have expired. */
    public function sweep()
    {
        foreach (glob($this->dir . '/*.cache') ?: array() as $path) {
            if (@filemtime($path) < time()) {
                @unlink($path);
            }
        }
    }

    private function path($key)
    {
        return $this->dir . '/' . sha1($key) . '.cache';
    }

    private function read($file)
    {
        $parts = explode("\n", (string) stream_get_contents($file), 2);
        return count($parts) === 2 && (int) $parts[0] > time() ? $parts[1] : null;
    }

    /** Hold the lock from the reading to the writing, so no other request comes in between. */
    private function change($key, $seconds, callable $next)
    {
        if (random_int(1, 200) === 1) {
            $this->sweep();
        }
        $path = $this->path($key);
        $file = @fopen($path, 'c+');
        if (!$file) {
            return false;
        }
        flock($file, LOCK_EX);
        $value = $next($this->read($file));
        $expires = time() + $seconds;
        $data = $expires . "\n" . $value;
        rewind($file);
        $saved = ftruncate($file, 0) && fwrite($file, $data) === strlen($data);
        fclose($file);
        // The time of the file says when it may go.
        @touch($path, $expires);
        return $saved ? $value : false;
    }
}

class RedisCacheStore implements CacheStore
{
    /** @var Redis */
    private $redis;

    public function __construct($redis)
    {
        $this->redis = $redis;
    }

    public function get($key)
    {
        return $this->attempt(function () use ($key) {
            $value = $this->redis->get(cache_key($key));
            return $value === false ? null : (string) $value;
        }, null);
    }

    public function set($key, $value, $seconds)
    {
        return $this->attempt(function () use ($key, $value, $seconds) {
            return (bool) $this->redis->setex(cache_key($key), $seconds, (string) $value);
        }, false);
    }

    public function add($key, $by, $seconds)
    {
        return $this->attempt(function () use ($key, $by, $seconds) {
            $name = cache_key($key);
            $answers = $this->redis->multi()->incrBy($name, $by)->expire($name, $seconds)->exec();
            return isset($answers[0]) && is_int($answers[0]) ? $answers[0] : false;
        }, false);
    }

    public function delete($key)
    {
        $this->attempt(function () use ($key) {
            return $this->redis->del(cache_key($key));
        }, false);
    }

    /** A server that goes away in the middle of a request must not end it. */
    private function attempt(callable $work, $failed)
    {
        try {
            return $work();
        } catch (\Throwable $e) {
            return $failed;
        }
    }
}

class MemcachedCacheStore implements CacheStore
{
    /** @var Memcached */
    private $server;

    public function __construct($server)
    {
        $this->server = $server;
    }

    public function get($key)
    {
        $value = $this->server->get(cache_key($key));
        return $value === false ? null : (string) $value;
    }

    public function set($key, $value, $seconds)
    {
        return $this->server->set(cache_key($key), (string) $value, $seconds);
    }

    public function add($key, $by, $seconds)
    {
        $name = cache_key($key);
        if ($by < 0) {
            $count = $this->server->decrement($name, -$by);
            return $count === false && $this->server->getResultCode() === Memcached::RES_NOTFOUND ? 0 : $count;
        }
        $count = $this->server->increment($name, $by);
        if ($count === false && $this->server->add($name, (string) $by, $seconds)) {
            return $by;
        }
        // Another request may have made the counter first.
        return $count === false ? $this->server->increment($name, $by) : $count;
    }

    public function delete($key)
    {
        $this->server->delete(cache_key($key));
    }
}

/** The stores an admin can choose, with the PHP extension each one needs. */
function cache_servers()
{
    return array(
        'redis' => array('label' => 'Redis', 'port' => 6379, 'class' => 'Redis'),
        'memcached' => array('label' => 'Memcached', 'port' => 11211, 'class' => 'Memcached'),
    );
}

/**
 * Split a typed address: a socket such as /home/me/redis.sock, or a host with
 * or without a port.
 *
 * @return array{0:string,1:int}|null null when it is neither
 */
function cache_address($typed, $port)
{
    $typed = trim((string) $typed);
    if (preg_match('#^/[^\s:]+$#', $typed)) {
        return array($typed, 0);
    }
    if (preg_match('#^((?:tls://)?[a-z0-9._-]+|\[[0-9a-f:]+\])(?::(\d{1,5}))?$#i', $typed, $found)) {
        return array($found[1], isset($found[2]) ? (int) $found[2] : $port);
    }
    return null;
}

/**
 * Connect to Redis or Memcached and check that it stores something.
 *
 * @throws RuntimeException with a reason to show an admin
 */
function cache_connect($driver, $server, $password = '')
{
    $known = cache_servers();
    if (!isset($known[$driver])) {
        throw new RuntimeException('Choose Redis or Memcached.');
    }
    $label = $known[$driver]['label'];
    if (!class_exists($known[$driver]['class'])) {
        throw new RuntimeException('PHP on this server does not have the ' . $driver . ' extension.');
    }
    $address = cache_address($server, $known[$driver]['port']);
    if ($address === null) {
        throw new RuntimeException('Enter an address such as 127.0.0.1:' . $known[$driver]['port'] . ', or the path of a socket.');
    }
    // Half a second: a server that is slower than this costs more than it saves.
    if ($driver === 'redis') {
        try {
            $redis = new Redis();
            if (!@$redis->connect($address[0], $address[1], 0.5)) {
                throw new RuntimeException('no answer');
            }
            $redis->setOption(Redis::OPT_READ_TIMEOUT, 0.5);
            if ($password !== '') {
                $redis->auth($password);
            }
        } catch (\Throwable $e) {
            throw new RuntimeException($label . ' did not let us in at ' . $server . ' (' . $e->getMessage() . ').');
        }
        $store = new RedisCacheStore($redis);
    } else {
        $memcached = new Memcached();
        $memcached->setOptions(array(
            Memcached::OPT_CONNECT_TIMEOUT => 500,
            Memcached::OPT_SEND_TIMEOUT => 500000,
            Memcached::OPT_RECV_TIMEOUT => 500000,
            Memcached::OPT_POLL_TIMEOUT => 500,
        ));
        $memcached->addServer($address[0], $address[1]);
        $store = new MemcachedCacheStore($memcached);
    }
    if (!$store->set('check', '1', 10) || $store->get('check') !== '1') {
        throw new RuntimeException($label . ' at ' . $server . ' does not store anything. It may want a password.');
    }
    return $store;
}

/** The store that needs no setting up. */
function cache_local_store()
{
    return function_exists('apcu_enabled') && apcu_enabled() ? new ApcuCacheStore() : new FileCacheStore();
}

/** Where the values are kept right now, for the settings page. */
function cache_status()
{
    $store = cache_store();
    if ($store instanceof RedisCacheStore || $store instanceof MemcachedCacheStore) {
        return 'They are in ' . ($store instanceof RedisCacheStore ? 'Redis' : 'Memcached') . ' now.';
    }
    $row = getConfigData('cache_driver');
    return ($row && $row['data'] !== '' ? 'The server below does not answer, so they are in ' : 'They are in ')
        . ($store instanceof ApcuCacheStore ? "PHP's own memory" : 'files') . ' now.';
}

/** The store this install uses, the same one for the whole request. */
function cache_store()
{
    static $store = null;
    if ($store !== null) {
        return $store;
    }
    $setting = function ($name) {
        $row = function_exists('getConfigData') ? getConfigData($name) : false;
        return $row ? (string) $row['data'] : '';
    };
    $store = cache_local_store();
    $driver = $setting('cache_driver');
    // After a failure the server gets half a minute, so visitors do not all wait for it.
    if ($driver !== '' && $store->get('server-down') === null) {
        try {
            $store = cache_connect($driver, $setting('cache_server'), $setting('cache_password'));
        } catch (\Throwable $e) {
            $store->set('server-down', '1', 30);
            error_log('CommentsPress cache: ' . $e->getMessage());
        }
    }
    return $store;
}
