<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}

function submitForm($subject, $body, $email, $clientId = null)
{
    $db = acmeConnect();
    $sql = 'INSERT INTO contactForms(email,subject,message,clientId)
    VALUES(:email,:subject,:body,:clientId)';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':email', $email, PDO::PARAM_STR);
    $stmt->bindValue(':subject', $subject, PDO::PARAM_STR);
    $stmt->bindValue(':body', $body, PDO::PARAM_STR);
    $stmt->bindValue(':clientId', $clientId, $clientId === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->execute();
    // Ask how many rows changed as a result of our insert
    $rowsChanged = $stmt->rowCount();
    // Close the database interaction
    $stmt->closeCursor();
    // Return the indication of success (rows changed)
    return $rowsChanged;
}


function getContactForms($clientId = null)
{
    $db = acmeConnect();
    $clientClause = $clientId !== null ? ' WHERE f.clientId = :cid' : '';
    $sql = 'SELECT f.*, f.clientId AS "clientId" FROM contactForms as f' . $clientClause . ' ORDER BY f.created_at DESC';
    $stmt = $db->prepare($sql);
    if ($clientId !== null) {
        $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
    }
    $stmt->execute();
    $prodInfo = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
}
