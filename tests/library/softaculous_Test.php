<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once 'config/connections.php';
require_once 'library/functions.php';
require_once 'library/migrator.php';
require_once __DIR__ . '/../softaculous-engine.php';
require_once 'softaculous/install.php';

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
        foreach (array('info.xml', 'install.xml', 'upgrade.xml', 'install.js', 'install.php', 'upgrade.php') as $file) {
            $used .= file_get_contents($this->source . '/' . $file);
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
        } finally {
            $db->exec("DROP DATABASE IF EXISTS `$name`");
            @unlink($path . '/config/db.php');
            @rmdir($path . '/config');
            @rmdir($path);
        }
    }
}
