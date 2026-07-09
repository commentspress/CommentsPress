<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/configuration-model.php';
require_once __DIR__ . '/../../model/clients-model.php';
require_once __DIR__ . '/../../library/notifications.php';

use PHPUnit\Framework\TestCase;

/**
 * Tests the pure "should we notify moderators?" decision. Per-client settings
 * override the event defaults (pending = off, flagged = on).
 */
class notifications_Test extends TestCase
{
    private function client(array $settings)
    {
        return array('id' => 'c1', 'settings' => json_encode($settings));
    }

    public function testFlaggedDefaultsOn()
    {
        $this->assertTrue(should_notify_moderators($this->client(array()), 'flagged'));
    }

    public function testPendingDefaultsOff()
    {
        $this->assertFalse(should_notify_moderators($this->client(array()), 'pending'));
    }

    public function testPerClientEnablesPending()
    {
        $this->assertTrue(should_notify_moderators($this->client(array('notifyModerators' => true)), 'pending'));
    }

    public function testPerClientDisablesFlagged()
    {
        $this->assertFalse(should_notify_moderators($this->client(array('notifyModerators' => false)), 'flagged'));
    }
}
