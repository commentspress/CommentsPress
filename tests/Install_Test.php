<?php
define('APP_INIT', true);
/**
 * Install flow tests: settings persistence and install view/schema options.
 */
require_once __DIR__ . '/../config/connections.php';
require_once __DIR__ . '/../library/functions.php';
require_once __DIR__ . '/../model/configuration-model.php';

use PHPUnit\Framework\TestCase;

class Install_Test extends TestCase
{
    public function testSettingsPersistenceViaSetConfigValue()
    {
        $name = 'install_test_key_' . uniqid();
        setConfigValue($name, 'install_test_value');
        $row = getConfigData($name);
        $this->assertNotFalse($row);
        $this->assertEquals('install_test_value', $row['data']);
    }

    /**
     * Install view must contain init schema checkbox, sample data checkbox, and Test Connection.
     */
    public function testInstallViewContainsSchemaAndConnectionOptions()
    {
        $viewPath = dirname(__DIR__) . '/view/install.php';
        $this->assertFileExists($viewPath);
        $content = file_get_contents($viewPath);
        $this->assertContains('init_schema', $content);
        $this->assertContains('load_sample_data', $content);
        $this->assertContains('Test Connection', $content);
        $this->assertContains('acme-db.sql', $content);
        $this->assertContains('acme-data.sql', $content);
    }

    /**
     * Install controller defines DB init helpers (installDatabaseExists, installCreateDatabase, installRunSchema).
     */
    public function testInstallControllerDefinesDatabaseHelpers()
    {
        $installPath = dirname(__DIR__) . '/install/index.php';
        $this->assertFileExists($installPath);
        $content = file_get_contents($installPath);
        $this->assertContains('function installDatabaseExists', $content);
        $this->assertContains('function installCreateDatabase', $content);
        $this->assertContains('function installRunSchema', $content);
        $this->assertContains('function installRunDataFile', $content);
        $this->assertContains('test_connection', $content);
    }
}
