<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/error_responses.php';

use App\ErrorStatus;
use PHPUnit\Framework\TestCase;

/**
 * Tests the JSON body that the comment, form, user and conversation endpoints send for an error.
 */
class errorResponses_Test extends TestCase
{
    public function testBodyHasTheStandardMessageAndTheErrorText()
    {
        $this->assertSame('{"errorMsg":"Bad Request","errors":"Wrong slug"}', ErrorStatus::body(400, 'Wrong slug'));
        $this->assertSame('{"errorMsg":"I\'m a teapot"}', ErrorStatus::body(418, null));
    }

    public function testErrorTextWithQuotesStaysReadable()
    {
        $body = json_decode(ErrorStatus::body(400, 'Unknown page "home"'), true);
        $this->assertSame('Unknown page "home"', $body['errors']);
    }
}
