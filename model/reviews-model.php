<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/configuration-model.php';
// reviews model

function getUserReviews($clientId)
{
    $db = acmeConnect();
    $sql = 'SELECT c.*, c.commentText AS "commentText", p.slug FROM comments c JOIN pages p ON c.pageId = p.id WHERE c.userId = :clientId AND c.deleted_at IS NULL ORDER BY c.created_at DESC';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':clientId', $clientId, PDO::PARAM_STR);
    $stmt->execute();
    $prodInfo = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
}

/**
 * get config data options and current page status
 */
function getPageStatus($slug, $clientId = null)
{
    $db = acmeConnect();
    // When a clientId is supplied, page lookups are scoped to that tenant so a
    // slug may exist independently per client. When null, behavior is unscoped
    // (single-tenant / legacy callers).
    $pageWhere = 'p.slug = :slug' . ($clientId !== null ? ' AND p.clientId = :cid' : '');
    $sql = "SELECT (SELECT c.data FROM configuration  c WHERE c.name = 'manualPages') as \"manualPages\",
    (SELECT c.data FROM configuration  c WHERE c.name = 'unlimitedReplies') as \"unlimitedReplies\",
    (SELECT c.data FROM configuration  c WHERE c.name = 'moderateComments') as \"moderateComments\",
    (SELECT p.id FROM pages p WHERE " . $pageWhere . ') as id,
    (SELECT p.deleted_at FROM pages p WHERE ' . $pageWhere . ') as "deletedAt",
    (SELECT p.lockedComments FROM pages p WHERE ' . $pageWhere . ') as "lockedComments"';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':slug', $slug, PDO::PARAM_STR);
    if ($clientId !== null) {
        $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
    }
    $stmt->execute();
    $prodInfo = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
}

function buildTree(array $elements, $userId, $parentId = "")
{

    $branch = array();

    foreach ($elements as $element) {
        // clean up userids that dont match
        if ($element['userId'] != $userId) {
            unset($element['userId']);
        }
        if ((empty($parentId) && empty($element['parentId'])) || (!empty($element['parentId']) && !empty($parentId) && $element['parentId'] == $parentId)) {
            $children = buildTree($elements, $userId, $element['id']);

            if ($children) {
                $element['children'] = $children;
            }

            $branch[] = $element;
        }
    }

    return $branch;
}


/**
 * grab a pages reviews, maybe also grab unapproved one that user owns
 */
function getPageComments($slug, $moderatedComments, $userId, $isAdmin, $clientId = null)
{
    // see a logged in users unapproved comments, maybe separate call
    // see the logged in users deleted comments
    $db = acmeConnect();
    $approvedText = $moderatedComments ? "c.approved, c.reviewed_at, " : "";
    $clientClause = $clientId !== null ? ' and p.clientId = :cid' : '';
    $sql = 'SELECT c.id, c.commentText AS "commentText", c.parentId AS "parentId", u.displayName AS "displayName", ' . $approvedText . 'c.created_at, c.updated_at, c.userId AS "userId"
        FROM comments c join pages p on c.pageId = p.id join users u on u.id = c.userId WHERE p.slug = :slug and p.deleted_at  is null and c.deleted_at is null' . $clientClause;
    // if not admin and moderated query by approved or user id
    if (!$isAdmin && $moderatedComments) {
        if (isset($userId)) {
            $sql .= ' and (c.approved = 1 or c.userId = :userId)';
        } else {
            $sql .= ' and c.approved = 1';
        }
    }

    // A site without moderation shows comments nobody reviewed, not rejected ones.
    if (!$isAdmin && !$moderatedComments) {
        $sql .= ' and (c.approved is null or c.approved <> 0)';
    }

    $sql .= ' order by c.created_at asc';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':slug', $slug, PDO::PARAM_STR);
    if ($clientId !== null) {
        $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
    }
    if (!$isAdmin && $moderatedComments && isset($userId)) {
        $stmt->bindValue(':userId', $userId, PDO::PARAM_STR);
    }
    $stmt->execute();
    $prodInfo = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();

    return buildTree($prodInfo, $userId);
}

function getComment($reviewId)
{
    $db = acmeConnect();
    $sql = 'SELECT c.*, c.commentText AS "commentText", c.userId AS "userId", c.pageId AS "pageId", c.parentId AS "parentId" FROM comments c WHERE c.id = :reviewId';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':reviewId', $reviewId, PDO::PARAM_STR);
    $stmt->execute();
    $prodInfo = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
}

/**
 * The client whose page a comment is on, or null when there is none.
 */
