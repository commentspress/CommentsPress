<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}

if (!function_exists('cp_install_value')) {
    /** A submitted value, escaped for an attribute. */
    function cp_install_value(array $in, $name)
    {
        return htmlspecialchars(isset($in[$name]) ? $in[$name] : '', ENT_QUOTES);
    }
}

if (!function_exists('cp_install_field')) {
    /**
     * One labelled input with its hint and, when the field failed, its error.
     *
     * @param array $o type, hint, placeholder, autocomplete, required
     */
    function cp_install_field(array $in, array $errors, $name, $label, array $o = array())
    {
        $id = 'cp-' . str_replace('_', '-', $name);
        $described = array();
        echo '<div class="form-block">';
        echo '<label for="' . $id . '">' . htmlspecialchars($label) . '</label>';
        // An error says what to do, so it takes the hint's place.
        $hint = !isset($errors[$name]) && !empty($o['hint']) ? $o['hint'] : '';
        if ($hint !== '') {
            $described[] = $id . '-hint';
        }
        if (isset($errors[$name])) {
            $described[] = $id . '-error';
        }
        echo '<input id="' . $id . '" name="' . $name . '" type="' . (isset($o['type']) ? $o['type'] : 'text') . '"'
            . ' value="' . cp_install_value($in, $name) . '"'
            . (isset($o['placeholder']) ? ' placeholder="' . htmlspecialchars($o['placeholder'], ENT_QUOTES) . '"' : '')
            . (isset($o['autocomplete']) ? ' autocomplete="' . $o['autocomplete'] . '"' : '')
            . (!empty($o['required']) ? ' required' : '')
            . (isset($errors[$name]) ? ' aria-invalid="true"' : '')
            . (!empty($described) ? ' aria-describedby="' . implode(' ', $described) . '"' : '')
            . ' spellcheck="false" autocapitalize="off">';
        if (isset($errors[$name])) {
            echo '<p class="cp-field-error" id="' . $id . '-error">' . htmlspecialchars($errors[$name]) . '</p>';
        }
        if ($hint !== '') {
            echo '<p class="hint" id="' . $id . '-hint">' . htmlspecialchars($hint) . '</p>';
        }
        echo '</div>';
    }
}

