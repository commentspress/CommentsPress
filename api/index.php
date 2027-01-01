<?php
/**
 * CommentsPress REST API v1 front controller.
 *
 * All /api/* requests are rewritten here (see api/.htaccess). Routes are
 * path-based and versioned under /api/v1. Names are snake_case both ways.
 *
 * Response envelope and helpers live in library/api.php; routing in
 * library/router.php; rate limiting in library/rate_limit.php.
 */

define('APP_INIT', true);
// NB: at global scope a plain $root would alias $GLOBALS['root'] and clobber the
// trailing slash the connection files expect, so use a distinctly-named local.
$appRoot = dirname(__DIR__);
$GLOBALS['root'] = $appRoot . '/';

if (!file_exists($appRoot . '/config/db.php') || !file_exists($appRoot . '/config/connections.php')) {
    header('Content-type: application/json');
    http_response_code(503);
    echo json_encode(array('error' => array('code' => 'not_installed', 'message' => 'Application is not configured. Visit /install/.')));
    exit;
}

require_once $appRoot . '/config/connections.php';
require_once $appRoot . '/library/functions.php';
require_once $appRoot . '/library/api.php';
require_once $appRoot . '/library/router.php';
require_once $appRoot . '/library/rate_limit.php';
require_once $appRoot . '/library/email_confirmation.php';
require_once $appRoot . '/library/spam.php';
require_once $appRoot . '/library/notifications.php';
require_once $appRoot . '/library/chatbot.php';
require_once $appRoot . '/library/contact.php';
require_once $appRoot . '/library/embed.php';
require_once $appRoot . '/model/reviews-model.php';
require_once $appRoot . '/model/pages-model.php';
require_once $appRoot . '/model/accounts-model.php';
require_once $appRoot . '/model/configuration-model.php';
require_once $appRoot . '/model/clients-model.php';
require_once $appRoot . '/model/roles-model.php';
require_once $appRoot . '/model/conversations-model.php';
require_once $appRoot . '/model/form-model.php';

// ---- Resolve the tenant (client) for this request ----
// X-Client-Key header, then Origin match, then the default client. A false
// result (e.g. pre-multi-client database) means unscoped/legacy behavior.
$cpClient = resolveClientFromRequest();
$cpClientId = ($cpClient && isset($cpClient['id'])) ? $cpClient['id'] : null;

// ---- Per-client CORS ----
$cpOrigin = isset($_SERVER['HTTP_ORIGIN']) ? trim($_SERVER['HTTP_ORIGIN']) : '';
$cpAllowed = embed_allowed_origins($cpClient ?: array('allowedOrigins' => Allowed_Origins), allowedWebsites());
if ($cpAllowed === array('*')) {
    header('Access-Control-Allow-Origin: *');
} else {
    header('Vary: Origin');
    if ($cpOrigin !== '' && in_array($cpOrigin, $cpAllowed, true)) {
        header('Access-Control-Allow-Origin: ' . $cpOrigin);
    }
}
header('Access-Control-Allow-Methods: GET,POST,PATCH,DELETE,OPTIONS');
header('Access-Control-Expose-Headers: ETag, Retry-After, X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset');
header('Access-Control-Allow-Headers: Origin, X-Requested-With, Content-Type, Accept, Authorization, X-Client-Key, X-Client-Slug');
header('Content-type: application/json');

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ---- Resolve the route path (strip the /api prefix and query string) ----
$uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
$path = (string) parse_url($uri, PHP_URL_PATH);
$prefix = cp_url('api');
$path = strpos($path, $prefix) === 0
    ? substr($path, strlen($prefix))
    : preg_replace('#^.*?/api(?=/|$)#', '', $path);
if ($path === '' || $path === false) {
    $path = '/';
}

// ---- Authentication helper (access-token bearer) ----
/**
 * @param bool $optional when true, returns null instead of erroring if no/invalid token
 * @return array|null user row (password stripped)
 */
