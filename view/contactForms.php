<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
if (!isset($_SESSION['loggedin']) || $_SESSION['clientData']['clientLevel'] < 2) {
    header('Location: ' . cp_url('admin/'));
    // $clientId = $_SESSION['id'];
    // $reviewArray = getUserReviews($clientId);
} else {
    $contactForms = getContactForms();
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
                <h1><?php echo htmlspecialchars($_SESSION['clientData']['displayName']) ?></h1>
                <?php if (isset($_SESSION['message'])) {
                    echo '<div class="message">' . $_SESSION['message'] . '</div>';
                    // unset message after displaying it
                    unset($_SESSION['message']);
                } ?>

                <?php if (isset($contactForms) && count($contactForms)) { ?>
                    <h3>Messages</h3>
                    <div class="userReviewList">
                        <ul>
                            <?php foreach ($contactForms as $review) { ?>
                                <li><strong><?= htmlspecialchars((string) $review['id']) ?></strong> (Recieved on <?php echo date("d F, Y", strtotime($review['created_at'])) ?>):
                                    <br />
                                    <strong>Email:</strong>
                                    <?= htmlspecialchars((string) $review['email']) ?>
                                    <br />
                                    <strong>Subject:</strong>
                                    <?= htmlspecialchars((string) $review['subject']) ?>
                                    <br />

                                    <strong>Message:</strong>
                                    <p>
                                        <?= htmlspecialchars((string) $review['message']) ?>
                                    </p>
                                    <form action="<?php echo cp_url('admin/'); ?>" method="post" style="margin:.4rem 0;">
                                        <input type="hidden" name="action" value="replyContact">
                                        <input type="hidden" name="email" value="<?= htmlspecialchars($review['email']) ?>">
                                        <input type="hidden" name="subject" value="<?= htmlspecialchars($review['subject']) ?>">
                                        <textarea name="message" rows="2" class="long" placeholder="Reply to <?= htmlspecialchars($review['email']) ?>…" required></textarea>
                                        <button type="submit" class="btn">Reply (starts a conversation)</button>
                                    </form>
                                    <hr />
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