$driver = isset($in['db_driver']) ? $in['db_driver'] : 'mysql';
$mailMethod = isset($in['mail_method']) ? $in['mail_method'] : 'disabled';
$mailOpen = $mailMethod !== 'disabled' || count(array_intersect(array_keys($errors), array('mail_host', 'mail_sendgrid_key', 'mail_from'))) > 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Set up CommentsPress</title>
    <link rel="icon" type="image/svg+xml" href="../images/site/logo.svg">
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="../css/app.css">
</head>
<body class="admin-page cp-install">
    <header>
        <div id="topNav">
            <figure>
                <?php include dirname(__DIR__) . '/common/brand.php'; ?>
            </figure>
        </div>
    </header>
    <main>
        <section class="admin-section">
            <h1>Set up CommentsPress</h1>

            <?php if (!$configWritable) { ?>
                <div class="message error" role="alert">
                    The <code>config</code> folder is not writable by the web server, so the settings cannot be saved. Change its permissions, then reload this page.
                </div>
            <?php } ?>

            <?php if (!empty($errors)) { ?>
                <div class="message error" role="alert">
                    <?php if (count($errors) === 1) {
                        echo htmlspecialchars(reset($errors));
                    } else { ?>
                        Nothing was installed. Fix these and try again:
                        <ul>
                            <?php foreach ($errors as $problem) {
                                echo '<li>' . htmlspecialchars($problem) . '</li>';
                            } ?>
                        </ul>
                    <?php } ?>
                </div>
            <?php } ?>

            <form method="post" action="" id="install-form">
                <fieldset class="box">
                    <legend class="box-title">Database</legend>
                    <div class="form-block">
                        <label for="cp-db-driver">Type</label>
                        <select name="db_driver" id="cp-db-driver">
                            <?php foreach (installer_drivers() as $value => $label) {
                                echo '<option value="' . $value . '"' . ($driver === $value ? ' selected' : '') . '>' . htmlspecialchars($label) . '</option>';
                            } ?>
                        </select>
                    </div>
                    <div data-cp-driver="mysql pgsql">
                        <?php
                        cp_install_field($in, $errors, 'db_server', 'Host', array('placeholder' => 'localhost'));
                        cp_install_field($in, $errors, 'db_port', 'Port', array('placeholder' => '3306'));
                        cp_install_field($in, $errors, 'db_name', 'Database name', array('hint' => 'An empty database. It is created for you if this account is allowed to.'));
                        cp_install_field($in, $errors, 'db_username', 'Username', array('autocomplete' => 'off'));
                        cp_install_field($in, $errors, 'db_password', 'Password', array('type' => 'password', 'autocomplete' => 'off'));
                        ?>
                    </div>
                    <div data-cp-driver="sqlite">
                        <?php cp_install_field($in, $errors, 'db_sqlite_path', 'File', array(
                            'placeholder' => $sqliteExample,
                            'hint' => 'The full path on the server. Keep the file outside the web folder if you can. It is created if it does not exist.',
                        )); ?>
                    </div>
                    <div class="form-block" data-cp-driver="mysql">
                        <label class="cp-check">
                            <input type="checkbox" name="sample_data" value="1"<?php echo !empty($in['sample_data']) ? ' checked' : ''; ?> aria-describedby="cp-sample-hint">
                            Add sample data
                        </label>
                        <p class="hint" id="cp-sample-hint">Test pages, comments and accounts whose password is public. Only for trying things out.</p>
                    </div>
                    <?php if (isset($errors['database'])) { ?>
                        <p class="cp-field-error"><?php echo htmlspecialchars($errors['database']); ?></p>
                    <?php } ?>
                </fieldset>

                <fieldset class="box">
                    <legend class="box-title">Admin account</legend>
                    <?php
                    cp_install_field($in, $errors, 'admin_email', 'Email', array('type' => 'email', 'autocomplete' => 'username', 'required' => true));
                    cp_install_field($in, $errors, 'admin_password', 'Password', array(
                        'type' => 'password',
                        'autocomplete' => 'new-password',
                        'required' => true,
                        'hint' => 'At least 8 characters, with an upper-case letter, a lower-case letter, a number and a symbol.',
                    ));
                    ?>
                </fieldset>

                <details class="box"<?php echo $mailOpen ? ' open' : ''; ?>>
                    <summary class="box-title">Email <span class="cp-optional">optional</span></summary>
                    <div class="form-block">
                        <label for="cp-mail-method">Send email through</label>
                        <select name="mail_method" id="cp-mail-method" aria-describedby="cp-mail-method-hint">
                            <?php foreach (installer_mail_methods() as $value => $label) {
                                echo '<option value="' . $value . '"' . ($mailMethod === $value ? ' selected' : '') . '>' . htmlspecialchars($label) . '</option>';
                            } ?>
                        </select>
                        <p class="hint" id="cp-mail-method-hint">Used to tell moderators about new comments and to deliver contact form messages.</p>
                    </div>
                    <div data-cp-mail="smtp">
                        <?php
                        cp_install_field($in, $errors, 'mail_host', 'SMTP server', array('placeholder' => 'smtp.example.com'));
                        cp_install_field($in, $errors, 'mail_port', 'Port', array('placeholder' => '587'));
                        ?>
                        <div class="form-block">
                            <label for="cp-mail-encryption">Encryption</label>
                            <select name="mail_encryption" id="cp-mail-encryption">
                                <?php foreach (array('tls' => 'STARTTLS', 'ssl' => 'SSL', 'none' => 'None') as $value => $label) {
                                    echo '<option value="' . $value . '"' . ((isset($in['mail_encryption']) ? $in['mail_encryption'] : 'tls') === $value ? ' selected' : '') . '>' . $label . '</option>';
                                } ?>
                            </select>
                        </div>
                        <?php
                        cp_install_field($in, $errors, 'mail_username', 'Username', array('autocomplete' => 'off'));
                        cp_install_field($in, $errors, 'mail_password', 'Password', array('type' => 'password', 'autocomplete' => 'off'));
                        ?>
                    </div>
                    <div data-cp-mail="sendgrid">
                        <?php cp_install_field($in, $errors, 'mail_sendgrid_key', 'SendGrid API key', array('autocomplete' => 'off')); ?>
                    </div>
                    <div data-cp-mail="mail smtp sendgrid">
                        <?php
                        cp_install_field($in, $errors, 'mail_from', 'From address', array('type' => 'email', 'placeholder' => 'noreply@example.com'));
                        cp_install_field($in, $errors, 'mail_reply_to', 'Reply-To address', array('type' => 'email'));
                        ?>
                    </div>
                </details>

                <div class="form-actions">
                    <button type="submit" class="btn">Install</button>
                </div>
            </form>
        </section>
    </main>
    <footer class="text-center">
        <?php include dirname(__DIR__) . '/common/footer.php'; ?>
    </footer>
    <script>
    (function () {
        function show(attribute, value) {
            document.querySelectorAll('[' + attribute + ']').forEach(function (el) {
                el.hidden = el.getAttribute(attribute).split(' ').indexOf(value) === -1;
            });
        }
        var driver = document.getElementById('cp-db-driver');
        var port = document.getElementById('cp-db-port');
        var method = document.getElementById('cp-mail-method');
        function sync() {
            show('data-cp-driver', driver.value);
            show('data-cp-mail', method.value);
            port.placeholder = driver.value === 'pgsql' ? '5432' : '3306';
        }
        driver.addEventListener('change', sync);
        method.addEventListener('change', sync);
        sync();
    })();
    </script>
</body>
</html>