function api_current_user($optional = false)
{
    $token = getBearerToken();
    if (empty($token)) {
        if ($optional) {
            return null;
        }
        api_error(401, 'unauthorized', 'Authentication required.');
    }
    try {
        $jwt = new \Ahc\Jwt\JWT(SECRET, 'HS256', cp_access_ttl());
        $payload = $jwt->decode($token);
    } catch (\Throwable $e) {
        if ($optional) {
            return null;
        }
        api_error(401, 'invalid_token', 'Invalid or expired token.');
    }
    if (isset($payload['typ']) && $payload['typ'] !== 'access') {
        api_error(401, 'invalid_token', 'Not an access token.');
    }
    $email = isset($payload['email']) ? $payload['email'] : null;
    $client = $email ? getClient($email) : null;
    if (!$client || !isset($client['id'])) {
        if ($optional) {
            return null;
        }
        api_error(401, 'unauthorized', 'User not found.');
    }
    if (!passwordStampMatches(isset($payload['pv']) ? $payload['pv'] : null, $client['password'])) {
        if ($optional) {
            return null;
        }
        api_error(401, 'invalid_token', 'The password was changed. Sign in again.');
    }
    unset($client['password']);
    return $client;
}

/**
 * Whether the user holds at least the 'moderator' role for the resolved client.
 * Global superadmins (clientLevel 3) and admins pass everywhere; per-client
 * moderator/admin roles pass for their client (see model/roles-model.php).
 *
 * @param array|null  $user
 * @param string|null $clientId
 */
function api_is_moderator($user, $clientId = null)
{
    if (!$user) {
        return false;
    }
    if (function_exists('userCan')) {
        return userCan($user, $clientId, 'moderator');
    }
    return isset($user['clientLevel']) && (int) $user['clientLevel'] >= 2;
}

/**
 * Whether the user may moderate this comment: the role counts on the site the
 * comment belongs to, not on the site the request names.
 */
function api_can_moderate($user, $commentId)
{
    return api_is_moderator($user, getCommentClientId($commentId));
}

/** Answer 403: the caller is not a moderator. */
function api_moderator_only()
{
    api_error(403, 'forbidden', 'Moderator access required.');
}

/** Answer 403 when the site wants a confirmed email address and the account has none. */
function api_confirmed_only(array $user, $site)
{
    if (email_confirmation_on($site) && !emailConfirmed($user['id'])) {
        api_error(403, 'email_unconfirmed', 'Confirm first that ' . $user['email'] . ' is your email address.');
    }
}

/** Answer 404: there is no such comment. */
function api_comment_missing()
{
    api_error(404, 'not_found', "Comment doesn't exist.");
}

/**
 * Name this answer for the browser, and end with 304 when the browser already
 * has it. It has to ask each time, so a new comment shows at once.
 */
function api_not_changed(array $answer)
{
    $mark = md5(json_encode($answer));
    header('Cache-Control: private, no-cache');
    header('Vary: Authorization, X-Client-Key, X-Client-Slug', false);
    header('ETag: "' . $mark . '"');
    // Apache adds -gzip to the name when it compresses.
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && strpos($_SERVER['HTTP_IF_NONE_MATCH'], $mark) !== false) {
        http_response_code(304);
        exit;
    }
}

/** Count one action of the visitor or account, and answer 429 when there were too many. */
function api_limit($name, $who = null)
{
    $hit = rate_limit_hit($name, $who);
    if ($hit === null) {
        return;
    }
    header('X-RateLimit-Limit: ' . $hit['limit']);
    header('X-RateLimit-Remaining: ' . $hit['remaining']);
    header('X-RateLimit-Reset: ' . $hit['reset']);
    if (!$hit['allowed']) {
        header('Retry-After: ' . $hit['retry_after']);
        api_error(429, 'rate_limited', 'Too many requests. Try again in ' . ($hit['retry_after'] > 90 ? ceil($hit['retry_after'] / 60) . ' minutes.' : 'a minute.'));
    }
}

$router = new Router();

