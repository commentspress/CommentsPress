<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once 'config/connections.php';
require_once 'library/functions.php';
require_once 'library/migrator.php';
require_once 'library/installer.php';
require_once __DIR__ . '/../softaculous-engine.php';
require_once 'softaculous/install.php';
require_once 'softaculous/edit.php';
require_once 'softaculous/clone.php';
require_once 'softaculous/import.php';

use PHPUnit\Framework\TestCase;

class softaculousTest extends TestCase
{
    private $source;

    public function setUp(): void
    {
        $this->source = dirname(__DIR__, 2) . '/softaculous';
        $GLOBALS['error'] = array();
    }

    public function testFormsParseAndEveryTextIsDefined()
    {
        $info = simplexml_load_string(file_get_contents($this->source . '/info.xml'));
        $this->assertNotFalse($info);
        $texts = array();
        foreach ($info->languages->children() as $name => $text) {
            $texts[] = substr($name, strlen('english-'));
        }
        $used = '';
        foreach (array_merge(glob($this->source . '/*.xml'), glob($this->source . '/*.js'), glob($this->source . '/*.php')) as $file) {
            $used .= file_get_contents($file);
        }
        preg_match_all('/\{\{(\w+)\}\}/', $used, $m);
        $this->assertSame(array(), array_values(array_diff(array_unique($m[1]), $texts)));
        $this->assertSame(array(), array_values(array_diff($texts, $m[1])));

        $form = simplexml_load_string(file_get_contents($this->source . '/install.xml'));
        $this->assertNotFalse($form);
        foreach ($form->settings->group as $group) {
            foreach ($group->input as $input) {
                $this->assertTrue(function_exists((string) $input->handle), (string) $input->handle);
            }
        }
        $this->assertNotFalse(simplexml_load_string(file_get_contents($this->source . '/upgrade.xml')));
        $this->assertNotFalse(simplexml_load_string(file_get_contents($this->source . '/edit.xml')));
        $version = trim(file_get_contents(dirname($this->source) . '/VERSION'));
        $this->assertStringStartsWith('Version ' . $version, file_get_contents($this->source . '/changelog.txt'), 'say in softaculous/changelog.txt what this version changes');
    }

    public function testImportReadsTheConfigAsText()
    {
        global $error;
        $path = sys_get_temp_dir() . '/cpsoft' . bin2hex(random_bytes(4));
        mkdir($path . '/config', 0755, true);
        try {
            $this->assertFalse(__import_commentspress($path));
            $this->assertCount(1, $error);

            $config = array('driver' => 'mysql', 'server' => 'db.example', 'port' => '3307', 'dbname' => 'comments', 'username' => 'sam', 'password' => "a'b\\c'=> d");
            file_put_contents($path . '/config/db.php', installer_db_config_php($config) . "\nthrow new Exception('was run');\n");
            file_put_contents($path . '/VERSION', "1.0.2\n");
            $this->assertSame(array('softdb' => 'comments', 'softdbuser' => 'sam', 'softdbpass' => $config['password'], 'softdbhost' => 'db.example:3307'), __import_commentspress($path));
            $this->assertSame('1.0.2', __version_commentspress($path));

            $error = array();
            file_put_contents($path . '/config/db.php', installer_db_config_php(array('driver' => 'pgsql') + $config));
            $this->assertFalse(__import_commentspress($path));
        } finally {
            @unlink($path . '/config/db.php');
            @unlink($path . '/VERSION');
            @rmdir($path . '/config');
            @rmdir($path);
        }
    }

    public function testFieldsAreChecked()
    {
        global $error;
        __display_name(' ');
        __email_address('not an address');
        __ad_pass('password');
        $this->assertSame(array('{{err_name}}', '{{err_ademail}}', '{{err_pass}}'), $error);

        $error = array();
        $this->assertSame("Sam O'Brien & Co", __display_name('Sam O&#039;Brien &amp; Co'));
        $this->assertSame("o'brien@example.com", __email_address("o'brien@example.com"));
        $this->assertTrue(passwordMatches('Trial&Run!2026', __ad_pass('Trial&Run!2026')));
        $this->assertSame(array(), $error);
    }

    public function testSqlFileCoversEveryMigration()
    {
        $sql = file_get_contents($this->source . '/commentspress.sql');
        foreach (migrator_discover(migrator_dir()) as $migration) {
            $this->assertStringContainsString("('" . $migration['version'] . "', '" . $migration['name'] . "')", $sql, 'run bin/softaculous-sql.php');
        }
        $this->assertStringNotContainsString('TRIGGER', $sql);
        $this->assertStringNotContainsString('_0900_', $sql);
    }

