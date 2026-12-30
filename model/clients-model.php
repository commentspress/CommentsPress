<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../library/db.php';

/**
 * Multi-client (tenant) model.
 *
 * A client owns pages/comments/threads/contact-forms. Requests are resolved to
 * a client by API key (X-Client-Key header) or by matching the Origin against
 * the client's allowedOrigins; otherwise the "default" client is used, which
 * preserves single-tenant behavior for legacy callers.
 */

/** Every column under its own name: PostgreSQL would return apiKey as apikey. */
const CLIENT_COLUMNS = 'id, name, slug, apiKey AS "apiKey", allowedOrigins AS "allowedOrigins", settings, created_at, updated_at';

/** Decode a client row's settings JSON into an array (empty on failure). */
function clientDecodeSettings($client)
{
    if (!is_array($client) || empty($client['settings'])) {
        return array();
    }
    $decoded = json_decode($client['settings'], true);
    return is_array($decoded) ? $decoded : array();
}

function getDefaultClient()
{
    return getClientBySlug('default');
}

/** Cached id of the default client (or null if the clients table is absent). */
function defaultClientId()
{
    static $cached = false; // false = not looked up yet
    if ($cached !== false) {
        return $cached;
    }
    try {
        $client = getDefaultClient();
        $cached = ($client && isset($client['id'])) ? $client['id'] : null;
    } catch (Exception $e) {
        $cached = null;
    }
    return $cached;
}

function getClientBySlug($slug)
{
    $db = acmeConnect();
    $stmt = $db->prepare('SELECT ' . CLIENT_COLUMNS . ' FROM clients WHERE slug = :slug');
    $stmt->bindValue(':slug', $slug, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $row;
}

function getClientById($id)
{
    $db = acmeConnect();
    $stmt = $db->prepare('SELECT ' . CLIENT_COLUMNS . ' FROM clients WHERE id = :id');
    $stmt->bindValue(':id', $id, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $row;
}

function getClientByApiKey($apiKey)
{
    if (empty($apiKey)) {
        return false;
    }
    $db = acmeConnect();
    $stmt = $db->prepare('SELECT ' . CLIENT_COLUMNS . ' FROM clients WHERE apiKey = :key');
    $stmt->bindValue(':key', $apiKey, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $row;
}

/**
 * Find the client that EXPLICITLY lists $origin in its allowedOrigins. A "*"
 * wildcard is intentionally NOT matched here: it governs CORS headers, not
 * tenant resolution (otherwise a single wildcard client — e.g. the default —
 * would greedily claim every origin). Unknown origins fall back to the default
 * client via resolveClientFromRequest(), not here.
 */
function getClientByOrigin($origin)
{
    if (empty($origin)) {
        return false;
    }
    $db = acmeConnect();
    $rows = $db->query('SELECT ' . CLIENT_COLUMNS . ' FROM clients')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $origins = array_map('trim', explode(',', (string) $row['allowedOrigins']));
        if (in_array($origin, $origins, true)) {
            return $row;
        }
    }
    return false;
}

function listClients()
{
    $db = acmeConnect();
    $rows = $db->query('SELECT ' . CLIENT_COLUMNS . ' FROM clients ORDER BY name');
    return $rows ? $rows->fetchAll(PDO::FETCH_ASSOC) : array();
}

/**
 * Create a client. Generates the id and apiKey. Returns the new client row.
 */
function createClient($name, $slug, $allowedOrigins = '*', array $settings = array())
{
    $db = acmeConnect();
    $id = generateUuid();
    $apiKey = bin2hex(random_bytes(24));
    $stmt = $db->prepare('INSERT INTO clients (id, name, slug, apiKey, allowedOrigins, settings) VALUES (:id, :name, :slug, :key, :origins, :settings)');
    $stmt->execute(array(
        ':id' => $id,
        ':name' => $name,
        ':slug' => $slug,
        ':key' => $apiKey,
        ':origins' => $allowedOrigins,
        ':settings' => json_encode($settings),
    ));
    $stmt->closeCursor();
    return getClientById($id);
}

/**
 * Update a client's mutable fields.
 */
function updateClientRecord($id, $name, $allowedOrigins, array $settings)
{
    $db = acmeConnect();
    $sql = 'UPDATE clients SET name = :name, allowedOrigins = :origins, settings = :settings, updated_at = CURRENT_TIMESTAMP WHERE id = :id';
    $stmt = $db->prepare($sql);
    $stmt->execute(array(
        ':id' => $id,
        ':name' => $name,
        ':origins' => $allowedOrigins,
        ':settings' => json_encode($settings),
    ));
    $rows = $stmt->rowCount();
    $stmt->closeCursor();
    return $rows;
}

/**
 * Resolve the effective value of a per-client setting, falling back to the
 * global `configuration` table (and finally $default).
 *
 * @param array|false $client   client row (from a resolver) or false
 * @param string      $key      setting key (matches both the settings JSON key
 *                              and the global configuration `name`)
 * @param mixed       $default  final fallback
 */
function clientSetting($client, $key, $default = null)
{
    $settings = clientDecodeSettings($client);
    if (array_key_exists($key, $settings)) {
        return $settings[$key];
    }
    // Global fallback from the configuration table, if present.
    if (function_exists('getConfigData')) {
        $row = getConfigData($key);
        if ($row && isset($row['data'])) {
            return $row['data'];
        }
    }
    return $default;
}

/**
 * Resolve the request's client from the X-Client-Key header, then the Origin
 * header, falling back to the default client. Returns false if resolution fails
 * entirely (e.g. the clients table does not exist yet), which callers treat as
 * unscoped/legacy behavior.
 *
 * @return array|false
 */
function resolveClientFromRequest()
{
    try {
        $key = isset($_SERVER['HTTP_X_CLIENT_KEY']) ? trim($_SERVER['HTTP_X_CLIENT_KEY']) : '';
        if ($key !== '') {
            $client = getClientByApiKey($key);
            if ($client) {
                return $client;
            }
        }
        // Public tenant selector by slug (X-Client-Slug header or ?client=). Safe
        // to expose (like a Disqus shortname); used by the embed widget so its
        // API calls resolve to the right tenant without shipping the API key.
        $slug = isset($_SERVER['HTTP_X_CLIENT_SLUG']) ? trim($_SERVER['HTTP_X_CLIENT_SLUG']) : '';
        if ($slug === '' && isset($_GET['client'])) {
            $slug = trim((string) $_GET['client']);
        }
        if ($slug !== '') {
            $client = getClientBySlug(preg_replace('/[^a-zA-Z0-9_-]/', '', $slug));
            if ($client) {
                return $client;
            }
        }
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? trim($_SERVER['HTTP_ORIGIN']) : '';
        if ($origin !== '') {
            $client = getClientByOrigin($origin);
            if ($client) {
                return $client;
            }
        }
        return getDefaultClient();
    } catch (Exception $e) {
        return false;
    }
}

/** True when a per-client setting is truthy ('true', '1', true, 1). */
function clientSettingBool($client, $key, $default = false)
{
    $val = clientSetting($client, $key, $default);
    if (is_bool($val)) {
        return $val;
    }
    return in_array(strtolower((string) $val), array('1', 'true', 'yes', 'on'), true);
}
