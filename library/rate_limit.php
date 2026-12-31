<?php
/**
 * Limits on how often a visitor or an account may do something. The counting is
 * done by the stores in library/cache.php.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

require_once __DIR__ . '/cache.php';

/**
 * Register one hit against $key and report whether it is allowed.
 *
 * Windows follow the clock: one of 60 seconds starts with every minute. The
 * window is part of the counter's name, so nothing has to be reset.
 *
 * @param CacheStore $store
 * @param string     $key           identity (e.g. "ip:1.2.3.4")
 * @param int        $limit         max hits per window
 * @param int        $windowSeconds window length
 * @param int|null   $now           current unix time (injectable for tests)
 * @return array{allowed:bool,remaining:int,limit:int,reset:int,retry_after:int}
 */
function rate_limit_check(CacheStore $store, $key, $limit, $windowSeconds, $now = null)
{
    $now = $now === null ? time() : (int) $now;
    $limit = max(1, (int) $limit);
    $name = rate_limit_name($key, $windowSeconds, $now);

    $count = $store->add($name, 1, $windowSeconds);
    if ($count === false) {
        // Redis or Memcached stopped answering, so count without it.
        $count = cache_local_store()->add($name, 1, $windowSeconds);
    }
    // With nowhere to count, visitors are let through rather than locked out.
    $allowed = $count === false || $count <= $limit;
    $reset = (intdiv($now, $windowSeconds) + 1) * $windowSeconds;
    return array(
        'allowed'     => $allowed,
        'remaining'   => max(0, $limit - (int) $count),
        'limit'       => $limit,
        'reset'       => $reset,
        'retry_after' => $allowed ? 0 : $reset - $now,
    );
}

/** The counter of $key for the window $now is in. */
function rate_limit_name($key, $windowSeconds, $now)
{
    return 'limit:' . $key . ':' . $windowSeconds . ':' . intdiv($now, $windowSeconds);
}

/**
 * What is limited, for an address or an account. An admin can change the
 * numbers under Settings, and 0 means no limit.
 *
 * @return array<string,array{label:string,limit:int,seconds:int}>
 */
function rate_limits()
{
    return array(
        'read'          => array('label' => 'Reading, a minute', 'limit' => 300, 'seconds' => 60),
        'write'         => array('label' => 'Everything else, a minute', 'limit' => 60, 'seconds' => 60),
        'guest'         => array('label' => 'Comments of a guest, a minute', 'limit' => 5, 'seconds' => 60),
        'guest_hour'    => array('label' => 'Comments of a guest, an hour', 'limit' => 30, 'seconds' => 3600),
        'account'       => array('label' => 'Comments of an account, a minute', 'limit' => 10, 'seconds' => 60),
        'register'      => array('label' => 'New accounts, an hour', 'limit' => 5, 'seconds' => 3600),
        'contact'       => array('label' => 'Contact messages, an hour', 'limit' => 5, 'seconds' => 3600),
        'chat'          => array('label' => 'Chat messages, a minute', 'limit' => 20, 'seconds' => 60),
    );
}

/** The number set for one of rate_limits(). */
function rate_limit_number($name)
{
    $row = getConfigData('limit_' . $name);
    return $row && ctype_digit((string) $row['data']) ? (int) $row['data'] : rate_limits()[$name]['limit'];
}

/** Whether the limits are on. The one on wrong passwords always is. */
function rate_limits_on()
{
    $row = getConfigData('limits');
    return !$row || $row['data'] !== 'false';
}

/**
 * Count one action of a visitor.
 *
 * @param string      $name one of rate_limits()
 * @param string|null $who  an account's id, otherwise the visitor's address
 * @return array|null as rate_limit_check(), null when there is no limit
 */
function rate_limit_hit($name, $who = null)
{
    $limit = rate_limits_on() ? rate_limit_number($name) : 0;
    if ($limit === 0) {
        return null;
    }
    return rate_limit_check(cache_store(), $name . ':' . ($who === null ? visitor_address() : $who), $limit, rate_limits()[$name]['seconds']);
}

