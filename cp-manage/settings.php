<?php
/**
 * Superadmin settings: email, sign-in providers and the stored configuration.
 */
// The demo's reset puts the allowed websites back, so visitors may try that one.
if (DEMO && !in_array($action, array('updateConfig', 'sso', 'saveAllowedOrigins'), true)) {
    admin_done('Nothing was saved. Settings cannot be changed on the demo.', $action === 'saveSsoSettings' ? 'sso' : 'updateConfig', true);
}
switch ($action) {
    case 'saveMail':
        require_once __DIR__ . '/../library/installer.php';
        $post = function ($name) {
            return trim((string) filter_input(INPUT_POST, $name));
        };
        $problem = '';
        $recipients = array_filter(array_map('trim', explode(',', $post('contactFormEmails'))));
        foreach ($recipients as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                $problem = $address . ' is not an email address.';
            }
        }
        $method = $post('app_mail_method');
        if (!array_key_exists($method, installer_mail_methods())) {
            $problem = 'Choose how email is sent.';
        } elseif ($method === 'smtp' && $post('mail_host') === '') {
            $problem = 'Enter the SMTP server, or turn email off.';
        } elseif ($method === 'sendgrid' && $post('mail_sendgrid_key') === '' && empty(getConfigData('mail_sendgrid_key')['data'])) {
            $problem = 'Enter the SendGrid API key, or turn email off.';
        } elseif ($post('mail_from') !== '' && !filter_var($post('mail_from'), FILTER_VALIDATE_EMAIL)) {
            $problem = 'The From address is not an email address.';
        } elseif ($post('site_url') !== '' && !preg_match('#^https?://[^\s?\#]+$#i', $post('site_url'))) {
            $problem = 'The address of this site must start with https:// or http://.';
        }
        if ($problem !== '') {
            admin_done('Nothing was saved. ' . $problem, 'updateConfig', true);
        }
        setConfigValue('contactFormEmails', implode(',', $recipients));
        setConfigValue('site_url', rtrim($post('site_url'), '/'));
        foreach (array('app_mail_method', 'mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_password', 'mail_from', 'mail_reply_to', 'mail_sendgrid_key') as $key) {
            if (!(isSecretConfig($key) && $post($key) === '')) {
                setConfigValue($key, $post($key));
            }
        }
        if (filter_input(INPUT_POST, 'test')) {
            // The mail settings are read when a request starts, so the test needs a new one.
            header('Location: ' . cp_url('cp-manage/?action=testEmail'));
            exit;
        }
        admin_done('Email settings saved.', 'updateConfig');
        break;
    case 'testEmail':
        $formEmails = getContactFormEmails();
        if (sentTestEmail($formEmails)) {
            admin_done('Saved, and a test email was sent to ' . $formEmails['data'] . '.', 'updateConfig');
        }
        admin_done('The test email was not sent. Email is off, or the settings are wrong. The server log has the reason.', 'updateConfig', true);
        break;
    case 'saveApiDocs':
        $on = (bool) filter_input(INPUT_POST, 'apiDocs');
        setConfigValue('apiDocs', $on ? 'true' : 'false');
        admin_done($on ? 'The API documentation is on.' : 'The API documentation is off.', 'updateConfig');
        break;
    case 'saveAllowedOrigins':
        $websites = cleanWebsites(filter_input(INPUT_POST, 'allowedOrigins'));
        if ($websites === false) {
            admin_done('Nothing was saved. Enter addresses such as https://example.com, without a page after them, or *.', 'updateConfig', true);
        }
        setConfigValue('allowedOrigins', $websites);
        admin_done($websites === '*' ? 'Any website may use CommentsPress, unless its site has its own list.' : 'Only these websites may use CommentsPress: ' . $websites . '.', 'updateConfig');
        break;
    case 'updateConfigData':
    case 'addConfigData':
        $configInput = array(
            'id' => filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT),
            'name' => trim((string) filter_input(INPUT_POST, 'name')),
            'data' => trim((string) filter_input(INPUT_POST, 'data')),
        );
        foreach (getConfig() as $stored) {
            if ($action === 'updateConfigData' && $stored['id'] == $configInput['id'] && isSecretConfig($stored['name']) && $configInput['data'] === '') {
                admin_done($stored['name'] . ' was left as it is. Type a new value to change it.', 'updateConfig');
            }
            if ($action === 'updateConfigData' && $stored['id'] == $configInput['id'] && isSsoCredential($stored['name'])) {
                admin_done('Nothing was saved. Change that one under Sign-in providers.', 'updateConfig', true);
            }
        }
        try {
            $action === 'addConfigData' ? addConfig($configInput) : updateConfig($configInput);
        } catch (\Throwable $th) {
            error_log('CommentsPress settings: ' . $th->getMessage());
            admin_done($configInput['name'] . ' was not saved. A setting with that name may exist already.', 'updateConfig', true);
        }
        admin_done($configInput['name'] . ' saved.', 'updateConfig');
        break;
    case 'sso':
        include __DIR__ . '/../view/ssoSettings.php';
        break;
    case 'saveSsoSettings':
        foreach (sso_providers() as $providerId => $def) {
            if (filter_input(INPUT_POST, 'remove_' . $providerId)) {
                foreach ($def['configKeys'] as $storedKey) {
                    setConfigValue('sso_' . $providerId . '_' . $storedKey, '');
                }
                continue;
            }
            foreach (ssoStoredKeys($providerId) as $storedKey) {
                $key = 'sso_' . $providerId . '_' . $storedKey;
                $val = filter_input(INPUT_POST, $key);
                // An ID or secret is entered once. It has to be removed before there can be another.
                if (is_string($val) && !(isSsoCredential($key) && ($val === '' || ssoConfigValue($key) !== ''))) {
                    setConfigValue($key, trim($val));
                }
            }
        }
        admin_done('Sign-in providers saved.', 'sso');
        break;
    default:
        include __DIR__ . '/../view/updateConfig.php';
}