// ---------------------------------------------------------------------------
// Auth
// ---------------------------------------------------------------------------
$router->post('/v1/auth/login', function ($params) {
    $body = api_read_json_body();
    $email = checkEmail(isset($body['email']) ? $body['email'] : '');
    $password = isset($body['password']) ? $body['password'] : '';
    if (empty($email) || $password === '') {
        api_error(400, 'bad_request', 'Valid email and password are required.');
    }
    $attempts = cache_store();
    $ip = visitor_address();
    $wait = login_attempt($attempts, $email, $ip);
    if ($wait > 0) {
        header('Retry-After: ' . $wait);
        api_error(429, 'rate_limited', 'Too many wrong passwords. Try again later.');
    }
    $client = getClient($email);
    if (!$client || !isset($client['id']) || !passwordMatches($password, $client['password'])) {
        api_error(400, 'invalid_credentials', 'Invalid user or password.');
    }
    login_succeeded($attempts, $email, $ip);
    $stamp = passwordStamp($client['password']);
    unset($client['password']);
    $tokens = cp_issue_tokens($client + array('pv' => $stamp), SECRET);
    api_send(array('user' => api_user($client)) + $tokens, 200);
});

$router->post('/v1/auth/register', function ($params) {
    $body = api_read_json_body();
    $displayName = isset($body['display_name']) ? $body['display_name'] : '';
    $email = checkEmail(isset($body['email']) ? $body['email'] : '');
    $password = isset($body['password']) ? $body['password'] : '';
    if (empty($displayName) || empty($email) || !checkPassword($password)) {
        api_error(400, 'bad_request', 'Valid email, password (8+ chars, mixed case, number, symbol) and display_name are required.');
    }
    api_limit('register');
    if (checkExistingEmail($email)) {
        api_error(409, 'email_exists', 'That email address already exists.');
    }
    $hashed = password_hash($password, PASSWORD_DEFAULT);
    $outcome = regClient($email, $displayName, $hashed);
    if ($outcome !== 1) {
        api_error(500, 'server_error', 'Error registering user.');
    }
    $confirm = email_confirmation_used();
    if ($confirm) {
        email_confirmation_send(getClient($email));
    }
    api_send(array('status' => 'created', 'confirm_email' => $confirm), 201);
});

$router->post('/v1/auth/confirmation', function ($params) {
    $user = api_current_user();
    if (emailConfirmed($user['id'])) {
        api_send(array('status' => 'confirmed'), 200);
    }
    if (!email_confirmation_used()) {
        api_error(400, 'not_needed', 'This site does not ask for a confirmed email address.');
    }
    if (!password_reset_allowed(cache_store(), $user['email'], visitor_address(), null, 'confirm')) {
        api_error(429, 'rate_limited', 'Too many requests. Try again in an hour.');
    }
    if (!email_confirmation_send(getClient($user['email']))) {
        api_error(500, 'server_error', 'The email could not be sent. Try again later.');
    }
    api_send(array('status' => 'sent'), 200);
});

$router->post('/v1/auth/refresh', function ($params) {
    $body = api_read_json_body();
    $refresh = isset($body['refresh_token']) ? $body['refresh_token'] : getBearerToken();
    $payload = cp_decode_refresh($refresh, SECRET);
    if ($payload === null || empty($payload['email'])) {
        api_error(401, 'invalid_token', 'Invalid or expired refresh token.');
    }
    $client = getClient($payload['email']);
    if (!$client || !isset($client['id'])) {
        api_error(401, 'unauthorized', 'User not found.');
    }
    $stamp = passwordStamp($client['password']);
    if (!passwordStampMatches(isset($payload['pv']) ? $payload['pv'] : null, $client['password'])) {
        api_error(401, 'invalid_token', 'The password was changed. Sign in again.');
    }
    unset($client['password']);
    $tokens = cp_issue_tokens($client + array('pv' => $stamp), SECRET);
    api_send($tokens, 200);
});

$router->get('/v1/me', function ($params) {
    $user = api_current_user();
    api_send(api_user($user), 200);
});

