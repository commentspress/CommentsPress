<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../library/db.php';
// configurations model
function getContactFormEmails()
{
    return getConfigData('contactFormEmails');
}

/** Whether a setting is a credential, which pages must not print back. */
function isSecretConfig($name)
{
    return preg_match('/(secret|password|token|key)$/i', (string) $name) === 1;
}

/** Whether a setting has its own form, with checks the list of all settings does not make. */
function isManagedConfig($name)
{
    return $name === 'comments_version' || $name === 'customCss' || preg_match('/^(cache|email)_/', (string) $name) === 1;
}

function updateConfig($input)
{
    $db = acmeConnect();
    // The SQL statement to be used with the database
    $sql = '
    UPDATE configuration SET data=:data, name=:name WHERE id = :id';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':id', $input['id'], PDO::PARAM_STR);
    $stmt->bindValue(':data', $input['data'], PDO::PARAM_STR);
    $stmt->bindValue(':name', $input['name'], PDO::PARAM_STR);
    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    settingsChanged();
    return $rowsChanged;
}

function addConfig($input)
{
    // Create a connection object using the acme connection function
    $db = acmeConnect();
    // The SQL statement
    $sql = 'INSERT INTO configuration(name, data)
    VALUES(:name,:data)';

    // Create the prepared statement using the acme connection
    $stmt = $db->prepare($sql);
    // The next four lines replace the placeholders in the SQL
    // statement with the actual values in the variables
    // and tells the database the type of data it is
    $stmt->bindValue(':data', $input['data'], PDO::PARAM_STR);
    $stmt->bindValue(':name', $input['name'], PDO::PARAM_STR);

    // Insert the data
    $stmt->execute();
    // Ask how many rows changed as a result of our insert
    $rowsChanged = $stmt->rowCount();
    // Close the database interaction
    $stmt->closeCursor();
    settingsChanged();
    // Return the indication of success (rows changed)
    return $rowsChanged;
}

/** The row of one setting, or false. A request reads all of them once, since a page needs dozens. */
function getConfigData($name)
{
    // Tests swap the database under the running code.
    if (!isset($GLOBALS['cp_settings']) || isset($GLOBALS['acme_test_db'])) {
        $GLOBALS['cp_settings'] = array_column(getConfig(), null, 'name');
    }
    return isset($GLOBALS['cp_settings'][$name]) ? $GLOBALS['cp_settings'][$name] : false;
}

/** Read the settings again when they are next needed, and have the comments looked up again too. */
function settingsChanged()
{
    unset($GLOBALS['cp_settings']);
    commentsChanged();
}

/**
 * Whether the site holds as many records as the setting max_records allows. The
 * public demo has one, so visitors cannot fill its database. Everything they can
 * add counts. Without the setting there is no limit.
 */
function recordsFull()
{
    $row = getConfigData('max_records');
    $max = $row && ctype_digit((string) $row['data']) ? (int) $row['data'] : 0;
    if ($max === 0) {
        return false;
    }
    $counts = array_map(function ($table) {
        return '(SELECT COUNT(*) FROM ' . $table . ')';
    }, array('users', 'pages', 'comments', 'commentVotes', 'flaggedComment', 'contactForms', 'threads', 'conversations', 'clients', 'user_client_roles'));
    // A guest's first comment on a new page adds three: the guest, the page and the comment.
    return (int) acmeConnect()->query('SELECT ' . implode(' + ', $counts))->fetchColumn() > $max - 3;
}

/** What to tell someone when recordsFull(). */
function recordsFullMessage()
{
    return 'This site is full, so nothing can be added.' . (defined('DEMO') && DEMO ? ' The demo is emptied every night.' : '');
}

/**
 * Call this after changing anything a list of comments shows. Lists are stored
 * under this mark. It is in the database, so it counts for every server and
 * whether or not the cache can be reached.
 */
function commentsChanged()
{
    storeConfigValue('comments_version', bin2hex(random_bytes(8)));
}

/** The mark lists of comments are stored under. */
function commentsVersion()
{
    $row = getConfigData('comments_version');
    if (!$row) {
        commentsChanged();
        $row = getConfigData('comments_version');
    }
    return $row['data'];
}

/** Whether the API documentation at /docs/ is on. It is until an admin turns it off. */
function apiDocsOn()
{
    $row = getConfigData('apiDocs');
    return !$row || $row['data'] !== 'false';
}

/** The websites every site is limited to: '*' for any, or addresses separated by commas. */
function allowedWebsites()
{
    $row = getConfigData('allowedOrigins');
    return $row && (string) $row['data'] !== '' ? (string) $row['data'] : '*';
}

/**
 * Tidy a typed list of websites: '*' for any, or addresses such as
 * https://example.com. Returns false for an entry that is not one.
 */
function cleanWebsites($typed)
{
    $list = array();
    foreach (preg_split('/[\s,]+/', (string) $typed, -1, PREG_SPLIT_NO_EMPTY) as $site) {
        $site = strtolower(rtrim($site, '/'));
        if ($site !== '*' && !preg_match('#^https?://[a-z0-9.-]+(:\d+)?$#', $site)) {
            return false;
        }
        $list[] = $site;
    }
    return !$list || in_array('*', $list, true) ? '*' : implode(', ', array_unique($list));
}

function getConfig()
{
    $db = acmeConnect();
    $sql = 'SELECT * FROM configuration';
    $stmt = $db->prepare($sql);
    $stmt->execute();
    $prodInfo = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
}

/**
 * Set a config value by name (insert or update). Returns true on success.
 * @param string $name
 * @param string $data
 * @return bool
 */
function setConfigValue($name, $data)
{
    storeConfigValue($name, $data);
    settingsChanged();
    return true;
}

function storeConfigValue($name, $data)
{
    $db = acmeConnect();
    // Driver-agnostic upsert keyed on the unique `name` column.
    $sql = db_upsert_sql($db, 'configuration', array('name', 'data'), array('name'), array('data'));

    $stmt = $db->prepare($sql);
    $stmt->bindValue(':name', $name, PDO::PARAM_STR);
    $stmt->bindValue(':data', $data, PDO::PARAM_STR);
    $stmt->execute();
    $stmt->closeCursor();
    unset($GLOBALS['cp_settings']);
}
