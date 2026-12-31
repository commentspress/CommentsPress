<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../library/migrator.php';
require_once __DIR__ . '/../../model/conversations-model.php';
require_once __DIR__ . '/../../model/form-model.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Thread lifecycle + contact-form scoping against a full in-memory schema
 * (migrations 0001-0004), injected via $GLOBALS['acme_test_db'].
 */
class chat_model_Test extends TestCase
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

        $this->previous = isset($GLOBALS['acme_test_db']) ? $GLOBALS['acme_test_db'] : null;
        $GLOBALS['acme_test_db'] = $this->db;
    }

    protected function tearDown(): void
    {
        if ($this->previous !== null) { $GLOBALS['acme_test_db'] = $this->previous; }
        else { unset($GLOBALS['acme_test_db']); }
    }

    public function testStartThreadAndSendMessages()
    {
        $t = startThread($this->clientA, 'visitor@x.com');
        $this->assertSame(1, $t['rowsChanged']);
        $threadId = $t['lastId'];

        sendMessage($threadId, 'hello', null);          // visitor
        sendMessage($threadId, 'hi, I am an agent', 'agent-id-000000000000000000000000');

        $msgs = getConversation($threadId);
        $this->assertCount(2, $msgs);
        $this->assertMultiple(
            fn () => $this->assertNull($msgs[0]['userId']),
            fn () => $this->assertSame('agent-id-000000000000000000000000', $msgs[1]['userId'])
        );
    }

    public function testGetThreadReturnsClientAndEmail()
    {
        $threadId = startThread($this->clientA, 'v@x.com')['lastId'];
        $thread = getThread($threadId);
        $this->assertMultiple(
            fn () => $this->assertSame($this->clientA, $thread['clientId']),
            fn () => $this->assertSame('v@x.com', $thread['email'])
        );
    }

    public function testListThreadsIsClientScopedWithCounts()
    {
        $ta = startThread($this->clientA)['lastId'];
        sendMessage($ta, 'a1'); sendMessage($ta, 'a2');
        startThread($this->clientB);

        $listA = listThreads($this->clientA);
        $listB = listThreads($this->clientB);
        $this->assertMultiple(
            fn () => $this->assertCount(1, $listA),
            fn () => $this->assertCount(1, $listB),
            fn () => $this->assertSame(2, (int) $listA[0]['messageCount']),
            fn () => $this->assertSame(0, (int) $listB[0]['messageCount'])
        );
    }

    public function testContactFormScoping()
    {
        submitForm('Hi', 'message A', 'a@x.com', $this->clientA);
        submitForm('Yo', 'message B', 'b@x.com', $this->clientB);
        $this->assertMultiple(
            fn () => $this->assertCount(1, getContactForms($this->clientA)),
            fn () => $this->assertCount(1, getContactForms($this->clientB)),
            fn () => $this->assertCount(2, getContactForms()) // unscoped = all
        );
    }
}
