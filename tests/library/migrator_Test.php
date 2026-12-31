<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/migrator.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Migrator tests against a fresh in-memory SQLite database using the real
 * migrations/ directory. Deterministic; no live server.
 */
class migrator_Test extends TestCase
{
    use AssertMultipleTrait;

    /** @var PDO */
    private $db;
    /** @var string */
    private $dir;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite not available');
        }
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->dir = dirname(__DIR__, 2) . '/migrations';
    }

    public function testFreshRunAppliesAllMigrationsInOrder()
    {
        $results = migrator_run($this->db, $this->dir);
        $statuses = array();
        foreach ($results as $r) {
            $statuses[$r['version']] = $r['status'];
        }
        $this->assertMultiple(
            fn () => $this->assertSame('applied', $statuses['0001']),
            fn () => $this->assertSame('applied', $statuses['0002']),
            fn () => $this->assertSame('applied', $statuses['0003'])
        );
        // Current version tracks the highest available migration (future-proof).
        $all = migrator_discover($this->dir);
        $latest = end($all)['version'];
        $this->assertSame($latest, migrator_current_version($this->db));
    }

    public function testClientsMigrationCreatesDefaultClient()
    {
        migrator_run($this->db, $this->dir);
        $tables = $this->db->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertContains('clients', $tables);
        $slug = $this->db->query("SELECT slug FROM clients")->fetchColumn();
        $this->assertSame('default', $slug);
    }

    public function testCreatesSchemaAndSeeds()
    {
        migrator_run($this->db, $this->dir);
        $count = (int) $this->db->query('SELECT COUNT(*) FROM configuration')->fetchColumn();
        $this->assertSame(5, $count);
        $tables = $this->db->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertMultiple(
            fn () => $this->assertContains('comments', $tables),
            fn () => $this->assertContains('schema_version', $tables)
        );
    }

    public function testCreatesIndexes()
    {
        migrator_run($this->db, $this->dir);
        $idx = $this->db->query("SELECT name FROM sqlite_master WHERE type='index' AND name LIKE 'idx_%'")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertMultiple(
            fn () => $this->assertContains('idx_comments_pageId', $idx),
            fn () => $this->assertContains('idx_comments_parentId', $idx)
        );
    }

    public function testReRunIsNoOp()
    {
        migrator_run($this->db, $this->dir);
        $second = migrator_run($this->db, $this->dir);
        $this->assertMultiple(
            fn () => $this->assertCount(0, $second, 're-running should apply nothing'),
            fn () => $this->assertEmpty(migrator_pending($this->db, $this->dir))
        );
    }

    public function testLegacySchemaIsBaselineAdopted()
    {
        // Simulate a legacy install: schema present, no schema_version rows.
        migrator_run_sql_file($this->db, dirname(__DIR__, 2) . '/sql/schema/sqlite.sql');
        $results = migrator_run($this->db, $this->dir);
        $byVersion = array();
        foreach ($results as $r) {
            $byVersion[$r['version']] = $r['status'];
        }
        $this->assertMultiple(
            fn () => $this->assertSame('baseline-adopted', $byVersion['0001'], '0001 must be adopted, not re-run'),
            fn () => $this->assertSame('applied', $byVersion['0002']),
            fn () => $this->assertSame('applied', $byVersion['0003'])
        );
        $all = migrator_discover($this->dir);
        $latest = end($all)['version'];
        $this->assertSame($latest, migrator_current_version($this->db));
    }

    public function testPendingBeforeAndAfter()
    {
        $before = migrator_pending($this->db, $this->dir);
        $this->assertGreaterThanOrEqual(2, count($before));
        migrator_run($this->db, $this->dir);
        $this->assertEmpty(migrator_pending($this->db, $this->dir));
    }

    public function testDiscoverSortsByVersion()
    {
        $all = migrator_discover($this->dir);
        $versions = array_column($all, 'version');
        $sorted = $versions;
        sort($sorted, SORT_STRING);
        $this->assertMultiple(
            fn () => $this->assertSame($sorted, $versions),
            fn () => $this->assertSame('0001', $versions[0])
        );
    }

    public function testCurrentVersionNullWhenNothingApplied()
    {
        migrator_ensure_version_table($this->db);
        $this->assertNull(migrator_current_version($this->db));
    }
}
