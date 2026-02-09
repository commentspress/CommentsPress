<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
if (!isset($_SESSION['loggedin']) || $_SESSION['clientData']['clientLevel'] < 2) {
    header('location: /admin/');
    exit;
}
$ssoVal = function ($name) use ($rows) {
    foreach (isset($rows) && is_array($rows) ? $rows : array() as $r) {
        if (isset($r['name']) && $r['name'] === $name && isset($r['data'])) {
            return htmlspecialchars($r['data']);
        }
    }
    return '';
};
$row = function ($name) { return getConfigData($name); };
$val = function ($name) use ($row) {
    $r = $row($name);
    return ($r && isset($r['data'])) ? htmlspecialchars($r['data']) : '';
};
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
            <h1>SSO Settings (Facebook &amp; Google)</h1>
            <?php
            if (isset($_SESSION['message'])) {
                echo '<div class="message">' . $_SESSION['message'] . '</div>';
                unset($_SESSION['message']);
            }
            ?>
            <p>Configure OAuth2 credentials. Leave empty to disable a provider. Redirect URI must match the URL configured in the provider dashboard (e.g. <code><?php echo isset($_SERVER['HTTP_HOST']) ? 'https://' . $_SERVER['HTTP_HOST'] : ''; ?>/accounts/?action=oauth_callback</code>).</p>
            <form action="/admin/" method="post">
                <input type="hidden" name="action" value="saveSsoSettings">
                <h2>Facebook</h2>
                <div class="form-block"><label>App ID</label>
                <input type="text" name="sso_facebook_app_id" value="<?php echo $val('sso_facebook_app_id'); ?>"></div>
                <div class="form-block"><label>App Secret</label>
                <input type="text" name="sso_facebook_app_secret" value="<?php echo $val('sso_facebook_app_secret'); ?>"></div>
                <div class="form-block"><label>Redirect URI</label>
                <input type="text" name="sso_facebook_redirect_uri" value="<?php echo $val('sso_facebook_redirect_uri'); ?>"></div>
                <div class="form-block"><label>Scopes (comma-separated, e.g. email,public_profile)</label>
                <input type="text" name="sso_facebook_scopes" value="<?php echo $val('sso_facebook_scopes'); ?>"></div>
                <h2>Google</h2>
                <div class="form-block"><label>Client ID</label>
                <input type="text" name="sso_google_client_id" value="<?php echo $val('sso_google_client_id'); ?>"></div>
                <div class="form-block"><label>Client Secret</label>
                <input type="text" name="sso_google_client_secret" value="<?php echo $val('sso_google_client_secret'); ?>"></div>
                <div class="form-block"><label>Redirect URI</label>
                <input type="text" name="sso_google_redirect_uri" value="<?php echo $val('sso_google_redirect_uri'); ?>"></div>
                <div class="form-block"><label>Scopes (e.g. openid email profile)</label>
                <input type="text" name="sso_google_scopes" value="<?php echo $val('sso_google_scopes'); ?>"></div>
                <div class="form-actions">
                <input type="submit" class="btn red" value="Save SSO Settings">
                </div>
            </form>
            <p><a href="/admin/?action=updateConfig">Back to Configuration</a></p>
        </section>
    </main>
    <footer class="text-center">
        <?php include '../common/footer.php'; ?>
    </footer>
</body>
</html>
