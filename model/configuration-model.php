<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../library/db.php';
// configurations model
function getContactFormEmails()
{
    $db = acmeConnect();
    $sql = "SELECT * FROM configuration WHERE name = 'contactFormEmails'";
    $stmt = $db->prepare($sql);
    $stmt->execute();
    $prodInfo = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
}

/** Whether a setting is a credential, which pages must not print back. */
function isSecretConfig($name)
{
    return preg_match('/(secret|password|token|key)$/i', (string) $name) === 1;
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
    // Return the indication of success (rows changed)
    return $rowsChanged;
}

function getConfigData($name)
{
    $db = acmeConnect();
    $sql = 'SELECT * FROM configuration WHERE name=:name';

    $stmt = $db->prepare($sql);
    $stmt->bindValue(':name', $name, PDO::PARAM_STR);

    $stmt->execute();
    $prodInfo = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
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
    $db = acmeConnect();
    // Driver-agnostic upsert keyed on the unique `name` column.
    $sql = db_upsert_sql($db, 'configuration', array('name', 'data'), array('name'), array('data'));

    $stmt = $db->prepare($sql);
    $stmt->bindValue(':name', $name, PDO::PARAM_STR);
    $stmt->bindValue(':data', $data, PDO::PARAM_STR);
    $stmt->execute();
    $stmt->closeCursor();
    return true;
}
