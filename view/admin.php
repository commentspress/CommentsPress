<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
if (isset($_SESSION['loggedin'])) {
    // header('location: /acme/');
    $clientId = $_SESSION['clientData']['id'];
    $reviewArray = getUserReviews($clientId);
}
?>
<!DOCTYPE html>
<html lang="en">

<?php include '../common/head.php'; ?>

<body class="admin-page">
    <header>
        <?php include '../common/header.php'; ?>
    </header>

    <main>
        <?php if (isset($_SESSION['loggedin'])) { ?>

            <section class="admin-section">
                <h1>Dashboard — <?php echo htmlspecialchars($_SESSION['clientData']['displayName']) ?></h1>
                <?php if (isset($_SESSION['message'])) {
                    echo '<div class="message">' . $_SESSION['message'] . '</div>';
                    // unset message after displaying it
                    unset($_SESSION['message']);
                } ?>

                <?php
                // Dashboard stat cards (admins).
                if ((int) $_SESSION['clientData']['clientLevel'] > 1 && function_exists('getDashboardStats')) {
                    $dashScope = isset($adminClientId) ? $adminClientId : null;
                    $stats = getDashboardStats($dashScope);
                    ?>
                    <div class="cp-grid">
                        <div class="cp-stat <?php echo $stats['pendingComments'] > 0 ? 'cp-stat-alert' : ''; ?>">
                            <div class="cp-stat-num"><?php echo (int) $stats['pendingComments']; ?></div>
                            <div class="cp-stat-label">Pending</div>
                        </div>
                        <div class="cp-stat">
                            <div class="cp-stat-num"><?php echo (int) $stats['totalComments']; ?></div>
                            <div class="cp-stat-label">Comments</div>
                        </div>
                        <div class="cp-stat">
                            <div class="cp-stat-num"><?php echo (int) $stats['threads']; ?></div>
                            <div class="cp-stat-label">Chats</div>
                        </div>
                        <div class="cp-stat">
                            <div class="cp-stat-num"><?php echo (int) $stats['contactForms']; ?></div>
                            <div class="cp-stat-label">Messages</div>
                        </div>
                        <?php if ((int) $_SESSION['clientData']['clientLevel'] >= 3) { ?>
                            <div class="cp-stat">
                                <div class="cp-stat-num"><?php echo (int) $stats['clients']; ?></div>
                                <div class="cp-stat-label">Clients</div>
                            </div>
                        <?php } ?>
                    </div>
                <?php } ?>

                <ul>
                    <li>Email: <?= htmlspecialchars($_SESSION['clientData']['email']) ?></li>
                    <li>User Level: <?= htmlspecialchars($_SESSION['clientData']['clientLevel']) ?></li>
                </ul>

                <?php
                echo "<p><a href='" . cp_url('accounts/?action=modClient') . "'>Update Account Information</a></p>";
                if ($_SESSION['clientData']['clientLevel'] > 1) {
                    echo "<h1>Administrative Functions</h1>";
                    echo '<a href="' . cp_url('admin/?action=testEmail') . '">Test Email</a>';
                    echo '<p><a href="' . cp_url('admin/?action=updateConfig') . '">Update Configuration</a></p>';
                    echo '<p><a href="' . cp_url('admin/?action=sso') . '">SSO Settings (Facebook / Google)</a></p>';
                    echo '<p><a href="' . cp_url('admin/?action=contactForms') . '">View Messages</a></p>';
                    echo '<p><a href="' . cp_url('admin/?action=managePages') . '">Manage Pages</a></p>';
                    echo "<p>use the link below to moderate comments.</p>";
                    echo '<p><a href="' . cp_url('admin/?action=moderate') . '">Moderate</a></p>';
                    echo '<p><a href="' . cp_url('admin/?action=flagged') . '">Flagged Comments</a></p>';
                    echo '<p><a href="' . cp_url('admin/?action=conversations') . '">Conversations (chat)</a></p>';
                    // link to API docs (Swagger UI) for admins
                    echo '<p><a href="' . cp_url('docs/swagger.php') . '">API Docs (Swagger)</a></p>';
                    // multi-client (tenant) management + roles — superadmin only
                    if ((int) $_SESSION['clientData']['clientLevel'] >= 3) {
                        echo '<p><a href="' . cp_url('admin/?action=clients') . '">Clients (multi-site)</a></p>';
                        echo '<p><a href="' . cp_url('admin/?action=roles') . '">Roles</a></p>';
                    }
                    // database maintenance
                    if (function_exists('migrator_current_version') && function_exists('acmeConnect')) {
                        $dbVersion = null;
                        $pendingCount = null;
                        try {
                            $adminDb = acmeConnect();
                            $dbVersion = migrator_current_version($adminDb);
                            $pendingCount = count(migrator_pending($adminDb, migrator_dir()));
                        } catch (\Throwable $th) {
                            // ignore; show upgrade link regardless
                        }
                        echo '<p><a href="' . cp_url('admin/?action=upgradeDb') . '">Upgrade Database</a>';
                        if ($pendingCount !== null) {
                            echo ' <span class="hint">(schema ' . htmlspecialchars($dbVersion ?: 'none')
                                . ($pendingCount > 0 ? ', ' . (int) $pendingCount . ' pending' : ', up to date') . ')</span>';
                        }
                        echo '</p>';
                    }
                }
                ?>
                <p class="hint">CommentsPress v<?php echo htmlspecialchars(defined('APP_VERSION') ? APP_VERSION : 'unknown'); ?></p>

                <?php if (isset($reviewArray) && count($reviewArray)) { ?>
                    <h3>Manage Your Comments</h3>
                    <div class="userReviewList">
                        <ul>
                            <?php foreach ($reviewArray as $review) { ?>
                                <li>(Created on <?php echo date("d F, Y", strtotime($review['created_at'])) ?>):
                                    <p><?php echo $review['commentText'] ?></p>
                                    <a href='<?php echo cp_url('comments?action=mod&reviewId='); ?><?php echo $review['reviewId'] ?>' title='Click to modify'>Edit</a>
                                    | <a href='<?php echo cp_url('comments?action=del&reviewId='); ?><?php echo $review['reviewId'] ?>' title='Click to Confirm Delete'>Delete</a>
                                </li>

                            <?php } ?>
                        </ul>
                    </div>
                <?php } ?>
                <hr>
            </section>
        <?php } ?>
    </main>

    <footer class="text-center">
        <!-- Footer Text  -->
        <?php include '../common/footer.php'; ?>
    </footer>
</body>

</html>