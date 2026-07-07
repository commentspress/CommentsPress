<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CommentsPress – First-time setup</title>
    <link rel="stylesheet" href="<?php echo isset($GLOBALS['root']) ? $GLOBALS['root'] : '/'; ?>css/style.css">
    <link rel="stylesheet" href="<?php echo isset($GLOBALS['root']) ? $GLOBALS['root'] : '/'; ?>css/admin.css">
</head>
<body class="admin-page">
    <header>
        <div id="topNav">
            <figure>
                <a href="/"><img src="<?php echo isset($GLOBALS['documentRoot']) ? $GLOBALS['documentRoot'] : '/'; ?>images/site/logo.png" alt="CommentsPress"></a>
            </figure>
        </div>
    </header>
    <main>
        <section class="admin-section">
            <h1>CommentsPress – First-time setup</h1>
            <p>Configure database and mail. Test the connection before saving. You can initialize the schema and optionally load sample data.</p>

            <?php if (isset($message) && $message !== '') {
                $cls = isset($messageType) && $messageType === 'error' ? 'error' : 'success';
                echo '<div class="message ' . $cls . '">' . htmlspecialchars($message) . '</div>';
            } ?>

            <form method="post" action="/install/" id="install-form">
                <input type="hidden" name="action" value="save_settings" id="install-action">

                <div class="box">
                    <div class="box-title">Database connection</div>
                    <?php $selectedDriver = filter_input(INPUT_POST, 'db_driver') ?: 'mysql'; ?>
                    <div class="form-block">
                        <label>Database type</label>
                        <select name="db_driver" id="db_driver" onchange="cpToggleDbDriver()">
                            <option value="mysql"<?php echo $selectedDriver === 'mysql' ? ' selected' : ''; ?>>MySQL / MariaDB</option>
                            <option value="pgsql"<?php echo $selectedDriver === 'pgsql' ? ' selected' : ''; ?>>PostgreSQL</option>
                            <option value="sqlite"<?php echo $selectedDriver === 'sqlite' ? ' selected' : ''; ?>>SQLite (file)</option>
                        </select>
                    </div>
                    <div class="cp-server-fields">
                        <div class="form-block">
                            <label>Host</label>
                            <input type="text" name="db_server" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_server') ?: 'localhost'); ?>">
                        </div>
                        <div class="form-block">
                            <label>Port</label>
                            <input type="text" name="db_port" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_port') ?: '3306'); ?>">
                        </div>
                        <div class="form-block">
                            <label>Database name *</label>
                            <input type="text" name="db_name" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_name')); ?>">
                        </div>
                        <div class="form-block">
                            <label>Username *</label>
                            <input type="text" name="db_username" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_username')); ?>">
                        </div>
                        <div class="form-block">
                            <label>Password</label>
                            <input type="password" name="db_password" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_password')); ?>">
                        </div>
                    </div>
                    <div class="cp-sqlite-fields">
                        <div class="form-block">
                            <label>SQLite database file path *</label>
                            <input type="text" name="db_sqlite_path" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'db_sqlite_path')); ?>" placeholder="/var/www/data/commentspress.sqlite">
                            <span class="hint">Absolute path to the SQLite file. It will be created if it does not exist.</span>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="test_connection_btn" value="1">Test Connection</button>
                        <span class="hint">Tests connection only; does not create the database or run any SQL.</span>
                    </div>
                </div>
                <script>
                    function cpToggleDbDriver() {
                        var driver = document.getElementById('db_driver').value;
                        var isSqlite = driver === 'sqlite';
                        document.querySelectorAll('.cp-server-fields').forEach(function (el) {
                            el.style.display = isSqlite ? 'none' : '';
                        });
                        document.querySelectorAll('.cp-sqlite-fields').forEach(function (el) {
                            el.style.display = isSqlite ? '' : 'none';
                        });
                    }
                    document.addEventListener('DOMContentLoaded', cpToggleDbDriver);
                </script>

                <div class="box">
                    <div class="box-title">Database initialization</div>
                    <div class="form-block">
                        <label>
                            <input type="checkbox" name="init_schema" value="1" <?php $is = filter_input(INPUT_POST, 'init_schema'); echo ($is === null || $is === '1' || $is === 'on') ? 'checked' : ''; ?>>
                            Initialize schema (acme-db.sql)
                        </label>
                        <span class="hint">When checked, tables are created. If they already exist, this step is skipped.</span>
                    </div>
                    <div class="form-block">
                        <label>
                            <input type="checkbox" name="load_sample_data" value="1" <?php echo filter_input(INPUT_POST, 'load_sample_data') === '1' || filter_input(INPUT_POST, 'load_sample_data') === 'on' ? 'checked' : ''; ?>>
                            Load sample data (acme-data.sql)
                        </label>
                        <span class="hint">Optional. Loads test users and sample comments.</span>
                    </div>
                </div>

                <div class="box">
                    <h2>Mail (SMTP)</h2>
                    <div class="form-block">
                        <label>Host *</label>
                        <input type="text" name="mail_host" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_host') ?: 'smtp.gmail.com'); ?>">
                    </div>
                    <div class="form-block">
                        <label>Port</label>
                        <input type="text" name="mail_port" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_port') ?: '587'); ?>">
                    </div>
                    <div class="form-block">
                        <label>Encryption</label>
                        <select name="mail_encryption">
                            <option value="tls" <?php echo (filter_input(INPUT_POST, 'mail_encryption') ?: 'tls') === 'tls' ? 'selected' : ''; ?>>TLS</option>
                            <option value="ssl" <?php echo filter_input(INPUT_POST, 'mail_encryption') === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                            <option value="none" <?php echo filter_input(INPUT_POST, 'mail_encryption') === 'none' ? 'selected' : ''; ?>>None</option>
                        </select>
                    </div>
                    <div class="form-block">
                        <label>Username</label>
                        <input type="text" name="mail_username" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_username')); ?>">
                    </div>
                    <div class="form-block">
                        <label>Password</label>
                        <input type="password" name="mail_password" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_password')); ?>">
                    </div>
                    <div class="form-block">
                        <label>From address</label>
                        <input type="email" name="mail_from" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_from') ?: 'noreply@example.com'); ?>">
                    </div>
                    <div class="form-block">
                        <label>Reply-To</label>
                        <input type="email" name="mail_reply_to" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_reply_to')); ?>">
                    </div>
                    <div class="form-block">
                        <label>SendGrid API Key (optional)</label>
                        <input type="text" name="mail_sendgrid_key" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'mail_sendgrid_key')); ?>">
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="test_mail_submit" value="1">Test Mail Settings</button>
                    </div>
                </div>

                <div class="box">
                    <h2>Application</h2>
                    <div class="form-block">
                        <label>JWT / app secret</label>
                        <input type="text" name="app_secret" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'app_secret') ?: 'CHANGEME!'); ?>">
                    </div>
                    <div class="form-block">
                        <label>Mail method</label>
                        <select name="app_mail_method">
                            <option value="disabled" <?php echo (filter_input(INPUT_POST, 'app_mail_method') ?: 'disabled') === 'disabled' ? 'selected' : ''; ?>>disabled</option>
                            <option value="sendgrid" <?php echo filter_input(INPUT_POST, 'app_mail_method') === 'sendgrid' ? 'selected' : ''; ?>>sendgrid</option>
                            <option value="default" <?php echo filter_input(INPUT_POST, 'app_mail_method') === 'default' ? 'selected' : ''; ?>>default</option>
                            <option value="mail" <?php echo filter_input(INPUT_POST, 'app_mail_method') === 'mail' ? 'selected' : ''; ?>>mail</option>
                            <option value="phpmailer" <?php echo filter_input(INPUT_POST, 'app_mail_method') === 'phpmailer' ? 'selected' : ''; ?>>phpmailer</option>
                        </select>
                    </div>
                    <div class="form-block">
                        <label>Document root</label>
                        <input type="text" name="app_document_root" value="<?php echo htmlspecialchars(filter_input(INPUT_POST, 'app_document_root') ?: '/'); ?>">
                    </div>
                </div>

                <p class="message notice"><strong>Save Settings</strong> is allowed only after both &ldquo;Test Connection&rdquo; and &ldquo;Test Mail Settings&rdquo; succeed.</p>
                <div class="form-actions">
                    <button type="submit" class="btn red" name="save_submit" value="1">Save Settings</button>
                </div>
            </form>
        </section>
    </main>
    <footer class="text-center">
        <?php if (file_exists((isset($GLOBALS['root']) ? $GLOBALS['root'] : '') . 'common/footer.php')) { include (isset($GLOBALS['root']) ? $GLOBALS['root'] : '') . 'common/footer.php'; } ?>
    </footer>
    <script>
    (function(){
        var form = document.getElementById('install-form');
        var actionInput = document.getElementById('install-action');
        if (!form || !actionInput) return;
        var testConn = form.querySelector('button[name="test_connection_btn"]');
        var testMail = form.querySelector('button[name="test_mail_submit"]');
        if (testConn) testConn.addEventListener('click', function(e){ actionInput.value = 'test_connection'; });
        if (testMail) testMail.addEventListener('click', function(e){ actionInput.value = 'test_mail'; });
    })();
    </script>
</body>
</html>
