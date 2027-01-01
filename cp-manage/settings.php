<?php
/**
 * Superadmin settings: email, sign-in providers and the stored configuration.
 */
// The demo's reset puts the allowed websites back, so visitors may try that one.
if (DEMO && !in_array($action, array('updateConfig', 'sso', 'checkSso', 'emails', 'saveAllowedOrigins'), true)) {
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
    case 'emails':
        include __DIR__ . '/../view/emailTemplates.php';
        break;
    case 'saveEmailLook':
    case 'saveEmailTemplate':
        $text = function ($name) {
            return trim(str_replace("\r\n", "\n", (string) filter_input(INPUT_POST, $name)));
        };
        $templates = email_templates();
        if ($action === 'saveEmailLook') {
            $id = 'confirm';
            $prefix = '';
            $originals = email_look_defaults();
            $problem = $text('layout') !== '' && strpos($text('layout'), '{content}') === false
                ? 'The HTML needs {content}, or the emails have no text.' : '';
        } else {
            $id = $text('id');
            if (!isset($templates[$id])) {
                admin_done('There is no such email.', 'emails', true);
            }
            $prefix = $id . '_';
            $originals = array('subject' => $templates[$id]['subject'], 'body' => $templates[$id]['body']);
            $problem = email_template_problem($id, $text('subject'), $text('body'));
        }
        if ($problem !== '') {
            admin_done('Nothing was saved. ' . $problem, 'emails', true);
        }
        if (filter_input(INPUT_POST, 'preview')) {
            $texts = array();
            foreach ($originals as $name => $original) {
                $texts[$name] = $text($name) !== '' ? $text($name) : $original;
            }
            // Nothing in it can run or reach the admin pages.
            header("Content-Security-Policy: sandbox; default-src 'none'; img-src http: https: data:; font-src https:; style-src 'unsafe-inline' https:");
            echo email_render($id, $templates[$id]['values'], $texts)['html'];
            exit;
        }
        foreach ($originals as $name => $original) {
            email_text_save($prefix . $name, $text($name), $original);
        }
        if (filter_input(INPUT_POST, 'test')) {
            if (email_send($id, $me['email'], $templates[$id]['values'])) {
                admin_done('Saved, and a test was sent to ' . $me['email'] . '.', 'emails');
            }
            admin_done('Saved, but the test was not sent. Email is off, or the settings are wrong. The server log has the reason.', 'emails', true);
        }
        admin_done('Saved.', 'emails');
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
    case 'saveCss':
        setConfigValue('customCss', trim((string) filter_input(INPUT_POST, 'customCss')));
        admin_done('The CSS for all sites is saved.', 'updateConfig');
        break;
    case 'saveLimits':
        $proxies = clean_proxies(filter_input(INPUT_POST, 'trusted_proxies'));
        if ($proxies === false) {
            admin_done('Nothing was saved. Enter the proxies as addresses or ranges, such as 10.0.0.1 or 10.0.0.0/8.', 'updateConfig', true);
        }
        $numbers = array();
        foreach (rate_limits() as $name => $rule) {
            $numbers[$name] = trim((string) filter_input(INPUT_POST, 'limit_' . $name));
            if (!ctype_digit($numbers[$name]) || strlen($numbers[$name]) > 6) {
                admin_done('Nothing was saved. ' . $rule['label'] . ' needs a whole number, or 0 for no limit.', 'updateConfig', true);
            }
        }
        foreach ($numbers as $name => $number) {
            setConfigValue('limit_' . $name, $number);
        }
        setConfigValue('trusted_proxies', $proxies);
        $on = (bool) filter_input(INPUT_POST, 'limits');
        setConfigValue('limits', $on ? 'true' : 'false');
        admin_done($on ? 'The limits are saved.' : 'The limits are saved and off. The one on wrong passwords stays.', 'updateConfig');
        break;
    case 'saveCache':
        $driver = (string) filter_input(INPUT_POST, 'cache_driver');
        $server = trim((string) filter_input(INPUT_POST, 'cache_server'));
        $password = (string) filter_input(INPUT_POST, 'cache_password');
        if ($driver === '') {
            $server = $password = '';
        } else {
            $stored = array();
            foreach (array('cache_driver', 'cache_server', 'cache_password') as $name) {
                $row = getConfigData($name);
                $stored[$name] = $row ? (string) $row['data'] : '';
            }
            // A stored password only goes to the server it was typed for.
            if ($password === '' && $driver === $stored['cache_driver'] && $server === $stored['cache_server']) {
                $password = $stored['cache_password'];
            }
            try {
                cache_connect($driver, $server, $password);
            } catch (RuntimeException $e) {
                admin_done('Nothing was saved. ' . $e->getMessage(), 'updateConfig', true);
            }
        }
        setConfigValue('cache_driver', $driver);
        setConfigValue('cache_server', $server);
        setConfigValue('cache_password', $password);
        cache_local_store()->delete('server-down');
        admin_done($driver === '' ? 'Saved. No server is used.' : cache_servers()[$driver]['label'] . ' answered and is used from now on.', 'updateConfig');
        break;
    case 'updateConfigData':
    case 'addConfigData':
        $configInput = array(
            'id' => filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT),
            'name' => trim((string) filter_input(INPUT_POST, 'name')),
            'data' => trim((string) filter_input(INPUT_POST, 'data')),
        );
        if (isManagedConfig($configInput['name'])) {
            admin_done('Nothing was saved. That one has its own form or is not meant to be changed.', 'updateConfig', true);
        }
        foreach (getConfig() as $stored) {
            if ($action === 'updateConfigData' && $stored['id'] == $configInput['id'] && isManagedConfig($stored['name'])) {
                admin_done('Nothing was saved. That one has its own form or is not meant to be changed.', 'updateConfig', true);
            }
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
    case 'checkSso':
        $blocked = array();
        foreach (ssoEnabledProviders() as $providerId) {
            $problem = ssoConnectionError($providerId);
            if ($problem !== '') {
                $blocked[] = sso_provider_def($providerId)['label'] . ' (' . $problem . ')';
            }
        }
        admin_done($blocked
            ? 'This server cannot connect to ' . implode(', ', $blocked) . ', so nobody can sign in with it. Ask your host to allow outgoing connections.'
            : 'This server can connect to every provider that is on.', 'sso', (bool) $blocked);
        break;
    default:
        include __DIR__ . '/../view/updateConfig.php';
}
