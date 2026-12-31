<?php
require_once __DIR__ . '/AssertMultipleTrait.php';

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

class AssertMultipleTrait_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testEveryFailureIsReportedAndLaterChecksStillRun()
    {
        $ran = array();
        $message = '';
        try {
            $this->assertMultiple(
                function () use (&$ran) {
                    $ran[] = 'first';
                    $this->assertSame('left', 'right', 'first is wrong');
                },
                function () use (&$ran) {
                    $ran[] = 'second';
                    throw new \RuntimeException('second broke');
                },
                function () use (&$ran) {
                    $ran[] = 'third';
                    $this->assertSame(1, 1);
                }
            );
        } catch (AssertionFailedError $e) {
            $message = $e->getMessage();
        }

        $this->assertMultiple(
            fn () => $this->assertSame(array('first', 'second', 'third'), $ran),
            fn () => $this->assertStringContainsString('2 of 3 checks failed', $message),
            fn () => $this->assertStringContainsString('first is wrong', $message),
            fn () => $this->assertStringContainsString("-'left'", $message, 'what was expected'),
            fn () => $this->assertStringContainsString("+'right'", $message, 'what came instead'),
            fn () => $this->assertStringContainsString('RuntimeException: second broke', $message)
        );
    }
}
