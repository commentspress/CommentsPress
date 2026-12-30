<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
if (!isset($_SESSION['loggedin']) || $_SESSION['clientData']['clientLevel'] < 2) {
    header('Location: ' . cp_url('accounts/'));
    exit;
}
$flaggedComments = isset($flaggedComments) ? $flaggedComments : array();
?>
<!DOCTYPE html>
<html lang="en">

<?php include '../common/head.php'; ?>

<body class="admin-page">
    <header>
        <?php include '../common/header.php'; ?>
    </header>

    <main>
        <section class="admin-section">
            <h1>Flagged comments</h1>
            <?php if (isset($_SESSION['message'])) {
                echo '<div class="message">' . $_SESSION['message'] . '</div>';
                unset($_SESSION['message']);
            } ?>

            <?php if (empty($flaggedComments)) { ?>
                <p>No flagged comments. 🎉</p>
            <?php } else { ?>
                <div class="userReviewList">
                    <?php foreach ($flaggedComments as $row) { ?>
                        <div>
                            <span class="pill"><?php echo htmlspecialchars($row['type']); ?></span>
                            on page <code><?php echo htmlspecialchars($row['slug']); ?></code>
                            <br /><em><?php echo htmlspecialchars($row['commentText']); ?></em>
                            <?php if (!empty($row['flagMessage'])) { ?>
                                <br />Reason: <?php echo htmlspecialchars($row['flagMessage']); ?>
                            <?php } ?>
                            <br />Status:
                            <?php echo ($row['approved'] === null || $row['approved'] === '') ? 'pending' : ((int) $row['approved'] === 1 ? 'approved' : 'rejected'); ?>
                            <form action="<?php echo cp_url('admin/'); ?>" method="post" style="margin-top:.4rem">
                                <input type="hidden" name="id" value="<?php echo htmlspecialchars($row['id']); ?>">
                                <input type="hidden" name="action" value="moderateComment">
                                <button type="submit" name="approve" value="1" class="btn">Approve</button>
                            </form>
                            <hr />
                        </div>
                    <?php } ?>
                </div>
            <?php } ?>
        </section>
    </main>

    <footer class="text-center">
        <?php include '../common/footer.php'; ?>
    </footer>
</body>

</html>
