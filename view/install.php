<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CommentsPress – First-time setup</title>
    <link rel="stylesheet" href="<?php echo $GLOBALS['root']; ?>css/style.css">
</head>
<body>
    <header>
        <div id="topNav">
            <figure>
                <a href="/"><img src="<?php echo isset($GLOBALS['documentRoot']) ? $GLOBALS['documentRoot'] : '/'; ?>images/site/logo.png" alt="CommentsPress"></a>
            </figure>
        </div>
    </header>
    <main>
        <section>
            <h1>CommentsPress – First-time setup</h1>
            <p>Configure database and mail settings. Test both connections before saving.</p>
            <?php
            if (isset($message) && $message !== '') {
                $cls = isset($messageType) && $messageType === 'error' ? 'error' : 'notice';
                echo '<p class="' . $cls . '">' . $message . '</p>';
            }
            ?>
            <form method="post" action="/install/" id="install-form">
                <input type="hidden" name="action" value="save_settings" id="install-action">

                <h2>Database</h2>
                <label>Host</label>
                <input type="text" name="db_server" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_server') ?: 'localhost'); ?>" required>
                <label>Port</label>
                <input type="text" name="db_port" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_port') ?: '3306'); ?>">
                <label>Database name *</label>
                <input type="text" name="db_name" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_name')); ?>" required>
                <label>Username *</label>
                <input type="text" name="db_username" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_username')); ?>" required>
                <label>Password</label>
                <input type="password" name="db_password" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_password')); ?>">
                <button type="submit" name="test_db_submit" value="1" style="margin-top:8px;">Test Database Connection</button>

                <h2>Mail (SMTP)</h2>
                <label>Host *</label>
                <input type="text" name="mail_host" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_host') ?: 'smtp.gmail.com'); ?>">
                <label>Port</label>
                <input type="text" name="mail_port" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_port') ?: '587'); ?>">
                <label>Encryption</label>
                <select name="mail_encryption">
                    <option value="tls" <?php echo (filter_input(INPUT_POST, 'mail_encryption') ?: 'tls') === 'tls' ? 'selected' : ''; ?>>TLS</option>
                    <option value="ssl" <?php echo filter_input(INPUT_POST, 'mail_encryption') === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                    <option value="none" <?php echo filter_input(INPUT_POST, 'mail_encryption') === 'none' ? 'selected' : ''; ?>>None</option>
                </select>
                <label>Username</label>
                <input type="text" name="mail_username" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_username')); ?>">
                <label>Password</label>
                <input type="password" name="mail_password" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_password')); ?>">
                <label>From address</label>
                <input type="email" name="mail_from" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_from') ?: 'noreply@example.com'); ?>">
                <label>Reply-To</label>
                <input type="email" name="mail_reply_to" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_reply_to')); ?>">
                <label>SendGrid API Key (optional)</label>
                <input type="text" name="mail_sendgrid_key" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_sendgrid_key')); ?>">
                <button type="submit" name="test_mail_submit" value="1" style="margin-top:8px;">Test Mail Settings</button>

                <h2>Application</h2>
                <label>JWT / app secret</label>
                <input type="text" name="app_secret" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'app_secret') ?: 'CHANGEME!'); ?>">
                <label>Mail method</label>
                <select name="app_mail_method">
                    <option value="disabled" <?php echo (filter_input(INPUT_POST, 'app_mail_method') ?: 'disabled') === 'disabled' ? 'selected' : ''; ?>>disabled</option>
                    <option value="sendgrid" <?php echo filter_input(INPUT_POST, 'app_mail_method') === 'sendgrid' ? 'selected' : ''; ?>>sendgrid</option>
                    <option value="default" <?php echo filter_input(INPUT_POST, 'app_mail_method') === 'default' ? 'selected' : ''; ?>>default</option>
                    <option value="mail" <?php echo filter_input(INPUT_POST, 'app_mail_method') === 'mail' ? 'selected' : ''; ?>>mail</option>
                    <option value="phpmailer" <?php echo filter_input(INPUT_POST, 'app_mail_method') === 'phpmailer' ? 'selected' : ''; ?>>phpmailer</option>
                </select>
                <label>Document root</label>
                <input type="text" name="app_document_root" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'app_document_root') ?: '/'); ?>">

                <p style="margin-top:1em;"><strong>Save Settings</strong> is allowed only after both “Test Database Connection” and “Test Mail Settings” succeed.</p>
                <button type="submit" class="btn red" name="save_submit" value="1">Save Settings</button>
            </form>
        </section>
    </main>
    <footer class="text-center">
        <?php if (file_exists($GLOBALS['root'] . 'common/footer.php')) { include $GLOBALS['root'] . 'common/footer.php'; } ?>
    </footer>
    <script>
    (function(){
        var form = document.getElementById('install-form');
        var actionInput = document.getElementById('install-action');
        if (!form || !actionInput) return;
        form.querySelector('button[name="test_db_submit"]').addEventListener('click', function(){ actionInput.value = 'test_db'; });
        form.querySelector('button[name="test_mail_submit"]').addEventListener('click', function(){ actionInput.value = 'test_mail'; });
    })();
    </script>
</body>
</html>