// ---------------------------------------------------------------------------
// Comments
// ---------------------------------------------------------------------------
// What applies on a page: the settings of the site, or else the ones of the install.
$pageRules = function ($pageData) use ($cpClient) {
    $rules = array();
    foreach (array('manualPages', 'moderateComments', 'unlimitedReplies') as $name) {
        $rules[$name] = clientSettingBool($cpClient, $name, isset($pageData[$name]) && $pageData[$name] === 'true');
    }
    return $rules;
};

// The page name may also come as ?slug=. Many Apache hosts answer 404 to a path
// with an encoded slash, and embeds name pages after their address by default.
$listComments = function ($params) use ($pageRules, $cpClientId) {
    $slug = api_page_slug($params);
    $user = api_current_user(true);
    $userId = $user ? $user['id'] : null;
    $isAdmin = api_is_moderator($user, $cpClientId);

    // Visitors who are not signed in all see the same, so what the database gave is
    // kept for a minute, or until something in it changes.
    $stored = 'comments:' . commentsVersion() . ':' . $cpClientId . ':' . $slug;
    $found = $user ? null : json_decode((string) cache_store()->get($stored), true);
    if ($found) {
        list($pageData, $rules, $tree) = $found;
    } else {
        $pageData = getPageStatus($slug, $cpClientId);
        $rules = $pageRules($pageData);
        $tree = getPageComments($slug, $rules['moderateComments'], $userId, $isAdmin, $cpClientId);
        // Not for a page nobody commented on: a caller could make up any number of those.
        if (!$user && isset($pageData['id'])) {
            cache_store()->set($stored, json_encode(array($pageData, $rules, $tree)), 60);
        }
    }

    $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $perPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : 20;
    $perPage = min(max($perPage, 1), 100);
    $sort = isset($_GET['sort']) ? $_GET['sort'] : 'oldest';
    $maxDepth = isset($_GET['max_depth']) && $_GET['max_depth'] !== '' ? (int) $_GET['max_depth'] : null;

    $tree = api_sort_tree($tree, $sort);
    $sliced = api_paginate($tree, $page, $perPage);
    $items = array_map('api_comment', api_prune_depth($sliced['items'], $maxDepth));

    $envelope = api_list($items, $sliced['total'], $sliced['page'], $sliced['per_page']);
    $envelope['page_info'] = array(
        'exists' => isset($pageData['id']),
        'deleted_at' => $pageData['deletedAt'],
        'locked_comments' => (int) $pageData['lockedComments'] === 1,
        'manual_pages' => $rules['manualPages'],
        'moderate_comments' => $rules['moderateComments'],
        'unlimited_replies' => $rules['unlimitedReplies'],
    );
    if (!$user) {
        api_not_changed($envelope);
    }
    api_send($envelope, 200);
};
$router->get('/v1/pages/comments', $listComments);
$router->get('/v1/pages/{slug}/comments', $listComments);

