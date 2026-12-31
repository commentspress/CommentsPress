<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../model/roles-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Pure role-hierarchy logic (no DB): ranking, comparisons, level mapping,
 * and effective-role resolution when no per-client row exists.
 */
class roles_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testRankOrder()
    {
        $this->assertMultiple(
            fn () => $this->assertGreaterThan(roleRank('user'), roleRank('author')),
            fn () => $this->assertGreaterThan(roleRank('author'), roleRank('moderator')),
            fn () => $this->assertGreaterThan(roleRank('moderator'), roleRank('admin')),
            fn () => $this->assertGreaterThan(roleRank('admin'), roleRank('superadmin'))
        );
    }

    public function testUnknownRoleRanksZero()
    {
        $this->assertSame(0, roleRank('wizard'));
    }

    public function testRoleAtLeast()
    {
        $this->assertMultiple(
            fn () => $this->assertTrue(roleAtLeast('admin', 'moderator')),
            fn () => $this->assertTrue(roleAtLeast('moderator', 'moderator')),
            fn () => $this->assertFalse(roleAtLeast('author', 'moderator'))
        );
    }

    public function testLevelMapping()
    {
        $this->assertMultiple(
            fn () => $this->assertSame('superadmin', roleFromClientLevel(3)),
            fn () => $this->assertSame('admin', roleFromClientLevel(2)),
            fn () => $this->assertSame('user', roleFromClientLevel(1)),
            fn () => $this->assertSame('user', roleFromClientLevel(0))
        );
    }

    public function testSuperadminOutranksEverywhereWithoutClient()
    {
        $user = array('id' => 'u1', 'clientLevel' => 3);
        // even with a null client, a superadmin resolves to superadmin
        $this->assertMultiple(
            fn () => $this->assertSame('superadmin', effectiveRole($user, null)),
            fn () => $this->assertTrue(userCan($user, null, 'admin'))
        );
    }

    public function testPlainUserBaseline()
    {
        $user = array('id' => 'u1', 'clientLevel' => 1);
        $this->assertMultiple(
            fn () => $this->assertSame('user', effectiveRole($user, null)),
            fn () => $this->assertFalse(userCan($user, null, 'moderator'))
        );
    }

    public function testGlobalAdminBaseline()
    {
        $user = array('id' => 'u1', 'clientLevel' => 2);
        $this->assertMultiple(
            fn () => $this->assertSame('admin', effectiveRole($user, null)),
            fn () => $this->assertTrue(userCan($user, null, 'moderator'))
        );
    }
}
