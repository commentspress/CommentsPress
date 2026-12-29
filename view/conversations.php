<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
if (!isset($_SESSION['loggedin']) || $_SESSION['clientData']['clientLevel'] < 2) {
    header('Location: ' . cp_url('accounts/'));
    exit;
}
$threadList = isset($threadList) ? $threadList : array();
$threadMessages = isset($threadMessages) ? $threadMessages : array();
$activeThreadId = isset($activeThreadId) ? $activeThreadId : '';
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
            <h1>Conversations</h1>
            <?php if (isset($_SESSION['message'])) {
                echo '<div class="message">' . $_SESSION['message'] . '</div>';
                unset($_SESSION['message']);
            } ?>

            <p>Chat threads from the site's chat widget. Open a thread to read it and reply as an agent.</p>

            <h3>Threads</h3>
            <div class="userReviewList">
                <?php if (empty($threadList)) { ?>
                    <p>No conversations yet.</p>
                <?php } else {
                    foreach ($threadList as $t) { ?>
                        <div>
                            <a href="<?php echo cp_url('admin/?action=conversations&threadId='); ?><?php echo htmlspecialchars(urlencode($t['id'])); ?>">
                                Thread <?php echo htmlspecialchars(substr($t['id'], 0, 8)); ?>…
                            </a>
                            — <?php echo (int) $t['messageCount']; ?> message(s)
                            <?php echo !empty($t['email']) ? ' · ' . htmlspecialchars($t['email']) : ''; ?>
                            <span class="cp-muted"><?php echo htmlspecialchars($t['created_at']); ?></span>
                        </div>
                    <?php }
                } ?>
            </div>

            <?php if ($activeThreadId) { ?>
                <h3>Thread <?php echo htmlspecialchars(substr($activeThreadId, 0, 8)); ?>…</h3>
                <div class="userReviewList">
                    <?php foreach ($threadMessages as $m) { ?>
                        <div>
                            <strong><?php echo !empty($m['userId']) ? 'Agent' : 'Visitor/Bot'; ?>:</strong>
                            <?php echo htmlspecialchars($m['message']); ?>
                            <br /><span class="cp-muted"><?php echo htmlspecialchars($m['created_at']); ?></span>
                            <hr />
                        </div>
                    <?php } ?>
                </div>
                <form action="<?php echo cp_url('admin/'); ?>" method="post">
                    <input type="hidden" name="action" value="replyThread">
                    <input type="hidden" name="threadId" value="<?php echo htmlspecialchars($activeThreadId); ?>">
                    <div class="form-block">
                        <label>Reply as agent</label>
                        <textarea name="message" rows="3" class="long" required></textarea>
                    </div>
                    <input type="submit" class="btn red" value="Send Reply">
                </form>
            <?php } ?>
        </section>
    </main>

    <footer class="text-center">
        <?php include '../common/footer.php'; ?>
    </footer>
</body>

</html>
