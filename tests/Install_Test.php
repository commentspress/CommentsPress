<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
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
        $this->assertStringContainsString('init_schema', $content);
        $this->assertStringContainsString('load_sample_data', $content);
        $this->assertStringContainsString('Test Connection', $content);
        $this->assertStringContainsString('acme-db.sql', $content);
        $this->assertStringContainsString('acme-data.sql', $content);
    }

    /**
     * Install controller defines DB init helpers (installDatabaseExists, installCreateDatabase, installRunSchema).
     */
    public function testInstallControllerDefinesDatabaseHelpers()
    {
        $installPath = dirname(__DIR__) . '/install/index.php';
        $this->assertFileExists($installPath);
        $content = file_get_contents($installPath);
        $this->assertStringContainsString('function installDatabaseExists', $content);
        $this->assertStringContainsString('function installCreateDatabase', $content);
        $this->assertStringContainsString('function installRunSchema', $content);
        $this->assertStringContainsString('function installRunDataFile', $content);
        $this->assertStringContainsString('test_connection', $content);
    }
}
