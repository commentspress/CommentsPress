<?php
/**
 * Shared helpers for the CommentsPress REST API v1.
 *
 * Response envelope:
 *   success -> the payload as-is (objects/arrays), or {data, meta} for lists
 *   error   -> {"error": {"code": "<slug>", "message": "<human text>"}}
 *
 * The pure helpers (pagination, depth pruning, token building) are separated
 * from output so they can be unit tested without emitting HTTP. PHP 7.4.
 */

require_once __DIR__ . '/jwt/ValidatesJWT.php';
require_once __DIR__ . '/jwt/JWTException.php';
require_once __DIR__ . '/jwt/JWT.php';

use Ahc\Jwt\JWT;

if (!function_exists('api_send')) {
    /** Emit a JSON response with an HTTP status and exit. */
    function api_send($data, $status = 200)
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-type: application/json');
        }
        echo json_encode($data);
        exit;
    }
}

if (!function_exists('api_error')) {
    /** Emit a structured error envelope and exit. */
    function api_error($status, $code, $message)
    {
        api_send(array('error' => array('code' => $code, 'message' => $message)), $status);
    }
}

if (!function_exists('api_page_slug')) {
    /**
     * The page name of a request: from the path, or else from ?slug=.
     *
     * @param array $params route parameters
     * @return string
     */
    function api_page_slug(array $params)
    {
        $asked = isset($_GET['slug']) ? $_GET['slug'] : '';
        $slug = isset($params['slug']) ? $params['slug'] : $asked;
        if (!is_string($slug) || $slug === '') {
            api_error(400, 'bad_request', 'A page name (slug) is required.');
        }
        return $slug;
    }
}

if (!function_exists('api_list')) {
    /**
     * Build a paginated list envelope: {data, meta:{total,page,per_page,total_pages}}.
     *
     * @param array $items    already-sliced page of items
     * @param int   $total    total item count across all pages
     * @param int   $page     1-based current page
     * @param int   $perPage  items per page
     * @return array
     */
    function api_list(array $items, $total, $page, $perPage)
    {
        $perPage = max(1, (int) $perPage);
        return array(
            'data' => $items,
            'meta' => array(
                'total'       => (int) $total,
                'page'        => (int) $page,
                'per_page'    => $perPage,
                'total_pages' => (int) ceil($total / $perPage),
            ),
        );
    }
}

if (!function_exists('api_paginate')) {
    /**
     * Slice a flat array for the given 1-based page. Clamps page into range.
     *
     * @return array{items:array,total:int,page:int,per_page:int}
     */
    function api_paginate(array $all, $page, $perPage)
    {
        $perPage = max(1, (int) $perPage);
        $total = count($all);
        $page = max(1, (int) $page);
        $offset = ($page - 1) * $perPage;
        return array(
            'items'    => array_slice($all, $offset, $perPage),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        );
    }
}

if (!function_exists('api_prune_depth')) {
    /**
     * Limit a nested comment tree (each node may have a 'children' array) to a
     * maximum depth. depth 0 keeps only the top level (drops all children);
     * a null/negative maxDepth means unlimited.
     *
     * @param array    $tree     nodes with optional 'children'
     * @param int|null $maxDepth
     * @param int      $current  current depth (internal)
     * @return array
     */
    function api_prune_depth(array $tree, $maxDepth, $current = 0)
    {
        if ($maxDepth === null || $maxDepth < 0) {
            return $tree;
        }
        $out = array();
        foreach ($tree as $node) {
            if (isset($node['children']) && is_array($node['children'])) {
                if ($current >= $maxDepth) {
                    unset($node['children']);
                } else {
                    $node['children'] = api_prune_depth($node['children'], $maxDepth, $current + 1);
                }
            }
            $out[] = $node;
        }
        return $out;
    }
}

if (!function_exists('api_sort_tree')) {
    /**
     * Sort top-level nodes by created_at. 'newest' = descending, anything else
     * ('oldest') = ascending. Children retain their existing (ascending) order.
     */
    function api_sort_tree(array $tree, $sort)
    {
        usort($tree, function ($a, $b) use ($sort) {
            $av = isset($a['created_at']) ? $a['created_at'] : '';
            $bv = isset($b['created_at']) ? $b['created_at'] : '';
            $cmp = strcmp((string) $av, (string) $bv);
            return $sort === 'newest' ? -$cmp : $cmp;
        });
        return $tree;
    }
}