function getCommentClientId($id)
{
    try {
        $stmt = acmeConnect()->prepare('SELECT p.clientId AS "clientId" FROM comments c JOIN pages p ON p.id = c.pageId WHERE c.id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_STR);
        $stmt->execute();
        $clientId = $stmt->fetchColumn();
        $stmt->closeCursor();
        return $clientId ? $clientId : null;
    } catch (Exception $e) {
        return null; // a database from before clients existed
    }
}

/**
 * create a comment and return new uuid
 */
function createComment($userId, $pageId, $parentId, $body)
{
    $db = acmeConnect();
    $id = generateUuid();
    $sql = "
    INSERT INTO comments(id, commentText, userId,pageId, parentId)
    VALUES(:id, :body,:userId, :pageId, :parentId);";
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':id', $id, PDO::PARAM_STR);
    $stmt->bindValue(':body', $body, PDO::PARAM_STR);
    $stmt->bindValue(':userId', $userId, PDO::PARAM_STR);
    $stmt->bindValue(':pageId', $pageId, PDO::PARAM_STR);
    $stmt->bindValue(':parentId', $parentId, PDO::PARAM_STR);
    $stmt->execute();
    // Ask how many rows changed as a result of our insert
    $rowsChanged = $stmt->rowCount();

    // Close the database interaction
    $stmt->closeCursor();
    commentsChanged();
    // Return the indication of success (rows changed)
    return array('rowsChanged' => $rowsChanged, 'lastId' => $id);
}

function getUnapprovedReviews($clientId = null)
{
    $db = acmeConnect();
    $clientClause = $clientId !== null ? ' AND p.clientId = :cid' : '';
    $sql = 'SELECT c.*, c.commentText AS "commentText", c.parentId AS "parentId", c.userId AS "userId", p.slug, u.displayName AS "displayName", u.guestEmail AS "guestEmail", parent.commentText AS "parentText"
        FROM comments as c join pages as p on c.pageId = p.id LEFT JOIN users u ON u.id = c.userId LEFT JOIN comments parent ON parent.id = c.parentId WHERE (c.approved is null or c.approved != 1) and c.deleted_at is null' . $clientClause . ' ORDER BY c.created_at asc';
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
 * List flagged comments (optionally scoped to a client) with the flag details
 * and the comment/page they belong to, for moderator review.
 */
function getFlaggedComments($clientId = null)
{
    $db = acmeConnect();
    $clientClause = $clientId !== null ? ' AND p.clientId = :cid' : '';
    $sql = 'SELECT f.id AS "flagId", f.type, f.message AS "flagMessage", f.created_at AS "flaggedAt",
                   c.id, c.commentText AS "commentText", c.approved, c.userId AS "userId", p.slug
            FROM flaggedComment f
            JOIN comments c ON c.id = f.commentId
            JOIN pages p ON p.id = c.pageId
            WHERE c.deleted_at is null' . $clientClause . '
            ORDER BY f.created_at desc';
    $stmt = $db->prepare($sql);
    if ($clientId !== null) {
        $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $rows;
}


function getReview($reviewId)
{
    $db = acmeConnect();
    $sql = 'SELECT c.id, c.commentText AS "commentText", c.parentId AS "parentId", c.userId AS "userId", u.displayName AS "displayName", c.created_at, c.updated_at, c.reviewed_at FROM comments c join pages p on c.pageId = p.id join users u on u.id = c.userId WHERE p.deleted_at  is null and c.deleted_at is null AND c.id = :reviewId';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':reviewId', $reviewId, PDO::PARAM_STR);
    $stmt->execute();
    $prodInfo = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $prodInfo;
}

function deleteReview($reviewId)
{
    $db = acmeConnect();
    $sql = 'DELETE FROM comments WHERE id = :reviewId';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':reviewId', $reviewId, PDO::PARAM_STR);
    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    commentsChanged();
    return $rowsChanged;
}

/**
 * update body of a comment
 */
function updateUserComment($id, $body)
{
    $db = acmeConnect();
    // The SQL statement to be used with the database
    // An approved comment waits for review again. A rejected one stays rejected.
    $sql = '
    UPDATE comments SET commentText=:reviewText, approved=CASE WHEN approved = 1 THEN NULL ELSE approved END WHERE id = :reviewId';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':reviewId', $id, PDO::PARAM_STR);
    $stmt->bindValue(':reviewText', $body, PDO::PARAM_STR);
    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    commentsChanged();
    return $rowsChanged;
}


/**
 * set delete_at to date value
 */
function deleteUserComment($id)
{
    $db = acmeConnect();
    // The SQL statement to be used with the database
    $sql = '
    UPDATE comments SET deleted_at=CURRENT_TIMESTAMP WHERE id = :reviewId';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':reviewId', $id, PDO::PARAM_STR);

    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    commentsChanged();
    return $rowsChanged;
}
/**
 * change a comment approved number, id, approved, reviewed at changed. This
 * settles any reports of the comment, so they leave the list of flagged ones.
 */
function moderateComment($input)
{
    $db = acmeConnect();
    // The SQL statement to be used with the database
    $sql = '
    UPDATE comments SET  reviewed_at=CURRENT_TIMESTAMP, approved=:approved WHERE id=:id';

    $stmt = $db->prepare($sql);

    $stmt->bindValue(':id', $input['id'], PDO::PARAM_STR);
    $stmt->bindValue(':approved', $input['approved'], PDO::PARAM_STR);
    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    commentsChanged();
    $db->prepare('DELETE FROM flaggedComment WHERE commentId = :id')->execute(array(':id' => $input['id']));
    return $rowsChanged;
}
/**
 * Update a review
 */