$createComment = function ($params) use ($pageRules, $cpClient, $cpClientId) {
    $slug = api_page_slug($params);
    $body = api_read_json_body();
    $text = isset($body['body']) ? $body['body'] : '';
    $parentId = isset($body['parent_id']) && $body['parent_id'] !== '' ? $body['parent_id'] : null;
    if ($text === '') {
        api_error(400, 'bad_request', 'Comment body is required.');
    }

    // Resolve the author. Logged-in users post as themselves; otherwise, if the
    // client allows anonymous comments, a guest author is created from a
    // supplied name + email.
    $user = api_current_user(true);
    if ($user) {
        $userId = $user['id'];
        api_confirmed_only($user, $cpClient);
        api_limit('account', $userId);
    } else {
        if (!clientSettingBool($cpClient, 'anonymousComments', false)) {
            api_error(401, 'unauthorized', 'Authentication required to comment.');
        }
        $name = isset($body['name']) ? trim((string) $body['name']) : '';
        $email = isset($body['email']) ? trim((string) $body['email']) : '';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            api_error(400, 'bad_request', 'Anonymous comments require a name and a valid email.');
        }
        api_limit('guest');
        api_limit('guest_hour');
        // A guest only types an address, so it never makes them its owner. The
        // site decides whether an account's address may be typed at all; one of
        // an author or above may not.
        $owner = findAccountByEmail($email);
        if ($owner && (clientSettingBool($cpClient, 'registeredEmailsSignIn', false) || userCan($owner, $cpClientId, 'author'))) {
            api_error(403, 'sign_in_required', 'This email address has an account. Sign in to comment, or use another address.');
        }
        $userId = findOrCreateGuest($email, $name);
    }

    $pageData = getPageStatus($slug, $cpClientId);
    $rules = $pageRules($pageData);

    if ($rules['manualPages'] && !isset($pageData['id'])) {
        api_error(400, 'page_not_found', "Page doesn't exist.");
    }
    if (!isset($pageData['id']) || $pageData['id'] === null) {
        if (createPage($slug, $cpClientId) == 1) {
            $pageData = getPageStatus($slug, $cpClientId);
        } else {
            api_error(500, 'server_error', 'Failed to auto-create missing page.');
        }
    }
    if (isset($pageData['lockedComments']) && (int) $pageData['lockedComments'] === 1) {
        api_error(403, 'comments_locked', 'Comments are locked on this page.');
    }

    if ($parentId !== null) {
        $parent = getComment($parentId);
        if (!isset($parent['id'])) {
            api_error(404, 'parent_not_found', "Parent comment doesn't exist.");
        }
        if ($parent['pageId'] != $pageData['id']) {
            api_error(400, 'bad_request', 'Parent comment must be on the same page.');
        }
        if ($rules['moderateComments'] && $parent['approved'] != 1) {
            api_error(400, 'parent_unapproved', 'Parent comment must be approved before replying.');
        }
        if (!$rules['unlimitedReplies'] && isset($parent['parentId']) && $parent['parentId'] !== null) {
            api_error(400, 'depth_exceeded', 'Unlimited replies are disabled; only one level of nesting is permitted.');
        }
    }

    $outcome = createComment($userId, $pageData['id'], $parentId, $text);
    if (!isset($outcome['rowsChanged']) || $outcome['rowsChanged'] !== 1) {
        api_error(500, 'server_error', 'Error saving comment.');
    }
    $newId = $outcome['lastId'];

    // Spam heuristics: hold the comment (approved=0) when it looks spammy.
    $spam = spam_check($text, array(
        'banned_words' => spam_parse_banned_words(clientSetting($cpClient, 'bannedWords', '')),
        'threshold'    => (int) clientSetting($cpClient, 'spamThreshold', 3),
    ));
    $held = false;
    if ($spam['hold']) {
        moderateComment(array('id' => $newId, 'approved' => 0));
        $held = true;
    }

    // Notify moderators of anything needing attention (best-effort, never fatal).
    if ($cpClientId !== null && ($held || $rules['moderateComments']) && should_notify_moderators($cpClient, 'pending')) {
        notify_moderators(
            $cpClientId,
            'CommentsPress: a comment needs moderation',
            'A new comment on "' . $slug . '" is awaiting review' . ($held ? ' (auto-held as possible spam).' : '.')
        );
    }

    api_send(api_comment(array('held' => $held) + getReview($newId)), 201);
};
$router->post('/v1/pages/comments', $createComment);
$router->post('/v1/pages/{slug}/comments', $createComment);

$router->patch('/v1/comments/{id}', function ($params) {
    $user = api_current_user();
    $id = $params['id'];
    $body = api_read_json_body();
    $text = isset($body['body']) ? $body['body'] : '';
    if ($text === '') {
        api_error(400, 'bad_request', 'Comment body is required.');
    }
    $comment = getComment($id);
    if (!isset($comment['id'])) {
        api_comment_missing();
    }
    if ($comment['userId'] != $user['id']) {
        api_error(403, 'forbidden', 'You are not the author of this comment.');
    }
    $result = updateUserComment($id, $text);
    if ($result === 1 || $result === 0) {
        $review = getReview($id);
        if (!$review) {
            api_comment_missing(); // it or its page was deleted
        }
        api_send(api_comment($review), 200);
    }
    api_error(500, 'server_error', 'Error updating comment.');
});

