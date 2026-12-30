<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
// Superadmin only: managing tenants is a global operation.
if (!isset($_SESSION['loggedin']) || $_SESSION['clientData']['clientLevel'] < 3) {
    header('Location: ' . cp_url('accounts/'));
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
                        <br /><a href="<?php echo cp_url('embed/comments.php?client='); ?><?php echo htmlspecialchars(urlencode($row['slug'])); ?>&slug=preview" target="_blank">Preview widget</a>
                        · <a href="<?php echo cp_url('embed/theme.css.php?client='); ?><?php echo htmlspecialchars(urlencode($row['slug'])); ?>" target="_blank">theme.css</a>
                        <hr />
                    </div>
                <?php } ?>
            </div>

            <h3>Add a client</h3>
            <form action="<?php echo cp_url('admin/'); ?>" method="post">
                <label>Name *</label><br />
                <input name="name" class="long" type="text" required><br />
                <label>Slug *</label><br />
                <input name="slug" class="long" type="text" required><br />
                <label>Allowed origins (comma-separated, or *)</label><br />
                <input name="allowedOrigins" class="long" type="text" value="*"><br />
                <label><input type="checkbox" name="anonymousComments" value="1"> Allow anonymous comments</label><br />
                <label><input type="checkbox" name="moderateComments" value="1"> Moderate comments</label><br />
                <label><input type="checkbox" name="unlimitedReplies" value="1"> Unlimited reply nesting</label><br />
                <fieldset style="margin-top:.6rem;">
                    <legend>Embed theme (optional)</legend>
                    <label>Accent color</label><br />
                    <input name="theme_colorAccent" type="text" placeholder="#2563eb"><br />
                    <label>Background color</label><br />
                    <input name="theme_colorBg" type="text" placeholder="#ffffff"><br />
                    <label>Text color</label><br />
                    <input name="theme_colorText" type="text" placeholder="#1a1a1a"><br />
                    <label>Mode</label><br />
                    <select name="theme_mode">
                        <option value="">(default)</option>
                        <option value="light">light</option>
                        <option value="dark">dark</option>
                        <option value="auto">auto</option>
                    </select><br />
                    <label>Avatar shape</label><br />
                    <select name="theme_avatarShape">
                        <option value="">(default)</option>
                        <option value="circle">circle</option>
                        <option value="square">square</option>
                    </select><br />
                    <label>Custom CSS</label><br />
                    <textarea name="customCss" rows="4" class="long" placeholder=".cp-comment { ... }"></textarea>
                </fieldset>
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