function updateReview(
    $reviewId,
    $reviewText,
    $reviewDate,
    $invId,
    $clientId
) {
    // Create a connection
    $db = acmeConnect();
    // The SQL statement to be used with the database
    $sql = '
    UPDATE reviews SET reviewText=:reviewText,reviewDate=:reviewDate,invId=:invId,clientId=:clientId WHERE reviewId = :reviewId';

    $stmt = $db->prepare($sql);
    $stmt->bindValue(':reviewId', $reviewId, PDO::PARAM_INT);
    $stmt->bindValue(':reviewText', $reviewText, PDO::PARAM_STR);
    $stmt->bindValue(':reviewDate', $reviewDate, PDO::PARAM_STR);
    $stmt->bindValue(':clientId', $clientId, PDO::PARAM_INT);
    $stmt->bindValue(':invId', $invId, PDO::PARAM_INT);
    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    return $rowsChanged;
}

/**
 * Return the current vote (row) a user has cast on a comment, or false.
 */
function getUserVote($commentId, $userId)
{
    $db = acmeConnect();
    $sql = 'SELECT * FROM commentVotes WHERE commentId = :cid AND userId = :uid';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':cid', $commentId, PDO::PARAM_STR);
    $stmt->bindValue(':uid', $userId, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $row;
}

/**
 * Cast (or change) a user's vote on a comment. $value must be -1, 0, or 1.
 * One vote per user per comment. Returns the aggregate score after voting.
 */
function voteComment($commentId, $userId, $value)
{
    $db = acmeConnect();
    $existing = getUserVote($commentId, $userId);
    if ($existing && isset($existing['id'])) {
        $sql = 'UPDATE commentVotes SET value = :value, updated_at = CURRENT_TIMESTAMP WHERE id = :id';
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':value', $value, PDO::PARAM_INT);
        $stmt->bindValue(':id', $existing['id'], PDO::PARAM_STR);
        $stmt->execute();
        $stmt->closeCursor();
    } else {
        $id = generateUuid();
        $sql = 'INSERT INTO commentVotes (id, commentId, userId, value) VALUES (:id, :cid, :uid, :value)';
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':id', $id, PDO::PARAM_STR);
        $stmt->bindValue(':cid', $commentId, PDO::PARAM_STR);
        $stmt->bindValue(':uid', $userId, PDO::PARAM_STR);
        $stmt->bindValue(':value', $value, PDO::PARAM_INT);
        $stmt->execute();
        $stmt->closeCursor();
    }
    return getCommentVoteScore($commentId);
}

/**
 * Aggregate vote score (sum of values) for a comment.
 */
function getCommentVoteScore($commentId)
{
    $db = acmeConnect();
    $sql = 'SELECT COALESCE(SUM(value), 0) as score FROM commentVotes WHERE commentId = :cid';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':cid', $commentId, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return (int) ($row ? $row['score'] : 0);
}

/**
 * Flag a comment as spam or offensive. Returns rows changed.
 */
function flagComment($commentId, $userId, $message, $type = 'spam')
{
    if ($type !== 'spam' && $type !== 'offensive') {
        $type = 'spam';
    }
    $db = acmeConnect();
    $sql = 'INSERT INTO flaggedComment (commentId, userId, message, type) VALUES (:cid, :uid, :msg, :type)';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':cid', $commentId, PDO::PARAM_STR);
    $stmt->bindValue(':uid', $userId, PDO::PARAM_STR);
    $stmt->bindValue(':msg', $message, PDO::PARAM_STR);
    $stmt->bindValue(':type', $type, PDO::PARAM_STR);
    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    return $rowsChanged;
}

/** The accounts whose report of a comment nobody has dealt with yet. */
function getCommentFlaggers($commentId)
{
    $stmt = acmeConnect()->prepare('SELECT userId FROM flaggedComment WHERE commentId = :cid');
    $stmt->execute(array(':cid' => $commentId));
    $users = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $stmt->closeCursor();
    return $users;
}

/**
 * add a review to a product by client id
 */
function addReview($reviewText, $reviewDate, $invId, $clientId)
{
    // Create a connection object using the acme connection function
    $db = acmeConnect();
    // The SQL statement
    $sql = 'INSERT INTO reviews (reviewText, reviewDate, invId, clientId) VALUES (:reviewText, :reviewDate, :invId, :clientId)';

    // Create the prepared statement using the acme connection
    $stmt = $db->prepare($sql);
    // The next four lines replace the placeholders in the SQL
    // statement with the actual values in the variables
    // and tells the database the type of data it is
    $stmt->bindValue(':reviewText', $reviewText, PDO::PARAM_STR);
    $stmt->bindValue(':reviewDate', $reviewDate, PDO::PARAM_STR);
    $stmt->bindValue(':invId', $invId, PDO::PARAM_INT);
    $stmt->bindValue(':clientId', $clientId, PDO::PARAM_INT);

    // Insert the data
    $stmt->execute();
    // Ask how many rows changed as a result of our insert
    $rowsChanged = $stmt->rowCount();
    // Close the database interaction
    $stmt->closeCursor();
    // Return the indication of success (rows changed)
    return $rowsChanged;
}
