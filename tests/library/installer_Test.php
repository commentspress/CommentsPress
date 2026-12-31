<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/installer.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * The generated config file contents must be valid PHP and driver-agnostic.
 */
class installer_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testDbConfigPhpReturnsExpectedArray()
    {
        $php = installer_db_config_php(array(
            'driver' => 'pgsql', 'server' => 'db', 'port' => '5432',
            'dbname' => 'cp', 'sqlite_path' => '', 'username' => 'u', 'password' => 'p',
        ));
        $this->assertStringStartsWith('<?php', $php);
        $cfg = eval('?>' . $php);
        $this->assertMultiple(
            fn () => $this->assertSame('pgsql', $cfg['driver']),
            fn () => $this->assertSame('db', $cfg['server']),
            fn () => $this->assertSame('cp', $cfg['dbname']),
            fn () => $this->assertArrayHasKey('sqlite_path', $cfg)
        );
    }

    public function testDbConfigDefaultsDriverToMysql()
    {
        $cfg = eval('?>' . installer_db_config_php(array('server' => 'x', 'dbname' => 'y')));
        $this->assertMultiple(
            fn () => $this->assertSame('mysql', $cfg['driver']),
            fn () => $this->assertArrayNotHasKey('demo', $cfg, 'a normal install is never a demo')
        );
    }

    public function testDbConfigMarksADemo()
    {
        $cfg = eval('?>' . installer_db_config_php(array('dbname' => 'y', 'demo' => true)));
        $this->assertTrue($cfg['demo']);
        $cfg = eval('?>' . installer_db_config_php(array('dbname' => 'y', 'demo' => 'a-token')));
        $this->assertSame('a-token', $cfg['demo']);
    }

    public function testConnectionsPhpIsValidAndDriverAgnostic()
    {
        $php = installer_connections_php();
        // Lint the generated source without executing it.
        $tmp = tempnam(sys_get_temp_dir(), 'cpconn') . '.php';
        file_put_contents($tmp, $php);
        $out = array();
        $code = 0;
        exec(PHP_BINARY . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
        @unlink($tmp);
        $this->assertMultiple(
            fn () => $this->assertSame(0, $code, 'generated connections.php should be lint-clean: ' . implode("\n", $out)),
            fn () => $this->assertStringContainsString('db_build_dsn(', $php),        // multi-driver
            fn () => $this->assertStringContainsString('function acmeConnect()', $php),
            fn () => $this->assertStringContainsString('acme_test_db', $php),          // honors test hook
            fn () => $this->assertStringContainsString('function getMailConfig()', $php),
            fn () => $this->assertStringContainsString("library/Core.php", $php, 'the version has to be loaded'),
            fn () => $this->assertStringContainsString("'mail_encryption'", $php),
            fn () => $this->assertStringNotContainsString('define(\'SECRET\', ($row', $php, 'no shared fallback secret'),
            fn () => $this->assertStringContainsString('random_bytes(32)', $php)
        );
    }

    /** A complete, valid form for a SQLite install into a scratch folder. */
    private function sqliteInput($dir)
    {
        return array(
            'db_driver' => 'sqlite',
            'db_sqlite_path' => $dir . '/cp.sqlite',
            'admin_email' => 'owner@example.com',
            'admin_password' => 'Install&Go!42',
            'mail_method' => 'disabled',
        );
    }

    private function scratchDir()
    {
        $dir = sys_get_temp_dir() . '/cpinstall_' . uniqid();
        mkdir($dir . '/config', 0777, true);
        return $dir;
    }

    /** Best effort: Windows keeps a SQLite file locked until the process that opened it ends. */
    private function removeDir($dir)
    {
        foreach (array('config/db.php', 'config/connections.php', 'cp.sqlite') as $file) {
            if (is_file($dir . '/' . $file)) {
                @unlink($dir . '/' . $file);
            }
        }
        @rmdir($dir . '/config');
        @rmdir($dir);
    }

    public function testValidateNamesEachProblem()
    {
        $errors = installer_validate(array(
            'db_driver' => 'mysql', 'db_name' => '', 'db_username' => '', 'db_port' => 'abc',
            'admin_email' => 'nope', 'admin_password' => 'short',
            'mail_method' => 'smtp', 'mail_host' => '', 'mail_from' => 'nope',
        ));
        foreach (array('db_name', 'db_username', 'db_port', 'admin_email', 'admin_password', 'mail_host', 'mail_from') as $field) {
            $this->assertArrayHasKey($field, $errors);
        }
        $this->assertMultiple(
            fn () => $this->assertArrayHasKey('mail_sendgrid_key', installer_validate(array('mail_method' => 'sendgrid'))),
            fn () => $this->assertArrayHasKey('db_sqlite_path', installer_validate(array('db_driver' => 'sqlite')))
        );
    }

    public function testValidateAcceptsAnInstallWithMailOff()
    {
        $this->assertMultiple(
            fn () => $this->assertSame(array(), installer_validate($this->sqliteInput('/tmp'))),
            fn () => $this->assertSame(array(), installer_validate(array(
                'db_driver' => 'mysql', 'db_name' => 'cp', 'db_username' => 'cp', 'db_password' => 'p&ss"word',
                'admin_email' => 'owner@example.com', 'admin_password' => 'Install&Go!42',
            )))
        );
    }

    public function testDbConfigKeepsThePasswordAsTyped()
    {
        $cfg = installer_db_config(array(
            'db_driver' => 'mysql', 'db_name' => ' cp ', 'db_username' => 'cp', 'db_password' => ' p&ss"<word> ',
        ));
        $this->assertMultiple(
            fn () => $this->assertSame(' p&ss"<word> ', $cfg['password']),
            fn () => $this->assertSame('cp', $cfg['dbname']),
            fn () => $this->assertSame('localhost', $cfg['server']),
            fn () => $this->assertSame('3306', $cfg['port']),
            fn () => $this->assertSame('5432', installer_db_config(array('db_driver' => 'pgsql'))['port'])
        );
    }

    public function testInstallCreatesTheSchemaTheAdminAndASecret()
    {
        $dir = $this->scratchDir();
        $db = null;
        try {
            $result = installer_install($this->sqliteInput($dir), $dir . '/config');
            $this->assertMultiple(
                fn () => $this->assertSame(array(), $result['errors']),
                fn () => $this->assertTrue($result['ok']),
                fn () => $this->assertFileExists($dir . '/config/db.php'),
                fn () => $this->assertFileExists($dir . '/config/connections.php')
            );

            $db = new PDO('sqlite:' . $dir . '/cp.sqlite');
            $admin = $db->query("SELECT password, clientLevel FROM users WHERE email = 'owner@example.com'")->fetch(PDO::FETCH_ASSOC);
            $this->assertNotFalse($admin, 'the admin account must exist');
            $this->assertMultiple(
                fn () => $this->assertSame('3', (string) $admin['clientLevel']),
                fn () => $this->assertTrue(passwordMatches('Install&Go!42', $admin['password']))
            );

            $config = $db->query('SELECT name, data FROM configuration')->fetchAll(PDO::FETCH_KEY_PAIR);
            $this->assertMultiple(
                fn () => $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $config['app_secret']),
                fn () => $this->assertSame('disabled', $config['app_mail_method']),
                fn () => $this->assertSame('owner@example.com', $config['contactFormEmails']),
                fn () => $this->assertNotEmpty(migrator_current_version($db))
            );
        } finally {
            $db = null;
            $this->removeDir($dir);
        }
    }

    public function testInstallWritesNothingWhenTheFormIsWrong()
    {
        $dir = $this->scratchDir();
        try {
            $input = $this->sqliteInput($dir);
            $input['admin_password'] = 'weak';
            $result = installer_install($input, $dir . '/config');
            $this->assertMultiple(
                fn () => $this->assertFalse($result['ok']),
                fn () => $this->assertArrayHasKey('admin_password', $result['errors']),
                fn () => $this->assertFileDoesNotExist($dir . '/config/db.php'),
                fn () => $this->assertFileDoesNotExist($dir . '/cp.sqlite')
            );
        } finally {
            $this->removeDir($dir);
        }
    }

    public function testUpgradeDeletesOnlyItsOwnOldPages()
    {
        $dir = $this->scratchDir();
        try {
            mkdir($dir . '/admin');
            file_put_contents($dir . '/admin/index.php', '<?php // a page of someone else');
            file_put_contents($dir . '/admin/accounts.php', '<?php');
            $this->assertMultiple(
                fn () => $this->assertSame(array(), installer_remove_old_files($dir)),
                fn () => $this->assertFileExists($dir . '/admin/accounts.php')
            );

            file_put_contents($dir . '/admin/index.php', "<?php require_once '../library/functions.php';");
            file_put_contents($dir . '/admin/notes.txt', 'mine');
            $this->assertMultiple(
                fn () => $this->assertSame(array(), installer_remove_old_files($dir)),
                fn () => $this->assertFileDoesNotExist($dir . '/admin/index.php'),
                fn () => $this->assertFileDoesNotExist($dir . '/admin/accounts.php'),
                fn () => $this->assertFileExists($dir . '/admin/notes.txt')
            );

            foreach (array('css', 'js', 'vue') as $folder) {
                mkdir("$dir/examples/$folder", 0755, true);
            }
            file_put_contents($dir . '/examples/index.html', '<title>CommentPress Example</title>');
            file_put_contents($dir . '/examples/js/vue.js', '');
            file_put_contents($dir . '/examples/vue/index.html', '');
            installer_remove_old_files($dir);
            $this->assertMultiple(
                fn () => $this->assertDirectoryDoesNotExist($dir . '/examples/js'),
                fn () => $this->assertFileExists($dir . '/examples/vue/index.html')
            );

            unlink($dir . '/admin/notes.txt');
            file_put_contents($dir . '/admin/index.php', "<?php require_once '../library/functions.php';");
            installer_remove_old_files($dir);
            $this->assertDirectoryDoesNotExist($dir . '/admin');
        } finally {
            $this->removeDir($dir);
        }
    }

    public function testRefreshRewritesOnlyAGeneratedConnectionsFile()
    {
        $dir = $this->scratchDir();
        try {
            $path = $dir . '/config/connections.php';
            file_put_contents($path, "<?php\n// written by hand\n");
            $this->assertMultiple(
                fn () => $this->assertFalse(installer_refresh_connections($dir . '/config')),
                fn () => $this->assertStringContainsString('written by hand', file_get_contents($path))
            );

            file_put_contents($path, "<?php\n\$dbConfig = require __DIR__ . '/db.php';\ndefine('SECRET', 'CHANGEME!');\n");
            $this->assertMultiple(
                fn () => $this->assertTrue(installer_refresh_connections($dir . '/config')),
                fn () => $this->assertSame(installer_connections_php(), file_get_contents($path)),
                fn () => $this->assertFalse(installer_refresh_connections($dir . '/config'), 'already current')
            );
        } finally {
            $this->removeDir($dir);
        }
    }
}
