<?php
define('APP_INIT', true);
/**
 * Install flow tests: unconfigured detection and settings persistence.
 * Does not test full install (no PDO/SMTP mocking in this class).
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
}