if (!function_exists('api_bool')) {
    /**
     * A stored yes or no as a boolean. Databases answer 1 or "1" and settings
     * hold "true"; null stays null, as in a comment nobody has reviewed.
     */
    function api_bool($value)
    {
        return $value === null ? null : in_array($value, array(true, 1, '1', 'true'), true);
    }

    /** A comment as the API sends it. Fields the row does not have are left out. */
    function api_comment(array $row)
    {
        $names = array(
            'id' => 'id', 'slug' => 'slug', 'commentText' => 'body', 'parentId' => 'parent_id', 'parentText' => 'parent_body',
            'userId' => 'user_id', 'displayName' => 'display_name', 'guestEmail' => 'guest_email',
            'approved' => 'approved', 'held' => 'held',
            'created_at' => 'created_at', 'updated_at' => 'updated_at', 'reviewed_at' => 'reviewed_at',
            'flagId' => 'flag_id', 'type' => 'flag_type', 'flagMessage' => 'flag_message', 'flaggedAt' => 'flagged_at',
        );
        $comment = array();
        foreach ($names as $column => $name) {
            if (array_key_exists($column, $row)) {
                $comment[$name] = $row[$column];
            }
        }
        if (array_key_exists('approved', $comment)) {
            $comment['approved'] = api_bool($comment['approved']);
        }
        if (isset($comment['flag_id'])) {
            $comment['flag_id'] = (int) $comment['flag_id'];
        }
        if (isset($row['children'])) {
            $comment['children'] = array_map('api_comment', $row['children']);
        }
        return $comment;
    }

    /** An account as the API sends it to its owner. */
    function api_user(array $row)
    {
        return array(
            'id' => $row['id'],
            'display_name' => $row['displayName'],
            'email' => $row['email'],
            'client_level' => (int) $row['clientLevel'],
        );
    }

    /** A chat message as the API sends it: visitors learn that a person answered, not who. */
    function api_message(array $row)
    {
        return array(
            'id' => (int) $row['id'],
            'message' => $row['message'],
            'from_moderator' => !empty($row['userId']),
            'created_at' => $row['created_at'],
        );
    }
}

if (!function_exists('api_read_json_body')) {
    /** Decode the JSON request body into an array (empty array if none/invalid). */
    function api_read_json_body()
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '') {
            return array();
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : array();
    }
}

if (!function_exists('cp_access_ttl')) {
    /** Access-token lifetime in seconds (1 hour). */
    function cp_access_ttl() { return 3600; }
    /** Refresh-token lifetime in seconds (30 days). */
    function cp_refresh_ttl() { return 60 * 60 * 24 * 30; }
}

if (!function_exists('cp_issue_tokens')) {
    /**
     * Issue an access + refresh token pair for a user.
     *
     * @param array  $clientData user row (password already removed, 'pv' from passwordStamp() added)
     * @param string $secret     signing secret
     * @return array{access_token:string,refresh_token:string,token_type:string,expires_in:int}
     */
    function cp_issue_tokens(array $clientData, $secret)
    {
        $access = new JWT($secret, 'HS256', cp_access_ttl());
        $refreshJwt = new JWT($secret, 'HS256', cp_refresh_ttl());

        $accessClaims = $clientData;
        $accessClaims['typ'] = 'access';

        $refreshClaims = array(
            'id'    => isset($clientData['id']) ? $clientData['id'] : null,
            'email' => isset($clientData['email']) ? $clientData['email'] : null,
            'typ'   => 'refresh',
        );
        if (isset($clientData['pv'])) {
            $refreshClaims['pv'] = $clientData['pv'];
        }

        return array(
            'access_token'  => $access->encode($accessClaims),
            'refresh_token' => $refreshJwt->encode($refreshClaims),
            'token_type'    => 'Bearer',
            'expires_in'    => cp_access_ttl(),
        );
    }
}

if (!function_exists('cp_decode_refresh')) {
    /**
     * Validate a refresh token and return its payload, or null if invalid,
     * expired, or not a refresh token.
     *
     * @return array|null
     */
    function cp_decode_refresh($token, $secret)
    {
        if (empty($token)) {
            return null;
        }
        try {
            $jwt = new JWT($secret, 'HS256', cp_refresh_ttl());
            $payload = $jwt->decode($token);
        } catch (\Throwable $e) {
            return null;
        }
        if (!isset($payload['typ']) || $payload['typ'] !== 'refresh') {
            return null;
        }
        return $payload;
    }
}
