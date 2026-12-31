<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/configuration-model.php';


function getPages($clientId = null)
{
    $db = acmeConnect();
    $clientClause = $clientId !== null ? ' WHERE p.clientId = :cid' : '';
    $sql = 'SELECT p.*, p.lockedComments AS "lockedComments", COALESCE(COUNT(c.id), 0) as "TotalComments" FROM pages p LEFT OUTER JOIN comments c ON p.id = c.pageId'
        . $clientClause . '
    GROUP BY p.id
    ORDER BY p.slug;';
    $stmt = $db->prepare($sql);
    if ($clientId !== null) {
        $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
    }
    $stmt->execute();
    $prodInfo = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
}
/**
 * used when adding comments to auto create a page
 */
function createPage($slug, $clientId = null)
{
    $db = acmeConnect();
    $id = generateUuid();
    if ($clientId !== null) {
        $sql = 'INSERT INTO pages(id,slug,lockedComments,clientId) VALUES(:id,:slug,0,:cid)';
    } else {
        $sql = 'INSERT INTO pages(id,slug,lockedComments) VALUES(:id,:slug,0)';
    }
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':id', $id, PDO::PARAM_STR);
    $stmt->bindValue(':slug', $slug, PDO::PARAM_STR);
    if ($clientId !== null) {
        $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
    }
    $stmt->execute();
    // Ask how many rows changed as a result of our insert
    $rowsChanged = $stmt->rowCount();
    // Close the database interaction
    $stmt->closeCursor();
    commentsChanged();
    // Return the indication of success (rows changed)
    return $rowsChanged;
}
/**
 * add a new page as admin
 */
function addPage($slug, $lockedComments, $clientId = null)
{
    // Create a connection object using the acme connection function
    $db = acmeConnect();
    // The SQL statement
    $id = generateUuid();
    if ($clientId !== null) {
        $sql = 'INSERT INTO pages(id,slug,lockedComments,clientId) VALUES(:id,:slug,:lockedComments,:cid);';
    } else {
        $sql = 'INSERT INTO pages(id,slug,lockedComments) VALUES(:id,:slug,:lockedComments);';
    }

    // Create the prepared statement using the acme connection
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':id', $id, PDO::PARAM_STR);
    $stmt->bindValue(':slug', $slug, PDO::PARAM_STR);
    $stmt->bindValue(':lockedComments', $lockedComments, PDO::PARAM_INT);
    if ($clientId !== null) {
        $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
    }

    // Insert the data
    $stmt->execute();
    // Ask how many rows changed as a result of our insert
    $rowsChanged = $stmt->rowCount();
    // Close the database interaction
    $stmt->closeCursor();
    commentsChanged();
    // Return the indication of success (rows changed)
    return $rowsChanged;
}

/** The client a page belongs to, or null when there is none. */
function getPageClientId($id)
{
    $stmt = acmeConnect()->prepare('SELECT clientId FROM pages WHERE id = :id');
    $stmt->execute(array(':id' => $id));
    $clientId = $stmt->fetchColumn();
    $stmt->closeCursor();
    return $clientId ? $clientId : null;
}

/**
 * set delete_at to date value
 */
function deletePage($id){
    $db = acmeConnect();
    // The SQL statement to be used with the database
    $sql = '
    UPDATE pages SET deleted_at=CURRENT_TIMESTAMP WHERE id = :id';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':id', $id, PDO::PARAM_STR);

    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    commentsChanged();
    return $rowsChanged;
}

function updatePage($input)
{
    // Create a connection object using the acme connection function
    $db = acmeConnect();
    // The SQL statement
    $sql = '
    UPDATE pages SET slug=:slug, lockedComments=:lockedComments, deleted_at=null WHERE id = :id';

    // Create the prepared statement using the acme connection
    $stmt = $db->prepare($sql);
    // The next four lines replace the placeholders in the SQL
    // statement with the actual values in the variables
    // and tells the database the type of data it is
    $stmt->bindValue(':id', $input['id'], PDO::PARAM_STR);
    $stmt->bindValue(':slug', $input['slug'], PDO::PARAM_STR);
    $stmt->bindValue(':lockedComments', $input['lockedComments'], PDO::PARAM_INT);

    // Insert the data
    $stmt->execute();
    // Ask how many rows changed as a result of our insert
    $rowsChanged = $stmt->rowCount();
    // Close the database interaction
    $stmt->closeCursor();
    commentsChanged();
    // Return the indication of success (rows changed)
    return $rowsChanged;
}
