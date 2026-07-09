<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
// Superadmin only: managing tenants is a global operation.
if (!isset($_SESSION['loggedin']) || $_SESSION['clientData']['clientLevel'] < 3) {
    header('location: /accounts/');
    exit;
}
$clientRows = array();
try {
    $clientRows = listClients();
} catch (\Throwable $th) {
    $_SESSION['message'] = "<p class='notice'>Could not load clients. Has the database been upgraded? (Admin → Upgrade Database)</p>";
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
        <section class="admin-section">
            <h1>Clients (tenants)</h1>
            <?php if (isset($_SESSION['message'])) {
                echo '<div class="message">' . $_SESSION['message'] . '</div>';
                unset($_SESSION['message']);
            } ?>

            <p>Each client is an independent site (e.g. blog1, blog2). Embeds authenticate with the client's API key (<code>X-Client-Key</code> header) or a matching origin.</p>

            <h3>Existing clients</h3>
            <div class="userReviewList">
                <?php foreach ($clientRows as $row) {
                    $settings = clientDecodeSettings($row);
                ?>
                    <div>
                        <strong><?php echo htmlspecialchars($row['name']); ?></strong>
                        (slug: <code><?php echo htmlspecialchars($row['slug']); ?></code>)
                        <br />API key: <code><?php echo htmlspecialchars($row['apiKey']); ?></code>
                        <br />Allowed origins: <?php echo htmlspecialchars($row['allowedOrigins']); ?>
                        <br />Settings:
                        anonymous=<?php echo !empty($settings['anonymousComments']) ? 'yes' : 'no'; ?>,
                        moderate=<?php echo !empty($settings['moderateComments']) ? 'yes' : 'no'; ?>,
                        unlimitedReplies=<?php echo !empty($settings['unlimitedReplies']) ? 'yes' : 'no'; ?>
                        <hr />
                    </div>
                <?php } ?>
            </div>

            <h3>Add a client</h3>
            <form action="/admin/" method="post">
                <label>Name *</label><br />
                <input name="name" class="long" type="text" required><br />
                <label>Slug *</label><br />
                <input name="slug" class="long" type="text" required><br />
                <label>Allowed origins (comma-separated, or *)</label><br />
                <input name="allowedOrigins" class="long" type="text" value="*"><br />
                <label><input type="checkbox" name="anonymousComments" value="1"> Allow anonymous comments</label><br />
                <label><input type="checkbox" name="moderateComments" value="1"> Moderate comments</label><br />
                <label><input type="checkbox" name="unlimitedReplies" value="1"> Unlimited reply nesting</label><br />
                <input type="hidden" name="action" value="createClient">
                <input type="submit" class="btn red" value="Create Client">
            </form>
            <hr>
        </section>
    </main>

    <footer class="text-center">
        <?php include '../common/footer.php'; ?>
    </footer>
</body>

</html>
