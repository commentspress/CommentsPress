<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/accounts-model.php';

use PHPUnit\Framework\TestCase;

class accounts_modelTest extends TestCase
{

    public function setUp(): void
    {
    }

    public function testFindOrCreateUserByEmailExisting()
    {
        $result = findOrCreateUserByEmail('admin@me.com', 'Admin User', null);
        $this->assertIsArray($result);
        $this->assertEquals('admin@me.com', $result['email']);
        $this->assertEquals('adminuser', $result['displayName']);
        $this->assertArrayNotHasKey('password', $result);
    }

    public function testFindOrCreateUserByEmailEmptyReturnsNull()
    {
        $this->assertNull(findOrCreateUserByEmail('', 'Name', null));
        $this->assertNull(findOrCreateUserByEmail('a@b.com', '', null));
    }

    public function testgetClient()
    {
        $input="admin@me.com";
        $result = getClient($input);
        $expected = "adminuser";
        $this->assertNotEquals(false, $result);
        $this->assertEquals($expected, $result['displayName']);
    }

    public function testcheckExistingEmailTrue()
    {
        $input="admin@me.com";
        $result = checkExistingEmail($input);
        $expected = 1;
        $this->assertNotEquals(false, $result);
        $this->assertEquals($expected, $result);
    }

    public function testcheckExistingEmailFalse()
    {
        $input="admin2@me.com";
        $result = checkExistingEmail($input);
        $expected = 0;
        $this->assertEquals($expected, $result);
    }
}
