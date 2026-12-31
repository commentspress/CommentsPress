<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/spam.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

class spam_Test extends TestCase
{
    use AssertMultipleTrait;

    protected function tearDown(): void
    {
        // clear any registered external checker between tests
        spam_register_checker(null);
    }

    public function testCleanCommentScoresZero()
    {
        $this->assertSame(0, spam_score('A perfectly nice and thoughtful comment.'));
    }

    public function testExcessLinksIncreaseScore()
    {
        $text = 'buy http://a.com http://b.com http://c.com http://d.com now';
        // 4 links, max 2 -> (4-2)*2 = 4
        $this->assertSame(4, spam_score($text, array('max_links' => 2)));
    }

    public function testBareWwwCountsAsLink()
    {
        $this->assertSame(1, spam_count_links('visit www.example.com today'));
    }

    public function testBannedWordsAddScore()
    {
        $score = spam_score('cheap VIAGRA here', array('banned_words' => array('viagra')));
        $this->assertGreaterThanOrEqual(3, $score);
    }

    public function testShoutingAddsScore()
    {
        $this->assertGreaterThanOrEqual(2, spam_score('THIS IS ALL SHOUTING AND VERY LOUD INDEED'));
    }

    public function testShouldHoldThreshold()
    {
        $this->assertMultiple(
            fn () => $this->assertTrue(spam_should_hold(3, 3)),
            fn () => $this->assertFalse(spam_should_hold(2, 3))
        );
    }

    public function testParseBannedWords()
    {
        $this->assertMultiple(
            fn () => $this->assertSame(array('spam', 'viagra', 'casino'), spam_parse_banned_words("Spam, VIAGRA\ncasino,")),
            fn () => $this->assertSame(array(), spam_parse_banned_words(''))
        );
    }

    public function testCheckUsesLocalHeuristicByDefault()
    {
        $r = spam_check('http://a http://b http://c http://d', array('max_links' => 1, 'threshold' => 3));
        $this->assertMultiple(
            fn () => $this->assertTrue($r['hold']),
            fn () => $this->assertSame('local', $r['source'])
        );
    }

    public function testExternalCheckerOverridesLocal()
    {
        spam_register_checker(function ($text, $ctx) { return true; }); // always spam
        $r = spam_check('totally clean text');
        $this->assertMultiple(
            fn () => $this->assertTrue($r['hold']),
            fn () => $this->assertSame('external', $r['source'])
        );

        spam_register_checker(function ($text, $ctx) { return false; }); // always ham
        $r2 = spam_check('http://a http://b http://c http://d', array('max_links' => 1));
        $this->assertMultiple(
            fn () => $this->assertFalse($r2['hold']),
            fn () => $this->assertSame('external', $r2['source'])
        );
    }

    public function testExternalCheckerNullFallsThrough()
    {
        spam_register_checker(function ($text, $ctx) { return null; }); // unknown
        $r = spam_check('clean');
        $this->assertSame('local', $r['source']);
    }
}
