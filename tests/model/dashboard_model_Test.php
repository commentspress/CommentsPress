<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../library/migrator.php';
require_once __DIR__ . '/../../model/dashboard-model.php';
require_once __DIR__ . '/../../model/reviews-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Dashboard aggregate counts, global and per-client, against a full in-memory
 * schema (migrations 0001-0004) injected via $GLOBALS['acme_test_db'].
 */
class dashboard_model_Test extends TestCase
{
    use AssertMultipleTrait;

    private $previous;
    /** @var PDO */
    private $db;
    private $clientA;
    private $clientB;

    protected function setUp(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('pdo_sqlite not available');
        }
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        migrator_run($this->db, dirname(__DIR__, 2) . '/migrations');
        $this->clientA = $this->db->query("SELECT id FROM clients WHERE slug='default'")->fetchColumn();
        $this->clientB = bin2hex(random_bytes(16));
        $this->db->prepare('INSERT INTO clients (id,name,slug,apiKey,allowedOrigins,settings) VALUES (:i,:n,:s,:k,:o,:st)')
            ->execute(array(':i' => $this->clientB, ':n' => 'B', ':s' => 'blog2', ':k' => bin2hex(random_bytes(6)), ':o' => '*', ':st' => '{}'));

        // client A: page + 2 comments (1 pending), a thread, a contact form
        $this->db->exec("INSERT INTO users (id,email,displayName,password,clientLevel) VALUES ('u0000000000000000000000000000000','u@x.com','U','x','1')");
        $this->db->exec("INSERT INTO pages (id,clientId,slug) VALUES ('pa000000000000000000000000000000','{$this->clientA}','a')");
        $this->db->exec("INSERT INTO comments (id,commentText,userId,pageId,approved) VALUES ('ca000000000000000000000000000001','x','u0000000000000000000000000000000','pa000000000000000000000000000000',1)");
        $this->db->exec("INSERT INTO comments (id,commentText,userId,pageId,approved) VALUES ('ca000000000000000000000000000002','y','u0000000000000000000000000000000','pa000000000000000000000000000000',NULL)");
        $this->db->exec("INSERT INTO threads (id,clientId) VALUES ('ta000000000000000000000000000000','{$this->clientA}')");
        $this->db->exec("INSERT INTO contactForms (email,subject,message,clientId) VALUES ('a@x.com','s','m','{$this->clientA}')");

        $this->previous = isset($GLOBALS['acme_test_db']) ? $GLOBALS['acme_test_db'] : null;
        $GLOBALS['acme_test_db'] = $this->db;
    }

    protected function tearDown(): void
    {
        if ($this->previous !== null) { $GLOBALS['acme_test_db'] = $this->previous; }
        else { unset($GLOBALS['acme_test_db']); }
    }

    public function testGlobalStats()
    {
        flagComment('ca000000000000000000000000000001', 'u0000000000000000000000000000000', '', 'spam');
        flagComment('ca000000000000000000000000000001', 'u0000000000000000000000000000000', '', 'offensive');
        $s = getDashboardStats();
        $this->assertMultiple(
            fn () => $this->assertSame(1, $s['flagged'], 'comments, not reports'),
            fn () => $this->assertSame(2, $s['totalComments']),
            fn () => $this->assertSame(1, $s['pendingComments']),
            fn () => $this->assertSame(1, $s['threads']),
            fn () => $this->assertSame(1, $s['contactForms']),
            fn () => $this->assertSame(2, $s['clients']) // default + blog2
        );
    }

    public function testClientScopedStats()
    {
        $a = getDashboardStats($this->clientA);
        $this->assertMultiple(
            fn () => $this->assertSame(2, $a['totalComments']),
            fn () => $this->assertSame(1, $a['pendingComments']),
            fn () => $this->assertSame(1, $a['threads']),
            fn () => $this->assertSame(1, $a['contactForms'])
        );

        $b = getDashboardStats($this->clientB);
        $this->assertMultiple(
            fn () => $this->assertSame(0, $b['totalComments']),
            fn () => $this->assertSame(0, $b['pendingComments']),
            fn () => $this->assertSame(0, $b['threads']),
            fn () => $this->assertSame(0, $b['flagged']),
            fn () => $this->assertSame(0, $b['contactForms'])
        );
    }
}
