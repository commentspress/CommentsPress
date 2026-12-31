<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/accounts-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

class accounts_modelTest extends TestCase
{
    use AssertMultipleTrait;


    public function setUp(): void
    {
    }

    public function testFindOrCreateUserByEmailExisting()
    {
        $result = findOrCreateUserByEmail('admin@me.com', 'Admin User', null);
        $this->assertIsArray($result);
        $this->assertMultiple(
            fn () => $this->assertEquals('admin@me.com', $result['email']),
            fn () => $this->assertEquals('adminuser', $result['displayName']),
            fn () => $this->assertArrayNotHasKey('password', $result)
        );
    }

    public function testFindOrCreateUserByEmailEmptyReturnsNull()
    {
        $this->assertMultiple(
            fn () => $this->assertNull(findOrCreateUserByEmail('', 'Name', null)),
            fn () => $this->assertNull(findOrCreateUserByEmail('a@b.com', '', null))
        );
    }

    public function testGuestIsNeverTheAccountWithThatAddress()
    {
        $this->assertSame('admin@me.com', findAccountByEmail(' Admin@Me.com ')['email']);
        $db = acmeConnect();
        $name = 'Guest ' . bin2hex(random_bytes(4));
        $guest = findOrCreateGuest('admin@me.com', $name);
        try {
            $this->assertMultiple(
                fn () => $this->assertNotSame(getClient('admin@me.com')['id'], $guest),
                fn () => $this->assertSame($guest, findOrCreateGuest('Admin@me.com', $name))
            );
            $row = $db->query("SELECT * FROM users WHERE id = '$guest'")->fetch(PDO::FETCH_ASSOC);
            $this->assertMultiple(
                fn () => $this->assertSame('admin@me.com', array_change_key_case($row)['guestemail']),
                fn () => $this->assertFalse(passwordMatches('!', $row['password'])),
                fn () => $this->assertSame('1', (string) array_change_key_case($row)['clientlevel'])
            );

            $other = findOrCreateGuest('nobody@me.com', $name);
            $this->assertMultiple(
                fn () => $this->assertNotSame($guest, $other),
                fn () => $this->assertNull(findAccountByEmail('nobody@me.com'))
            );
        } finally {
            $db->prepare('DELETE FROM users WHERE displayName = :name')->execute(array(':name' => $name));
        }
    }

    public function testgetClient()
    {
        $input="admin@me.com";
        $result = getClient($input);
        $expected = "adminuser";
        $this->assertMultiple(
            fn () => $this->assertNotEquals(false, $result),
            fn () => $this->assertEquals($expected, $result['displayName'])
        );
    }

    public function testcheckExistingEmailTrue()
    {
        $input="admin@me.com";
        $result = checkExistingEmail($input);
        $expected = 1;
        $this->assertMultiple(
            fn () => $this->assertNotEquals(false, $result),
            fn () => $this->assertEquals($expected, $result)
        );
    }

    public function testcheckExistingEmailFalse()
    {
        $input="admin2@me.com";
        $result = checkExistingEmail($input);
        $expected = 0;
        $this->assertEquals($expected, $result);
    }
}
