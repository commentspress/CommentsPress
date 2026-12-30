<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}
// conversations model

function getConversation($conversationId)
{
    $db = acmeConnect();
    $sql = 'SELECT c.id, c.message, c.created_at, c.userId AS "userId", c.threadId AS "threadId" FROM conversations c WHERE c.threadId = :id ORDER BY c.id';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':id', $conversationId, PDO::PARAM_STR);
    $stmt->execute();
    $prodInfo = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
}

function getMessage($id)
{
    $db = acmeConnect();
    $sql = 'SELECT c.* FROM conversations c where c.id = :id';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':id', $id, PDO::PARAM_STR);
    $stmt->execute();
    $prodInfo = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
}

function startThread($clientId = null, $email = null)
{
    $id = generateUuid();
    $db = acmeConnect();
    $sql = 'INSERT INTO threads(id, clientId, email) values(:id, :clientId, :email);';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':id', $id, PDO::PARAM_STR);
    $stmt->bindValue(':clientId', $clientId, $clientId === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->bindValue(':email', $email, $email === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    return array('rowsChanged' => $rowsChanged, 'lastId' => $id);
}

/**
 * Append a message to a thread. $userId identifies an authenticated author
 * (e.g. an admin/agent reply); null for anonymous/visitor or bot messages.
 */
function sendMessage($conversationId, $message, $userId = null)
{
    $db = acmeConnect();
    $sql = 'INSERT INTO conversations(threadId, message, userId)
        VALUES (:parentId, :message, :userId)';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':parentId', $conversationId, PDO::PARAM_STR);
    $stmt->bindValue(':message', $message, PDO::PARAM_STR);
    $stmt->bindValue(':userId', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $id = $db->lastinsertid();
    $stmt->closeCursor();
    return array('rowsChanged' => $rowsChanged, 'lastId' => $id);
}

/** Fetch a thread's header row (id, clientId, email, created_at) or false. */
function getThread($threadId)
{
    $db = acmeConnect();
    $stmt = $db->prepare('SELECT t.*, t.clientId AS "clientId" FROM threads t WHERE t.id = :id');
    $stmt->bindValue(':id', $threadId, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $row;
}

/** List threads for a client (most recent first) with a message count. */
function listThreads($clientId = null)
{
    $db = acmeConnect();
    $clientClause = $clientId !== null ? ' WHERE t.clientId = :cid' : '';
    $sql = 'SELECT t.id, t.email, t.created_at, COUNT(c.id) AS "messageCount"
            FROM threads t LEFT JOIN conversations c ON c.threadId = t.id' . $clientClause . '
            GROUP BY t.id, t.email, t.created_at ORDER BY t.created_at DESC';
    $stmt = $db->prepare($sql);
    if ($clientId !== null) {
        $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $rows;
}
