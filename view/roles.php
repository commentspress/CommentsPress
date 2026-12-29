<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
// Superadmin only: role assignment is a privileged, cross-tenant operation.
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
            <h1>Roles</h1>
            <?php if (isset($_SESSION['message'])) {
                echo '<div class="message">' . $_SESSION['message'] . '</div>';
                unset($_SESSION['message']);
            } ?>

            <p>Assign a user a per-client role. Roles rank low&nbsp;&rarr;&nbsp;high:
                <strong>user &lt; author &lt; moderator &lt; admin</strong>.
                Global superadmins (account level 3) already have full access to every client.</p>

            <h3>Assign a role</h3>
            <form action="<?php echo cp_url('admin/'); ?>" method="post">
                <label>User email *</label><br />
                <input name="email" class="long" type="email" required><br />
                <label>Client *</label><br />
                <select name="clientId" required>
                    <?php foreach ($clientRows as $row) { ?>
                        <option value="<?php echo htmlspecialchars($row['id']); ?>"><?php echo htmlspecialchars($row['name']); ?> (<?php echo htmlspecialchars($row['slug']); ?>)</option>
                    <?php } ?>
                </select><br />
                <label>Role *</label><br />
                <select name="role" required>
                    <option value="user">user (remove elevated role)</option>
                    <option value="author">author</option>
                    <option value="moderator">moderator</option>
                    <option value="admin">admin</option>
                </select><br />
                <input type="hidden" name="action" value="assignRole">
                <input type="submit" class="btn red" value="Assign Role">
            </form>
            <hr>
        </section>
    </main>

    <footer class="text-center">
        <?php include '../common/footer.php'; ?>
    </footer>
</body>

</html>
