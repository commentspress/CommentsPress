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

    /** Render view/install.php the way install/index.php does. */
    private function renderInstallPage(array $in, array $errors)
    {
        require_once dirname(__DIR__) . '/library/installer.php';
        $configWritable = true;
        $sqliteExample = '/home/site/commentspress.sqlite';
        $documentRoot = isset($GLOBALS['documentRoot']) ? $GLOBALS['documentRoot'] : null;
        $GLOBALS['documentRoot'] = '../';
        ob_start();
        try {
            include dirname(__DIR__) . '/view/install.php';
            return ob_get_contents();
        } finally {
            ob_end_clean();
            $GLOBALS['documentRoot'] = $documentRoot;
        }
    }

    public function testInstallPageAsksForTheAdminAndLinksItsOwnStyles()
    {
        $html = $this->renderInstallPage(array('db_driver' => 'mysql', 'mail_method' => 'disabled'), array());
        foreach (array('db_name', 'db_username', 'db_password', 'db_sqlite_path', 'admin_email', 'admin_password', 'mail_method', 'sample_data') as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html);
        }
        $this->assertStringContainsString('href="../css/app.css"', $html);
        $this->assertStringContainsString('src="../images/site/logo.svg"', $html);
        $this->assertStringNotContainsString('app_secret', $html, 'the secret is generated, not typed');
        $this->assertStringNotContainsString('CHANGEME', $html);
        $this->assertStringNotContainsString('role="alert"', $html);
    }

    public function testInstallPageShowsWhatWentWrongAndKeepsWhatWasTyped()
    {
        $html = $this->renderInstallPage(
            array('db_driver' => 'pgsql', 'db_name' => 'my"db', 'mail_method' => 'smtp'),
            array('db_name' => 'Enter the database name.', 'mail_host' => 'Enter the SMTP server, or turn email off.')
        );
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('Enter the SMTP server, or turn email off.', $html);
        $this->assertStringContainsString('value="my&quot;db"', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('<option value="pgsql" selected>', $html);
        $this->assertStringContainsString('<details class="box" open>', $html);
    }

    public function testInstallControllerUsesTheSharedInstaller()
    {
        $content = file_get_contents(dirname(__DIR__) . '/install/index.php');
        $this->assertStringContainsString('installer_install(', $content);
        $this->assertStringNotContainsString('CHANGEME', $content);
    }
}
