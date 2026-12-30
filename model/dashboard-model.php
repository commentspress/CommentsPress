<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}

/**
 * Aggregate counts for the admin dashboard. Optionally scoped to a client.
 * Each count is computed independently and defensively: a missing table (e.g.
 * pre-migration threads/clients) yields 0 rather than an error.
 */
function getDashboardStats($clientId = null)
{
    $db = acmeConnect();
    $scoped = $clientId !== null;

    $count = function ($sql, $bindClient) use ($db, $clientId) {
        try {
            $stmt = $db->prepare($sql);
            if ($bindClient) {
                $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
            }
            $stmt->execute();
            $n = (int) $stmt->fetchColumn();
            $stmt->closeCursor();
            return $n;
        } catch (Exception $e) {
            return 0;
        }
    };

    $pageJoin = ' JOIN pages p ON p.id = c.pageId';
    $clientWhere = $scoped ? ' AND p.clientId = :cid' : '';

    return array(
        'pendingComments' => $count(
            'SELECT COUNT(*) FROM comments c' . $pageJoin .
            ' WHERE c.deleted_at IS NULL AND (c.approved IS NULL OR c.approved != 1)' . $clientWhere,
            $scoped
        ),
        'totalComments' => $count(
            'SELECT COUNT(*) FROM comments c' . $pageJoin . ' WHERE c.deleted_at IS NULL' . $clientWhere,
            $scoped
        ),
        'flagged' => $count(
            'SELECT COUNT(DISTINCT c.id) FROM flaggedComment f JOIN comments c ON c.id = f.commentId' . $pageJoin . ' WHERE c.deleted_at IS NULL' . $clientWhere,
            $scoped
        ),
        'threads' => $count(
            'SELECT COUNT(*) FROM threads t' . ($scoped ? ' WHERE t.clientId = :cid' : ''),
            $scoped
        ),
        'contactForms' => $count(
            'SELECT COUNT(*) FROM contactForms f' . ($scoped ? ' WHERE f.clientId = :cid' : ''),
            $scoped
        ),
        'clients' => $count('SELECT COUNT(*) FROM clients', false),
    );
}