/** Whether $ip is one of $list, a list of addresses and ranges such as 10.0.0.0/8. */
function ip_in_list($ip, array $list)
{
    $ip = inet_pton($ip);
    foreach ($list as $range) {
        $parts = explode('/', $range, 2);
        $start = @inet_pton($parts[0]);
        if ($start === false || strlen($start) !== strlen($ip)) {
            continue;
        }
        $bits = isset($parts[1]) ? (int) $parts[1] : strlen($start) * 8;
        $bytes = intdiv($bits, 8);
        $mask = 0xff00 >> ($bits % 8) & 0xff;
        if (substr($ip, 0, $bytes) === substr($start, 0, $bytes)
            && ($bits % 8 === 0 || (ord($ip[$bytes]) & $mask) === (ord($start[$bytes]) & $mask))) {
            return true;
        }
    }
    return false;
}

/**
 * Tidy a typed list of proxies. Returns false for an entry that is not an
 * address or a range.
 */
function clean_proxies($typed)
{
    $list = preg_split('/[\s,]+/', (string) $typed, -1, PREG_SPLIT_NO_EMPTY);
    foreach ($list as $range) {
        $parts = explode('/', $range, 2);
        $long = filter_var($parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : 32;
        if (!filter_var($parts[0], FILTER_VALIDATE_IP) || (isset($parts[1]) && (!ctype_digit($parts[1]) || (int) $parts[1] < 1 || (int) $parts[1] > $long))) {
            return false;
        }
    }
    return implode(', ', array_unique($list));
}

/**
 * The address a request came from. Anyone can send X-Forwarded-For, so it only
 * counts when it was added by a proxy the admin trusts: each one adds the
 * address it was called from at the end, and the last one that is not a proxy
 * is the visitor.
 */
function request_address(array $server, array $proxies)
{
    // A server that listens on IPv6 writes 1.2.3.4 as ::ffff:1.2.3.4.
    $ip = isset($server['REMOTE_ADDR']) ? preg_replace('/^::ffff:(?=\d+\.)/i', '', $server['REMOTE_ADDR']) : '';
    $hops = isset($server['HTTP_X_FORWARDED_FOR']) ? explode(',', $server['HTTP_X_FORWARDED_FOR']) : array();
    while ($hops && filter_var($ip, FILTER_VALIDATE_IP) && ip_in_list($ip, $proxies)) {
        $hop = trim(array_pop($hops));
        if (!filter_var($hop, FILTER_VALIDATE_IP)) {
            break;
        }
        $ip = $hop;
    }
    return $ip;
}

/** What to count a visitor under. An IPv6 customer has a whole /64 to pick addresses from. */
function visitor_address()
{
    $row = function_exists('getConfigData') ? getConfigData('trusted_proxies') : false;
    $proxies = $row ? preg_split('/[\s,]+/', (string) $row['data'], -1, PREG_SPLIT_NO_EMPTY) : array();
    $ip = request_address($_SERVER, $proxies);
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
        ? inet_ntop(substr(inet_pton($ip), 0, 8) . str_repeat("\0", 8)) . '/64'
        : $ip;
}

/**
 * Count one try to sign in. The limits per 15 minutes: 10 wrong passwords for
 * one account from one address, 50 from one address over all accounts. There is
 * no limit per account alone, since that would let anyone lock its owner out.
 *
 * It is counted before the password is checked, so tries sent at the same
 * moment do not all get in. login_succeeded() takes it back.
 *
 * @return int seconds until this address may try again, 0 when it may try now
 */
function login_attempt(CacheStore $store, $email, $ip, $now = null)
{
    foreach (array(login_key($email, $ip) => 10, 'login:' . $ip => 50) as $key => $limit) {
        $hit = rate_limit_check($store, $key, $limit, 900, $now);
        if (!$hit['allowed']) {
            return $hit['retry_after'];
        }
    }
    return 0;
}

function login_key($email, $ip)
{
    return 'login:' . $ip . ':' . strtolower((string) $email);
}

/** What to tell someone who has to wait. */
function login_wait_message($wait)
{
    $minutes = (int) ceil($wait / 60);
    return 'Too many wrong passwords. Try again in ' . $minutes . ($minutes === 1 ? ' minute.' : ' minutes.');
}

/** Forget the wrong passwords for this account, and take back the try that was right. */
function login_succeeded(CacheStore $store, $email, $ip, $now = null)
{
    login_forget($store, $email, $ip, $now);
    $store->add(rate_limit_name('login:' . $ip, 900, $now === null ? time() : $now), -1, 900);
}

/** Forget the wrong passwords for this account. */
function login_forget(CacheStore $store, $email, $ip, $now = null)
{
    $store->delete(rate_limit_name(login_key($email, $ip), 900, $now === null ? time() : $now));
}
