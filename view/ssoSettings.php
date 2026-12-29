<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
if (!isset($_SESSION['loggedin']) || $_SESSION['clientData']['clientLevel'] < 3) {
    header('Location: ' . cp_url('admin/'));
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
            <p>Configure OAuth2 credentials. Leave the ID empty to disable a provider. Redirect URI must match the URL configured in the provider dashboard (e.g. <code><?php echo isset($_SERVER['HTTP_HOST']) ? 'https://' . htmlspecialchars($_SERVER['HTTP_HOST']) : ''; ?><?php echo cp_url('accounts/?action=oauth_callback'); ?></code>).</p>
            <form action="<?php echo cp_url('admin/'); ?>" method="post">
                <input type="hidden" name="action" value="saveSsoSettings">
                <?php
                // Registry-driven: render a section per provider with its stored keys.
                $labelFor = function ($storedKey) {
                    $map = array(
                        'app_id' => 'App ID', 'app_secret' => 'App Secret',
                        'client_id' => 'Client ID', 'client_secret' => 'Client Secret',
                        'redirect_uri' => 'Redirect URI', 'scopes' => 'Scopes',
                        'auth_url' => 'Authorization URL', 'token_url' => 'Token URL',
                        'userinfo_url' => 'Userinfo URL',
                    );
                    return isset($map[$storedKey]) ? $map[$storedKey] : ucwords(str_replace('_', ' ', $storedKey));
                };
                foreach (sso_providers() as $providerId => $def) {
                    echo '<h2>' . htmlspecialchars($def['label']) . '</h2>';
                    foreach (ssoStoredKeys($providerId) as $storedKey) {
                        $name = 'sso_' . $providerId . '_' . $storedKey;
                        echo '<div class="form-block"><label>' . htmlspecialchars($labelFor($storedKey)) . '</label>';
                        if (isSecretConfig($name)) {
                            $hint = $val($name) !== '' ? 'Saved. Leave empty to keep it.' : 'Not set';
                            echo '<input type="password" autocomplete="new-password" name="' . $name . '" value="" placeholder="' . $hint . '"></div>';
                        } else {
                            echo '<input type="text" name="' . $name . '" value="' . $val($name) . '"></div>';
                        }
                    }
                }
                ?>
                <div class="form-actions">
                <input type="submit" class="btn red" value="Save SSO Settings">
                </div>
            </form>
            <p><a href="<?php echo cp_url('admin/?action=updateConfig'); ?>">Back to Configuration</a></p>
        </section>
    </main>
    <footer class="text-center">
        <?php include '../common/footer.php'; ?>
    </footer>
</body>
</html>
