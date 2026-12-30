<?php
/**
 * Admin settings: DB/Mail/SSO configuration (updateConfig, updateConfigData, addConfigData, testEmail).
 */
switch ($action) {
    case 'testEmail':
        $formEmails = getContactFormEmails();
        $_SESSION['message'] = sentTestEmail($formEmails)
            ? "<p class='notice'>Test email sent to " . htmlspecialchars($formEmails['data']) . ".</p>"
            : "<p class='notice'>The test email was not sent. Email is off, or the mail settings are wrong; the server log has the reason.</p>";
        include $GLOBALS['root'] . 'view/admin.php';
        break;
    case 'updateConfig':
        $rows = getConfig();
        include $GLOBALS['root'] . 'view/updateConfig.php';
        break;
    case 'updateConfigData':
        $configInput = array();
        $configInput['name'] = trim((string) filter_input(INPUT_POST, 'name'));
        $configInput['data'] = trim((string) filter_input(INPUT_POST, 'data'));
        $configInput['id'] = filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);
        foreach (getConfig() as $stored) {
            if ($stored['id'] == $configInput['id'] && isSecretConfig($stored['name']) && $configInput['data'] === '') {
                $_SESSION['message'] = "<p class='notice'>" . htmlspecialchars($stored['name']) . " was left as it is. Type a new value to change it.</p>";
                include $GLOBALS['root'] . 'view/updateConfig.php';
                exit;
            }
        }
        try {
            $updateResult = updateConfig($configInput);
        } catch (\Throwable $th) {
            if (isset($th->errorInfo)) {
                $_SESSION['message'] = "<p class='notice'>Error. Updating config " . $configInput['id'] . ".<br/>" . htmlspecialchars(json_encode($th->errorInfo)) . "</p>";
            } else {
                $_SESSION['message'] = "<p class='notice'>Error. Updating config " . $configInput['id'] . ".</p>";
            }
            include $GLOBALS['root'] . 'view/updateConfig.php';
            exit;
        }
        $_SESSION['message'] = $updateResult
            ? "<p class='notice'>Config " . $configInput['id'] . " was updated successfuly.</p>"
            : "<p class='notice'>Error. Updating config " . $configInput['id'] . ".</p>";
        include $GLOBALS['root'] . 'view/updateConfig.php';
        break;
    case 'addConfigData':
        $configInput = array();
        $configInput['name'] = trim((string) filter_input(INPUT_POST, 'name'));
        $configInput['data'] = trim((string) filter_input(INPUT_POST, 'data'));
        try {
            $updateResult = addConfig($configInput);
        } catch (\Throwable $th) {
            if (isset($th->errorInfo)) {
                $_SESSION['message'] = "<p class='notice'>Error. Adding config " . htmlspecialchars($configInput['name']) . ".<br/>" . htmlspecialchars(json_encode($th->errorInfo)) . "</p>";
            } else {
                $_SESSION['message'] = "<p class='notice'>Error. Adding config " . htmlspecialchars($configInput['name']) . ".</p>";
            }
            include $GLOBALS['root'] . 'view/updateConfig.php';
            exit;
        }
        $_SESSION['message'] = $updateResult
            ? "<p class='notice'>Config " . htmlspecialchars($configInput['name']) . " was added successfuly.</p>"
            : "<p class='notice'>Error. Adding config " . htmlspecialchars($configInput['name']) . ".</p>";
        include $GLOBALS['root'] . 'view/updateConfig.php';
        break;
    case 'sso':
        $rows = getConfig();
        include $GLOBALS['root'] . 'view/ssoSettings.php';
        break;
    case 'saveSsoSettings':
        // Build the saved-key list from the provider registry so new providers
        // (GitHub, Microsoft, generic OIDC) are handled automatically.
        $keys = array();
        foreach (array_keys(sso_providers()) as $providerId) {
            foreach (ssoStoredKeys($providerId) as $storedKey) {
                $keys[] = 'sso_' . $providerId . '_' . $storedKey;
            }
        }
        foreach ($keys as $key) {
            $val = filter_input(INPUT_POST, $key);
            if (is_string($val) && !(isSecretConfig($key) && $val === '')) {
                setConfigValue($key, trim($val));
            }
        }
        $_SESSION['message'] = "<p class='notice'>SSO settings saved.</p>";
        $rows = getConfig();
        include $GLOBALS['root'] . 'view/ssoSettings.php';
        break;
    default:
        $rows = getConfig();
        include $GLOBALS['root'] . 'view/updateConfig.php';
}