$router->delete('/v1/comments/{id}', function ($params) {
    $user = api_current_user();
    $id = $params['id'];
    $comment = getComment($id);
    if (!isset($comment['id'])) {
        api_comment_missing();
    }
    if ($comment['userId'] != $user['id'] && !api_can_moderate($user, $id)) {
        api_error(403, 'forbidden', 'You are not the author of this comment.');
    }
    $result = deleteUserComment($id);
    if ($result === 1 || $result === 0) {
        api_send(array('status' => 'deleted'), 200);
    }
    api_error(500, 'server_error', 'Error deleting comment.');
});

$router->post('/v1/comments/{id}/vote', function ($params) {
    $user = api_current_user();
    $id = $params['id'];
    $body = api_read_json_body();
    $value = isset($body['value']) ? (int) $body['value'] : null;
    if (!in_array($value, array(-1, 0, 1), true)) {
        api_error(400, 'bad_request', 'value must be -1, 0, or 1.');
    }
    $comment = getComment($id);
    if (!isset($comment['id'])) {
        api_comment_missing();
    }
    api_confirmed_only($user, getClientById((string) getCommentClientId($id)));
    $score = voteComment($id, $user['id'], $value);
    api_send(array('comment_id' => $id, 'score' => $score, 'your_vote' => $value), 200);
});

$router->post('/v1/comments/{id}/flag', function ($params) {
    $user = api_current_user();
    $id = $params['id'];
    $body = api_read_json_body();
    $message = isset($body['message']) ? $body['message'] : '';
    $type = isset($body['type']) ? $body['type'] : 'spam';
    $comment = getComment($id);
    if (!isset($comment['id'])) {
        api_comment_missing();
    }
    api_confirmed_only($user, getClientById((string) getCommentClientId($id)));
    if (!is_string($message) || !preg_match('/^.{0,255}$/su', $message)) {
        api_error(400, 'bad_request', 'message can be 255 characters at most.');
    }
    $flaggers = getCommentFlaggers($id);
    if (in_array($user['id'], $flaggers, true)) {
        api_send(array('status' => 'flagged'), 200); // once per person is enough
    }
    $result = flagComment($id, $user['id'], $message, $type);
    if ($result >= 1) {
        // The first report is worth an email, the ones after it are not.
        $site = getClientById((string) getCommentClientId($id));
        if (!$flaggers && $site && should_notify_moderators($site, 'flagged')) {
            notify_moderators($site['id'], 'CommentsPress: a comment was reported', 'A reader reported a comment as ' . ($type === 'offensive' ? 'offensive' : 'spam') . '. It is under Flagged in the admin pages.');
        }
        api_send(array('status' => 'flagged'), 201);
    }
    api_error(500, 'server_error', 'Error flagging comment.');
});

// ---------------------------------------------------------------------------
// Moderation (moderator/admin only)
// ---------------------------------------------------------------------------
$router->get('/v1/moderation/queue', function ($params) use ($cpClientId) {
    $user = api_current_user();
    if (!api_is_moderator($user, $cpClientId)) {
        api_moderator_only();
    }
    $items = array_map('api_comment', getUnapprovedReviews($cpClientId));
    api_send(array('data' => $items, 'meta' => array('total' => count($items))), 200);
});

$router->get('/v1/moderation/flagged', function ($params) use ($cpClientId) {
    $user = api_current_user();
    if (!api_is_moderator($user, $cpClientId)) {
        api_moderator_only();
    }
    $items = array_map('api_comment', getFlaggedComments($cpClientId));
    api_send(array('data' => $items, 'meta' => array('total' => count($items))), 200);
});

