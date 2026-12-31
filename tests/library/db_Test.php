<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/db.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * A minimal PDO stand-in that only answers the driver-name query, so the
 * dialect helpers can be tested for MySQL/PostgreSQL without a live server.
 */
class FakeDriverPDO extends PDO
{
    /** @var string */
    private $driverName;
    public function __construct($driverName)
    {
        // Intentionally skip parent::__construct — no real connection needed.
        $this->driverName = $driverName;
    }
    #[\ReturnTypeWillChange]
    public function getAttribute($attribute)
    {
        return $this->driverName;
    }
}

/**
 * Tests for the driver-agnostic SQL helpers in library/db.php.
 */
class db_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testBuildDsnMysql()
    {
        $dsn = db_build_dsn(array('driver' => 'mysql', 'server' => 'db', 'port' => '3306', 'dbname' => 'cp'));
        $this->assertSame('mysql:host=db;port=3306;dbname=cp', $dsn);
    }

    public function testBuildDsnMysqlDefaultsPort()
    {
        $dsn = db_build_dsn(array('driver' => 'mysql', 'server' => 'db', 'dbname' => 'cp'));
        $this->assertSame('mysql:host=db;port=3306;dbname=cp', $dsn);
    }

    public function testBuildDsnPostgres()
    {
        $dsn = db_build_dsn(array('driver' => 'pgsql', 'server' => 'db', 'dbname' => 'cp'));
        $this->assertSame('pgsql:host=db;port=5432;dbname=cp', $dsn);
    }

    public function testBuildDsnSqliteWithPath()
    {
        $dsn = db_build_dsn(array('driver' => 'sqlite', 'sqlite_path' => '/tmp/cp.sqlite'));
        $this->assertSame('sqlite:/tmp/cp.sqlite', $dsn);
    }

    public function testBuildDsnDefaultsToMysql()
    {
        $dsn = db_build_dsn(array('server' => 'db', 'dbname' => 'cp'));
        $this->assertStringStartsWith('mysql:', $dsn);
    }

    public function testNowIsPortable()
    {
        $this->assertSame('CURRENT_TIMESTAMP', db_now());
    }

    public function testUpsertMysql()
    {
        $sql = db_upsert_sql(new FakeDriverPDO('mysql'), 'configuration', array('name', 'data'), array('name'), array('data'));
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('INSERT INTO configuration (name, data) VALUES (:name, :data)', $sql),
            fn () => $this->assertStringContainsString('ON DUPLICATE KEY UPDATE data = VALUES(data)', $sql)
        );
    }

    public function testUpsertPostgres()
    {
        $sql = db_upsert_sql(new FakeDriverPDO('pgsql'), 'configuration', array('name', 'data'), array('name'), array('data'));
        $this->assertStringContainsString('ON CONFLICT (name) DO UPDATE SET data = EXCLUDED.data', $sql);
    }

    public function testUpsertSqlite()
    {
        $sql = db_upsert_sql(new FakeDriverPDO('sqlite'), 'configuration', array('name', 'data'), array('name'), array('data'));
        $this->assertStringContainsString('INSERT OR REPLACE INTO configuration (name, data) VALUES (:name, :data)', $sql);
    }

    public function testDriverDetectionFromRealSqlitePdo()
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite not available');
        }
        $pdo = new PDO('sqlite::memory:');
        $this->assertSame('sqlite', db_driver($pdo));
    }

    public function testDriverDetectionOnNonPdoReturnsEmpty()
    {
        $this->assertSame('', db_driver(new stdClass()));
    }
}
