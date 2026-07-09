<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/installer.php';

use PHPUnit\Framework\TestCase;

/**
 * The generated config file contents must be valid PHP and driver-agnostic.
 */
class installer_Test extends TestCase
{
    public function testDbConfigPhpReturnsExpectedArray()
    {
        $php = installer_db_config_php(array(
            'driver' => 'pgsql', 'server' => 'db', 'port' => '5432',
            'dbname' => 'cp', 'sqlite_path' => '', 'username' => 'u', 'password' => 'p',
        ));
        $this->assertStringStartsWith('<?php', $php);
        $cfg = eval('?>' . $php);
        $this->assertSame('pgsql', $cfg['driver']);
        $this->assertSame('db', $cfg['server']);
        $this->assertSame('cp', $cfg['dbname']);
        $this->assertArrayHasKey('sqlite_path', $cfg);
    }

    public function testDbConfigDefaultsDriverToMysql()
    {
        $cfg = eval('?>' . installer_db_config_php(array('server' => 'x', 'dbname' => 'y')));
        $this->assertSame('mysql', $cfg['driver']);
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
        $this->assertSame(0, $code, 'generated connections.php should be lint-clean: ' . implode("\n", $out));

        $this->assertStringContainsString('db_build_dsn(', $php);        // multi-driver
        $this->assertStringContainsString('function acmeConnect()', $php);
        $this->assertStringContainsString('acme_test_db', $php);          // honors test hook
        $this->assertStringContainsString('function getMailConfig()', $php);
    }
}
