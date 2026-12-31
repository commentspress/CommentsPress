<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/configuration-model.php';
require_once __DIR__ . '/../../model/clients-model.php';
require_once __DIR__ . '/../../library/chatbot.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Chatbot responder logic: keyword rules parsing/matching, mode/responder
 * selection from client settings, and the webhook responder with a mocked HTTP.
 */
class chatbot_Test extends TestCase
{
    use AssertMultipleTrait;

    private function client(array $settings)
    {
        return array('id' => 'c1', 'slug' => 'blog1', 'settings' => json_encode($settings));
    }

    public function testParseRules()
    {
        $rules = chatbot_parse_rules("hours|open=We are open 9-5\ncost|price = See /pricing\nignored line");
        $this->assertCount(2, $rules);
        $this->assertMultiple(
            fn () => $this->assertSame(array('hours', 'open'), $rules[0]['keywords']),
            fn () => $this->assertSame('We are open 9-5', $rules[0]['reply']),
            fn () => $this->assertSame('See /pricing', $rules[1]['reply'])
        );
    }

    public function testKeywordReplyMatchesFirstRule()
    {
        $rules = chatbot_parse_rules("hours=Open 9-5\nprice=See pricing");
        $this->assertMultiple(
            fn () => $this->assertSame('Open 9-5', chatbot_keyword_reply('what are your HOURS?', $rules, 'fallback')),
            fn () => $this->assertSame('See pricing', chatbot_keyword_reply('how much is the price', $rules, 'fallback'))
        );
    }

    public function testKeywordReplyFallbackWhenNoMatch()
    {
        $rules = chatbot_parse_rules('hours=Open 9-5');
        $this->assertSame('Ask us anything', chatbot_keyword_reply('hello there', $rules, 'Ask us anything'));
    }

    public function testModeOffReturnsNull()
    {
        $this->assertMultiple(
            fn () => $this->assertNull(chatbot_respond('hi', $this->client(array('chatbotMode' => 'off')))),
            fn () => $this->assertNull(chatbot_respond('hi', $this->client(array())))
        );
    }

    public function testKeywordModeRespond()
    {
        $client = $this->client(array('chatbotMode' => 'keyword', 'chatbotRules' => 'refund=Email support for refunds', 'chatbotFallback' => 'Can you rephrase?'));
        $this->assertMultiple(
            fn () => $this->assertSame('Email support for refunds', chatbot_respond('I want a refund', $client)),
            fn () => $this->assertSame('Can you rephrase?', chatbot_respond('unrelated', $client))
        );
    }

    public function testKeywordModeNullWhenNoFallback()
    {
        $client = $this->client(array('chatbotMode' => 'keyword', 'chatbotRules' => 'refund=x'));
        $this->assertNull(chatbot_respond('hello', $client));
    }

    public function testWebhookResponderWithMockedHttp()
    {
        $http = function ($url, $body) {
            $decoded = json_decode($body, true);
            return json_encode(array('reply' => 'echo: ' . $decoded['message']));
        };
        $client = $this->client(array('chatbotMode' => 'webhook', 'chatbotWebhook' => 'https://bot.example/api'));
        $this->assertSame('echo: hi', chatbot_respond('hi', $client, $http));
    }

    public function testWebhookReturnsNullOnBadResponse()
    {
        $http = function ($url, $body) { return 'not json'; };
        $this->assertNull(chatbot_webhook_reply('hi', array(), 'https://x', $http));
        $http2 = function ($url, $body) { return json_encode(array('nope' => 1)); };
        $this->assertNull(chatbot_webhook_reply('hi', array(), 'https://x', $http2));
    }

    public function testWebhookNullWithoutUrl()
    {
        $this->assertNull(chatbot_webhook_reply('hi', array(), '', function () { return '{"reply":"x"}'; }));
    }

    public function testGreeting()
    {
        $this->assertMultiple(
            fn () => $this->assertSame('Hi! How can we help?', chatbot_greeting($this->client(array('chatbotMode' => 'keyword', 'chatbotGreeting' => 'Hi! How can we help?')))),
            fn () => $this->assertSame('', chatbot_greeting($this->client(array('chatbotMode' => 'off', 'chatbotGreeting' => 'ignored'))))
        );
    }
}