$router->post('/v1/moderation/bulk', function ($params) use ($cpClientId) {
    $user = api_current_user();
    if (!api_is_moderator($user, $cpClientId)) {
        api_moderator_only();
    }
    $body = api_read_json_body();
    $ids = isset($body['ids']) && is_array($body['ids']) ? $body['ids'] : array();
    $action = isset($body['action']) ? $body['action'] : '';
    if (empty($ids) || !in_array($action, array('approve', 'reject'), true)) {
        api_error(400, 'bad_request', 'ids[] and action (approve|reject) are required.');
    }
    $approved = $action === 'approve' ? 1 : 0;
    $done = 0;
    foreach ($ids as $id) {
        if (!is_string($id) || !api_can_moderate($user, $id)) {
            continue;
        }
        try {
            moderateComment(array('id' => $id, 'approved' => $approved));
            $done++;
        } catch (\Throwable $e) {
            // skip failures, continue the batch
        }
    }
    api_send(array('status' => 'ok', 'action' => $action, 'processed' => $done), 200);
});

$router->post('/v1/comments/{id}/approve', function ($params) {
    $user = api_current_user();
    if (!api_can_moderate($user, $params['id'])) {
        api_moderator_only();
    }
    $result = moderateComment(array('id' => $params['id'], 'approved' => 1));
    if ($result || $result === 0) {
        api_send(array('status' => 'approved'), 200);
    }
    api_error(500, 'server_error', 'Failed to approve comment.');
});

$router->post('/v1/comments/{id}/reject', function ($params) {
    $user = api_current_user();
    if (!api_can_moderate($user, $params['id'])) {
        api_moderator_only();
    }
    $result = moderateComment(array('id' => $params['id'], 'approved' => 0));
    if ($result || $result === 0) {
        api_send(array('status' => 'rejected'), 200);
    }
    api_error(500, 'server_error', 'Failed to reject comment.');
});

// ---------------------------------------------------------------------------
// Chat / conversations (chatbot + human handoff)
// ---------------------------------------------------------------------------
$router->get('/v1/chat/config', function () use ($cpClient) {
    // Public: what the chat widget needs to render (mode + greeting).
    api_send(array(
        'enabled'  => chatbot_mode($cpClient) !== 'off',
        'greeting' => chatbot_greeting($cpClient),
    ), 200);
});

$router->post('/v1/chat/threads', function () use ($cpClientId) {
    api_limit('chat');
    $body = api_read_json_body();
    $email = isset($body['email']) ? trim((string) $body['email']) : null;
    $outcome = startThread($cpClientId, $email ?: null);
    if (isset($outcome['rowsChanged']) && $outcome['rowsChanged'] === 1) {
        api_send(array('thread_id' => $outcome['lastId']), 201);
    }
    api_error(500, 'server_error', 'Could not start conversation.');
});

$router->get('/v1/chat/threads/{id}', function ($params) use ($cpClientId) {
    $thread = getThread($params['id']);
    if (!$thread || ($cpClientId !== null && isset($thread['clientId']) && $thread['clientId'] !== null && $thread['clientId'] != $cpClientId)) {
        api_error(404, 'not_found', 'Conversation not found.');
    }
    api_send(array('thread_id' => $params['id'], 'messages' => array_map('api_message', getConversation($params['id']))), 200);
});

$router->post('/v1/chat/threads/{id}/messages', function ($params) use ($cpClient, $cpClientId) {
    $threadId = $params['id'];
    $thread = getThread($threadId);
    if (!$thread || ($cpClientId !== null && isset($thread['clientId']) && $thread['clientId'] !== null && $thread['clientId'] != $cpClientId)) {
        api_error(404, 'not_found', 'Conversation not found.');
    }
    $body = api_read_json_body();
    $message = isset($body['message']) ? trim((string) $body['message']) : '';
    if ($message === '') {
        api_error(400, 'bad_request', 'message is required.');
    }
    // Authenticated moderators posting are recorded as agents.
    $user = api_current_user(true);
    $userId = ($user && api_is_moderator($user, $cpClientId)) ? $user['id'] : null;
    if ($userId === null) {
        api_limit('chat');
    }

    $sent = sendMessage($threadId, $message, $userId);
    if (!isset($sent['rowsChanged']) || $sent['rowsChanged'] !== 1) {
        api_error(500, 'server_error', 'Could not send message.');
    }

    // Bot auto-reply (visitor messages only — not agent replies).
    $botReply = null;
    if ($userId === null) {
        $botReply = chatbot_respond($message, $cpClient);
        if ($botReply !== null && $botReply !== '') {
            sendMessage($threadId, $botReply, null);
        } elseif ($cpClientId !== null && function_exists('contact_notify')) {
            // No bot answer: nudge the client's contact address (best-effort).
            contact_notify($cpClient, 'New chat message awaiting reply', $message, isset($thread['email']) ? (string) $thread['email'] : '');
        }
    }

    api_send(array('messages' => array_map('api_message', getConversation($threadId)), 'bot_reply' => $botReply), 201);
});

