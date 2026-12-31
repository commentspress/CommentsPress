<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
// $GLOBALS['root'] = "";
// run sql files
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/configuration-model.php';

use PHPUnit\Framework\TestCase;

class configuration_modelTest extends TestCase
{

    public function setUp(): void
    {
    }

    public function testSetConfigValueAndGetConfigData()
    {
        $result = setConfigValue('test_key_phpunit', 'test_value_phpunit');
        $this->assertTrue($result);
        $row = getConfigData('test_key_phpunit');
        $this->assertNotFalse($row);
        $this->assertEquals('test_value_phpunit', $row['data']);
        setConfigValue('test_key_phpunit', 'updated_value');
        $row2 = getConfigData('test_key_phpunit');
        $this->assertEquals('updated_value', $row2['data']);
    }

    public function testApiDocsAreOnUntilTurnedOff()
    {
        $forget = "DELETE FROM configuration WHERE name = 'apiDocs'";
        acmeConnect()->exec($forget);
        try {
            $this->assertTrue(apiDocsOn());
            setConfigValue('apiDocs', 'false');
            $this->assertFalse(apiDocsOn());
            setConfigValue('apiDocs', 'true');
            $this->assertTrue(apiDocsOn());
        } finally {
            acmeConnect()->exec($forget);
        }
    }

    public function testAnyWebsiteIsAllowedUntilTheAdminLimitsIt()
    {
        $forget = "DELETE FROM configuration WHERE name = 'allowedOrigins'";
        acmeConnect()->exec($forget);
        try {
            $this->assertSame('*', allowedWebsites());
            setConfigValue('allowedOrigins', 'https://a.com');
            $this->assertSame('https://a.com', allowedWebsites());
        } finally {
            acmeConnect()->exec($forget);
        }
    }

    public function testTypedWebsitesAreTidiedOrRefused()
    {
        $this->assertSame('https://a.com, http://localhost:5173', cleanWebsites(" https://A.com/ ,http://localhost:5173, https://a.com"));
        $this->assertSame('*', cleanWebsites('https://a.com, *'));
        $this->assertSame('*', cleanWebsites(' '));
        foreach (array('a.com', 'https://a.com/blog', "https://a.com; script-src *", 'javascript://x') as $wrong) {
            $this->assertFalse(cleanWebsites($wrong), $wrong);
        }
    }

    public function testgetContactFormEmails()
    {
        $result = getContactFormEmails();
        $expected = "";
        $this->assertNotEquals(false, $result);
        $this->assertEquals($expected, $result['data']);
    }

    public function testgetConfigDataManualPages()
    {
        $result = getConfigData("manualPages");
        $expected = "false";
        $this->assertNotEquals(false, $result);
        $this->assertEquals($expected, $result['data']);
    }

    public function testgetConfigDataUnknown()
    {
        $result = getConfigData("unknown");
        $expected = false;
        $this->assertEquals($expected, $result);
    }

    public function testgetConfig()
    {
        $result = getConfig();
        $this->assertGreaterThanOrEqual(5, count($result));
    }
}
