<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Loads the real sql/schema/sqlite.sql into an in-memory SQLite database using
 * the same parsing the installer uses, then exercises the schema: seeded config,
 * PHP-generated UUID ids, and nested comments (parentId).
 *
 * This is the driver-portability proof for M1 that runs without a live server.
 */
class SqliteSchema_Test extends TestCase
{
    use AssertMultipleTrait;

    /** @var PDO */
    private $pdo;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite not available');
        }
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->loadSchema(dirname(__DIR__, 2) . '/sql/schema/sqlite.sql');
    }

    /** Mirror installRunSchema()'s non-mysql parsing: strip comments, split on ';'. */
    private function loadSchema($path)
    {
        $content = file_get_contents($path);
        $commands = '';
        foreach (explode("\n", $content) as $line) {
            $line = trim($line);
            if ($line !== '' && substr($line, 0, 2) !== '--') {
                $commands .= $line . "\n";
            }
        }
        foreach (explode(';', $commands) as $sql) {
            $sql = trim($sql);
            if ($sql !== '') {
                $this->pdo->exec($sql);
            }
        }
    }

    private function uuid()
    {
        return bin2hex(random_bytes(16));
    }

    public function testCoreTablesExist()
    {
        $rows = $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (array('configuration', 'users', 'pages', 'comments', 'threads', 'conversations', 'commentVotes', 'flaggedComment', 'contactForms') as $t) {
            $this->assertContains($t, $rows, "missing table $t");
        }
    }

    public function testConfigurationSeeded()
    {
        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM configuration')->fetchColumn();
        $this->assertSame(5, $count);
    }

    public function testNestedCommentInsertWithPhpUuids()
    {
        $userId = $this->uuid();
        $this->pdo->prepare('INSERT INTO users (id, email, displayName, password, clientLevel) VALUES (:id, :email, :dn, :pw, :cl)')
            ->execute(array(':id' => $userId, ':email' => 'a@b.com', ':dn' => 'A', ':pw' => 'x', ':cl' => '2'));

        $pageId = $this->uuid();
        $this->pdo->prepare('INSERT INTO pages (id, slug, lockedComments) VALUES (:id, :slug, 0)')
            ->execute(array(':id' => $pageId, ':slug' => 'hello'));

        $parentId = $this->uuid();
        $this->pdo->prepare('INSERT INTO comments (id, commentText, userId, pageId) VALUES (:id, :t, :u, :p)')
            ->execute(array(':id' => $parentId, ':t' => 'parent', ':u' => $userId, ':p' => $pageId));

        $childId = $this->uuid();
        $this->pdo->prepare('INSERT INTO comments (id, parentId, commentText, userId, pageId) VALUES (:id, :pid, :t, :u, :p)')
            ->execute(array(':id' => $childId, ':pid' => $parentId, ':t' => 'child', ':u' => $userId, ':p' => $pageId));

        $child = $this->pdo->query('SELECT parentId FROM comments WHERE commentText = "child"')->fetch(PDO::FETCH_ASSOC);
        $this->assertMultiple(
            fn () => $this->assertSame($parentId, $child['parentId']),
            fn () => $this->assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM comments')->fetchColumn())
        );
    }

    public function testClientLevelCheckConstraintRejectsBadValue()
    {
        $this->expectException(PDOException::class);
        $this->pdo->prepare('INSERT INTO users (id, email, displayName, password, clientLevel) VALUES (:id, :email, :dn, :pw, :cl)')
            ->execute(array(':id' => $this->uuid(), ':email' => 'bad@b.com', ':dn' => 'A', ':pw' => 'x', ':cl' => '9'));
    }
}
