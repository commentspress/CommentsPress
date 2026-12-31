<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}

/**
 * Per-client roles model.
 *
 * Roles form a hierarchy (low -> high):
 *   user < author < moderator < admin < superadmin
 *
 * - `superadmin` is GLOBAL: any user with users.clientLevel = 3 is a superadmin
 *   for every client (kept for backward compatibility).
 * - Other roles are PER-CLIENT, stored in user_client_roles(userId, clientId, role).
 * - A user's effective role for a client is the highest of: their global level
 *   (clientLevel 3 => superadmin; clientLevel 2 => admin baseline) and any
 *   per-client role row.
 *
 * The "minimum role" checks power API/UI authorization.
 */

if (!function_exists('roleRank')) {
    /** @return int rank for a role name (unknown => 0). */
    function roleRank($role)
    {
        $ranks = array(
            'user'       => 1,
            'author'     => 2,
            'moderator'  => 3,
            'admin'      => 4,
            'superadmin' => 5,
        );
        $role = strtolower((string) $role);
        return isset($ranks[$role]) ? $ranks[$role] : 0;
    }
}

if (!function_exists('roleAtLeast')) {
    /** True when $role ranks at or above $minRole. */
    function roleAtLeast($role, $minRole)
    {
        return roleRank($role) >= roleRank($minRole);
    }
}

if (!function_exists('roleFromClientLevel')) {
    /**
     * Map the legacy global clientLevel to a baseline role.
     * 3 => superadmin, 2 => admin, else => user.
     */
    function roleFromClientLevel($clientLevel)
    {
        $lvl = (int) $clientLevel;
        if ($lvl >= 3) {
            return 'superadmin';
        }
        if ($lvl >= 2) {
            return 'admin';
        }
        return 'user';
    }
}

if (!function_exists('getUserClientRole')) {
    /**
     * The explicit per-client role row for a user, or null.
     * Returns null (rather than erroring) if the roles table is absent.
     */
    function getUserClientRole($userId, $clientId)
    {
        if (empty($userId) || empty($clientId)) {
            return null;
        }
        try {
            $db = acmeConnect();
            $stmt = $db->prepare('SELECT role FROM user_client_roles WHERE userId = :uid AND clientId = :cid');
            $stmt->bindValue(':uid', $userId, PDO::PARAM_STR);
            $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            return $row ? $row['role'] : null;
        } catch (Exception $e) {
            return null;
        }
    }
}

if (!function_exists('effectiveRole')) {
    /**
     * The effective role of a user (row) for a given client: the higher of the
     * global-level baseline and any explicit per-client role.
     *
     * @param array       $user     user row (must include clientLevel, id)
     * @param string|null $clientId resolved client id (null => global only)
     * @return string
     */
    function effectiveRole($user, $clientId)
    {
        if (!is_array($user)) {
            return 'user';
        }
        $baseline = roleFromClientLevel(isset($user['clientLevel']) ? $user['clientLevel'] : 1);
        // Superadmins outrank any per-client assignment.
        if ($baseline === 'superadmin') {
            return 'superadmin';
        }
        $perClient = ($clientId !== null && isset($user['id'])) ? getUserClientRole($user['id'], $clientId) : null;
        return $perClient !== null && roleRank($perClient) > roleRank($baseline) ? $perClient : $baseline;
    }
}

if (!function_exists('userCan')) {
    /**
     * Authorization check: does $user hold at least $minRole for $clientId?
     */
    function userCan($user, $clientId, $minRole)
    {
        return roleAtLeast(effectiveRole($user, $clientId), $minRole);
    }
}

if (!function_exists('sitesWithAdminRole')) {
    /** The sites this account moderates or administers; none on a database from before roles existed. */
    function sitesWithAdminRole($userId)
    {
        try {
            $stmt = acmeConnect()->prepare("SELECT c.id, c.name, r.role FROM user_client_roles r JOIN clients c ON c.id = r.clientId WHERE r.userId = :uid AND r.role IN ('moderator','admin') ORDER BY c.name");
            $stmt->execute(array(':uid' => $userId));
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return array();
        }
    }
}

if (!function_exists('adminSites')) {
    /**
     * The sites whose admin pages this account opens because of a role there,
     * as id, name and role. An account with rights on the whole install needs
     * no role: it gets null, which stands for every site.
     *
     * @return array[]|null
     */
    function adminSites($user)
    {
        if (!is_array($user) || empty($user['id'])) {
            return array();
        }
        return userCan($user, null, 'moderator') ? null : sitesWithAdminRole($user['id']);
    }
}