$router->get('/v1/chat/threads', function () use ($cpClientId) {
    // Moderator: list conversations for this client.
    $user = api_current_user();
    if (!api_is_moderator($user, $cpClientId)) {
        api_moderator_only();
    }
    $threads = array_map(function ($thread) {
        return array(
            'id' => $thread['id'],
            'email' => $thread['email'],
            'created_at' => $thread['created_at'],
            'message_count' => (int) $thread['messageCount'],
        );
    }, listThreads($cpClientId));
    api_send(array('data' => $threads, 'meta' => array('total' => count($threads))), 200);
});

// ---------------------------------------------------------------------------
// Contact form
// ---------------------------------------------------------------------------
$router->post('/v1/contact', function () use ($cpClient, $cpClientId) {
    $body = api_read_json_body();
    // Honeypot: pretend success, drop silently.
    if (contact_is_honeypot_filled($body)) {
        api_send(array('status' => 'received'), 201);
    }
    $email = isset($body['email']) ? trim((string) $body['email']) : '';
    $subject = isset($body['subject']) ? trim((string) $body['subject']) : '';
    $message = isset($body['message']) ? trim((string) $body['message']) : '';
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
        api_error(400, 'bad_request', 'A valid email and a message are required.');
    }
    api_limit('contact');
    $rows = submitForm($subject, $message, $email, $cpClientId);
    if ($rows >= 1) {
        contact_notify($cpClient, $subject !== '' ? $subject : 'Contact form', $message, $email);
        api_send(array('status' => 'received'), 201);
    }
    api_error(500, 'server_error', 'Could not submit the form.');
});

// ---------------------------------------------------------------------------
// API root — capability discovery
// ---------------------------------------------------------------------------
$apiRoot = function () {
    $root = array('name' => 'CommentsPress API', 'api' => 'v1');
    if (userSeesVersion(api_current_user(true))) {
        $root['version'] = APP_VERSION;
    }
    api_send($root, 200);
};
$router->get('/', $apiRoot);
$router->get('/v1', $apiRoot);

// ---------------------------------------------------------------------------
// The limits for everyone, then dispatch
// ---------------------------------------------------------------------------
api_limit(in_array($method, array('POST', 'PATCH', 'PUT', 'DELETE'), true) ? 'write' : 'read');

$matched = $router->match($method, $path);
if ($matched === null) {
    api_error(404, 'not_found', 'No such endpoint: ' . $method . ' ' . $path);
}
if ($matched['handler'] === null) {
    if (!empty($matched['allowed'])) {
        header('Allow: ' . implode(', ', $matched['allowed']));
    }
    api_error(405, 'method_not_allowed', 'Method not allowed for this endpoint.');
}
// Signing in and moderating add nothing, so they go on when the site is full.
if ($method === 'POST' && !preg_match('#^/v1/(auth/(login|refresh)|moderation/bulk|comments/[^/]+/(approve|reject))/?$#', $path) && recordsFull()) {
    api_error(403, 'site_full', recordsFullMessage());
}
try {
    call_user_func($matched['handler'], $matched['params']);
} catch (\Throwable $e) {
    // Any unhandled error becomes a clean JSON 500 (not a raw fatal). DEBUG
    // surfaces the message; otherwise stay generic.
    $detail = (defined('DEBUG') && DEBUG) ? $e->getMessage() : 'Internal server error.';
    api_error(500, 'server_error', $detail);
}
