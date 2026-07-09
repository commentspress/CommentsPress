<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../model/roles-model.php';

use PHPUnit\Framework\TestCase;

/**
 * Pure role-hierarchy logic (no DB): ranking, comparisons, level mapping,
 * and effective-role resolution when no per-client row exists.
 */
class roles_Test extends TestCase
{
    public function testRankOrder()
    {
        $this->assertGreaterThan(roleRank('user'), roleRank('author'));
        $this->assertGreaterThan(roleRank('author'), roleRank('moderator'));
        $this->assertGreaterThan(roleRank('moderator'), roleRank('admin'));
        $this->assertGreaterThan(roleRank('admin'), roleRank('superadmin'));
    }

    public function testUnknownRoleRanksZero()
    {
        $this->assertSame(0, roleRank('wizard'));
    }

    public function testRoleAtLeast()
    {
        $this->assertTrue(roleAtLeast('admin', 'moderator'));
        $this->assertTrue(roleAtLeast('moderator', 'moderator'));
        $this->assertFalse(roleAtLeast('author', 'moderator'));
    }

    public function testLevelMapping()
    {
        $this->assertSame('superadmin', roleFromClientLevel(3));
        $this->assertSame('admin', roleFromClientLevel(2));
        $this->assertSame('user', roleFromClientLevel(1));
        $this->assertSame('user', roleFromClientLevel(0));
    }

    public function testSuperadminOutranksEverywhereWithoutClient()
    {
        $user = array('id' => 'u1', 'clientLevel' => 3);
        // even with a null client, a superadmin resolves to superadmin
        $this->assertSame('superadmin', effectiveRole($user, null));
        $this->assertTrue(userCan($user, null, 'admin'));
    }

    public function testPlainUserBaseline()
    {
        $user = array('id' => 'u1', 'clientLevel' => 1);
        $this->assertSame('user', effectiveRole($user, null));
        $this->assertFalse(userCan($user, null, 'moderator'));
    }

    public function testGlobalAdminBaseline()
    {
        $user = array('id' => 'u1', 'clientLevel' => 2);
        $this->assertSame('admin', effectiveRole($user, null));
        $this->assertTrue(userCan($user, null, 'moderator'));
    }
}
