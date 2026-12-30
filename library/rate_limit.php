<?php
/**
 * Simple fixed-window rate limiter for the REST API.
 *
 * The counting logic is separated from storage via a small store interface so
 * it can be unit tested deterministically with an in-memory array store. In
 * production an APCu store is used when available, otherwise a file store under
 * the system temp dir.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

/**
 * Names this copy's counters. Sites on one server can share a temp dir, and a
 * folder made by one hosting account cannot be written by another.
 */
function rate_limit_scope()
{
    return substr(sha1(__DIR__), 0, 12);
}

interface RateLimitStore
{
    /** @return array{count:int,reset:int} current window state for $key */
    public function get($key);
    /** Persist window state. */
    public function set($key, array $state);
}

/** In-memory store — used by tests and single-request fallback. */
class ArrayRateLimitStore implements RateLimitStore
{
    /** @var array<string,array> */
    private $data = array();
    public function get($key)
    {
        return isset($this->data[$key]) ? $this->data[$key] : array('count' => 0, 'reset' => 0);
    }
    public function set($key, array $state)
    {
        $this->data[$key] = $state;
    }
}

/** APCu-backed store (shared across requests on one host). */
class ApcuRateLimitStore implements RateLimitStore
{
    public function get($key)
    {
        $v = apcu_fetch('rl_' . rate_limit_scope() . '_' . $key);
        return is_array($v) ? $v : array('count' => 0, 'reset' => 0);
    }
    public function set($key, array $state)
    {
        $ttl = max(1, $state['reset'] - time());
        apcu_store('rl_' . rate_limit_scope() . '_' . $key, $state, $ttl);
    }
}

/** File-backed store (works without extensions; good enough for small sites). */
class FileRateLimitStore implements RateLimitStore
{
    /** @var string */
    private $dir;
    public function __construct($dir = null)
    {
        $this->dir = $dir ?: (sys_get_temp_dir() . '/cp_ratelimit_' . rate_limit_scope());
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0700, true);
        }
    }
    private function path($key)
    {
        return $this->dir . '/' . sha1($key) . '.json';
    }
    public function get($key)
    {
        $p = $this->path($key);
        if (is_file($p)) {
            $v = json_decode((string) file_get_contents($p), true);
            if (is_array($v) && isset($v['count'], $v['reset'])) {
                return $v;
            }
        }
        return array('count' => 0, 'reset' => 0);
    }
    public function set($key, array $state)
    {
        @file_put_contents($this->path($key), json_encode($state), LOCK_EX);
    }
}

if (!function_exists('rate_limit_default_store')) {
    /** Choose the best available production store. */
    function rate_limit_default_store()
    {
        if (function_exists('apcu_enabled') && apcu_enabled()) {
            return new ApcuRateLimitStore();
        }
        return new FileRateLimitStore();
    }
}

if (!function_exists('rate_limit_check')) {
    /**
     * Register one hit against $key and report whether it is allowed.
     *
     * Fixed-window algorithm: the first hit starts a window of $windowSeconds;
     * up to $limit hits are allowed within it; the window then resets.
     *
     * @param RateLimitStore $store
     * @param string         $key           identity (e.g. "ip:1.2.3.4")
     * @param int            $limit         max hits per window
     * @param int            $windowSeconds window length
     * @param int|null       $now           current unix time (injectable for tests)
     * @return array{allowed:bool,remaining:int,limit:int,reset:int,retry_after:int}
     */
    function rate_limit_check(RateLimitStore $store, $key, $limit, $windowSeconds, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $limit = max(1, (int) $limit);
        $windowSeconds = max(1, (int) $windowSeconds);

        $state = $store->get($key);
        if (empty($state['reset']) || $now >= $state['reset']) {
            // start a fresh window
            $state = array('count' => 0, 'reset' => $now + $windowSeconds);
        }
        $state['count']++;
        $store->set($key, $state);

        $allowed = $state['count'] <= $limit;
        $remaining = max(0, $limit - $state['count']);
        return array(
            'allowed'     => $allowed,
            'remaining'   => $remaining,
            'limit'       => $limit,
            'reset'       => $state['reset'],
            'retry_after' => $allowed ? 0 : max(1, $state['reset'] - $now),
        );
    }
}

if (!function_exists('login_wait')) {
    /**
     * Sign-in limits per 15 minutes: 10 wrong passwords for one account from
     * one address, 50 from one address over all accounts. There is no limit
     * per account alone, since that would let anyone lock its owner out.
     *
     * @return array<string,int> key => limit
     */
    function login_limits($email, $ip)
    {
        return array(
            'login:' . $ip . ':' . strtolower((string) $email) => 10,
            'login:' . $ip => 50,
        );
    }

    /** Seconds until this address may try again, 0 when it may try now. */
    function login_wait(RateLimitStore $store, $email, $ip, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $wait = 0;
        foreach (login_limits($email, $ip) as $key => $limit) {
            $state = $store->get($key);
            if ($state['count'] >= $limit && $state['reset'] > $now) {
                $wait = max($wait, $state['reset'] - $now);
            }
        }
        return $wait;
    }

    /** What to tell someone who has to wait. */
    function login_wait_message($wait)
    {
        $minutes = (int) ceil($wait / 60);
        return 'Too many wrong passwords. Try again in ' . $minutes . ($minutes === 1 ? ' minute.' : ' minutes.');
    }

    /** Count one wrong password. */
    function login_failed(RateLimitStore $store, $email, $ip, $now = null)
    {
        foreach (login_limits($email, $ip) as $key => $limit) {
            rate_limit_check($store, $key, $limit, 900, $now);
        }
    }

    /** Forget the wrong passwords for this account after a right one. */
    function login_succeeded(RateLimitStore $store, $email, $ip)
    {
        $keys = array_keys(login_limits($email, $ip));
        $store->set($keys[0], array('count' => 0, 'reset' => 0));
    }
}
