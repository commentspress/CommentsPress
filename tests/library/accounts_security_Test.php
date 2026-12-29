<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once 'config/connections.php';
require_once 'library/functions.php';

use PHPUnit\Framework\TestCase;

class accounts_securityTest extends TestCase
{
    public function testPasswordMatchesBothStoredForms()
    {
        $typed = 'Trial&Run!2026';
        $asTyped = password_hash($typed, PASSWORD_BCRYPT, array('cost' => 4));
        $escaped = password_hash(filter_var($typed, FILTER_SANITIZE_FULL_SPECIAL_CHARS), PASSWORD_BCRYPT, array('cost' => 4));

        $this->assertTrue(passwordMatches($typed, $asTyped));
        $this->assertTrue(passwordMatches($typed, $escaped), 'accounts made on the old pages keep working');
        $this->assertFalse(passwordMatches('Trial&Run!2027', $asTyped));
        $this->assertFalse(passwordMatches('', $asTyped));
        $this->assertFalse(passwordMatches(array($typed), $asTyped));
        $this->assertFalse(passwordMatches($typed, null));
    }

    /**
     * Comments, contact messages, page slugs and names come from visitors, so
     * a page may only print them escaped.
     */
    public function testViewsEscapeWhatVisitorsWrote()
    {
        $raw = array();
        $value = '\\$(?:review|row|t|m)\\[\'(?:commentText|slug|email|subject|message|displayName|name|data)\'\\]'
            . '|\\$_SESSION\\[\'clientData\'\\]\\[\'displayName\'\\]|\\$client(?:DisplayName|Email|Password)';
        foreach (glob(dirname(__DIR__, 2) . '/view/*.php') as $file) {
            foreach (explode("\n", php_strip_whitespace($file)) as $line) {
                if (preg_match('/(?:<\?=|echo)\s*\(?\s*(?:' . $value . ')/', $line)) {
                    $raw[] = basename($file) . ': ' . trim($line);
                }
            }
        }
        $this->assertSame(array(), $raw);
    }
}