if (!function_exists('opensAdmin')) {
    /** Whether this account has any admin page to open. */
    function opensAdmin($user)
    {
        return adminSites($user) !== array();
    }
}

if (!function_exists('adminActionRole')) {
    /**
     * The role an admin action needs on the site it is about. Moderators look
     * after comments and chats. The site's messages and pages are for admins.
     */
    function adminActionRole($action)
    {
        return in_array($action, array('contactForms', 'replyContact', 'managePages', 'addPage', 'deleteUpdatePage'), true) ? 'admin' : 'moderator';
    }
}

if (!function_exists('hasRoleAboveUser')) {
    /** Whether this account has a role above plain user on any site. */
    function hasRoleAboveUser($userId)
    {
        try {
            $stmt = acmeConnect()->prepare("SELECT COUNT(*) FROM user_client_roles WHERE userId = :uid AND role <> 'user'");
            $stmt->execute(array(':uid' => $userId));
            return (int) $stmt->fetchColumn() > 0;
        } catch (Exception $e) {
            return false;
        }
    }
}

if (!function_exists('userSeesVersion')) {
    /**
     * Whether someone may see which version runs: anyone with a role above plain
     * user, on any site. Visitors and ordinary accounts may not.
     */
    function userSeesVersion($user)
    {
        if (!is_array($user) || empty($user['id'])) {
            return false;
        }
        return userCan($user, null, 'author') || hasRoleAboveUser($user['id']);
    }
}

if (!function_exists('setUserClientRole')) {
    /**
     * Assign (or clear) a user's per-client role. Passing role 'user' or null
     * removes any explicit assignment (falling back to the global baseline).
     *
     * @return bool
     */
    function setUserClientRole($userId, $clientId, $role)
    {
        $db = acmeConnect();
        // Remove existing assignment first (keeps it idempotent across drivers).
        $del = $db->prepare('DELETE FROM user_client_roles WHERE userId = :uid AND clientId = :cid');
        $del->execute(array(':uid' => $userId, ':cid' => $clientId));
        $del->closeCursor();

        $role = strtolower((string) $role);
        $valid = array('author', 'moderator', 'admin');
        if (!in_array($role, $valid, true)) {
            // 'user' or anything invalid => no explicit row (baseline applies).
            return true;
        }
        $ins = $db->prepare('INSERT INTO user_client_roles (userId, clientId, role) VALUES (:uid, :cid, :role)');
        $ins->execute(array(':uid' => $userId, ':cid' => $clientId, ':role' => $role));
        $ins->closeCursor();
        return true;
    }
}

if (!function_exists('listClientModerators')) {
    /**
     * User rows (id, email, displayName) who can moderate the given client:
     * explicit moderator/admin per-client roles plus global admins/superadmins
     * (clientLevel >= 2). Used for moderation notifications.
     *
     * @return array<int,array>
     */
    function listClientModerators($clientId)
    {
        $db = acmeConnect();
        $out = array();
        $seen = array();

        try {
            $stmt = $db->prepare(
                "SELECT u.id, u.email, u.displayName FROM user_client_roles r
                 JOIN users u ON u.id = r.userId
                 WHERE r.clientId = :cid AND r.role IN ('moderator','admin')"
            );
            $stmt->bindValue(':cid', $clientId, PDO::PARAM_STR);
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $out[] = $row;
                $seen[$row['id']] = true;
            }
            $stmt->closeCursor();
        } catch (Exception $e) {
            // roles table absent; fall through to global admins
        }

        $global = $db->query("SELECT id, email, displayName FROM users WHERE clientLevel >= 2");
        if ($global) {
            foreach ($global->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!isset($seen[$row['id']])) {
                    $out[] = $row;
                    $seen[$row['id']] = true;
                }
            }
        }
        return $out;
    }
}

if (!function_exists('listUserRoles')) {
    /** All explicit per-client role rows for a user (for admin display). */
    function listUserRoles($userId)
    {
        $db = acmeConnect();
        $stmt = $db->prepare('SELECT clientId, role FROM user_client_roles WHERE userId = :uid');
        $stmt->bindValue(':uid', $userId, PDO::PARAM_STR);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        return $rows;
    }
}