    public function testInstallMatchesTheMigratedDatabase()
    {
        $config = getConnConfig();
        if (isset($config['driver']) && $config['driver'] !== '' && $config['driver'] !== 'mysql') {
            $this->markTestSkipped('The package installs on MySQL and MariaDB only.');
        }
        global $__settings, $software, $error;
        $name = $config['dbname'] . '_soft';
        $db = acmeConnect();
        $db->exec("DROP DATABASE IF EXISTS `$name`");
        $db->exec("CREATE DATABASE `$name`");
        $path = sys_get_temp_dir() . '/cpsoft' . bin2hex(random_bytes(4));
        mkdir($path . '/config', 0755, true);
        try {
            $software = array('softname' => 'commentspress', 'path' => $this->source);
            $__settings = array(
                'softpath' => $path, 'softurl' => 'https://example.com/comments', 'softdb' => $name,
                'softdbhost' => $config['server'] . ':' . (!empty($config['port']) ? $config['port'] : '3306'),
                'softdbuser' => $config['username'], 'softdbpass' => $config['password'],
                'admin_username' => "Sam O'Brien", 'admin_email' => "o'brien@example.com", 'admin_pass' => __ad_pass('Trial&Run!2026'),
            );
            __install();
            $this->assertSame(array(), $error);

            $written = include $path . '/config/db.php';
            $this->assertSame($name, $written['dbname']);
            $this->assertSame((string) $config['password'], $written['password']);

            $columns = $db->prepare("SELECT CONCAT_WS(' ', table_name, column_name, column_type, is_nullable, column_default, extra)
                FROM information_schema.columns WHERE table_schema = ? ORDER BY table_name, ordinal_position");
            $columns->execute(array($config['dbname']));
            $migrated = $columns->fetchAll(PDO::FETCH_COLUMN);
            $columns->execute(array($name));
            $this->assertSame($migrated, $columns->fetchAll(PDO::FETCH_COLUMN), 'run bin/softaculous-sql.php');

            $admin = $db->query("SELECT * FROM `$name`.users")->fetch(PDO::FETCH_ASSOC);
            $this->assertSame(array("o'brien@example.com", "Sam O'Brien", '3'), array($admin['email'], $admin['displayName'], (string) $admin['clientLevel']));
            $this->assertTrue(passwordMatches('Trial&Run!2026', $admin['password']));
            $left = $db->query("SELECT COUNT(*) FROM `$name`.configuration WHERE data LIKE '%[[%'")->fetchColumn();
            $this->assertSame(0, (int) $left);

            // Installation details: the account fields.
            $before = $__settings;
            $_POST = array('admin_username' => 'Renamed', 'admin_email' => '', 'admin_pass' => 'Other&Run!2027');
            $__settings = array('admin_username' => 'Renamed', 'admin_pass' => 'Other&Run!2027') + $before;
            __edit($before);
            $this->assertSame(array(), $error);
            $this->assertArrayNotHasKey('admin_pass', $__settings);
            $edited = $db->query("SELECT * FROM `$name`.users")->fetch(PDO::FETCH_ASSOC);
            $this->assertSame('Renamed', $edited['displayName']);
            $this->assertTrue(passwordMatches('Other&Run!2027', $edited['password']));
            $_POST = array('admin_email' => 'nobody@example.com', 'admin_pass' => 'Trial&Run!2026');
            $__settings = $_POST + $before;
            $this->assertFalse(__edit($before));
            $this->assertSame(array('{{err_no_admin}}'), $error);
            $this->assertSame($edited['password'], $db->query("SELECT password FROM `$name`.users")->fetchColumn());

            // A copy gets a secret of its own.
            $error = array();
            $__settings = $before;
            $secret = "SELECT data FROM `$name`.configuration WHERE name = 'app_secret'";
            $old = $db->query($secret)->fetchColumn();
            __clone();
            $this->assertSame(array(), $error);
            $this->assertNotSame($old, $db->query($secret)->fetchColumn());
            $this->assertSame(64, strlen($db->query($secret)->fetchColumn()));
        } finally {
            $_POST = array();
            $db->exec("DROP DATABASE IF EXISTS `$name`");
            @unlink($path . '/config/db.php');
            @rmdir($path . '/config');
            @rmdir($path);
        }
    }
}
