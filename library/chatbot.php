<?php
/**
 * Pluggable chatbot responder for the conversations/chat widget.
 *
 * A responder maps an incoming message to a reply string (or null = no reply,
 * hand off to a human). Two responders ship: a keyword-rules responder (rules
 * stored per client) and a webhook responder (POST to a configured URL — e.g. a
 * small LLM proxy) with an injectable HTTP function so it is testable without a
 * network. There is no hard dependency on any AI vendor.
 *
 * Per-client settings consumed (via clientSetting):
 *   chatbotMode      'off' | 'keyword' | 'webhook'   (default 'off')
 *   chatbotRules     lines of "kw1|kw2=reply"        (keyword mode)
 *   chatbotFallback  reply when no rule matches
 *   chatbotGreeting  opening message (optional)
 *   chatbotWebhook   URL for webhook mode
 *
 * PHP 7.4 compatible. No side effects on include.
 */

if (!function_exists('chatbot_parse_rules')) {
    /**
     * Parse a rules blob into [{keywords:[...], reply:"..."}]. Each non-empty
     * line is "kw1|kw2|... = reply text". Lines without '=' are ignored.
     *
     * @param string|array $raw
     * @return array<int,array{keywords:array,reply:string}>
     */
    function chatbot_parse_rules($raw)
    {
        $lines = is_array($raw) ? $raw : preg_split('/[\r\n]+/', (string) $raw);
        $rules = array();
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '' || strpos($line, '=') === false) {
                continue;
            }
            list($left, $reply) = explode('=', $line, 2);
            $keywords = array();
            foreach (explode('|', $left) as $kw) {
                $kw = strtolower(trim($kw));
                if ($kw !== '') {
                    $keywords[] = $kw;
                }
            }
            $reply = trim($reply);
            if (!empty($keywords) && $reply !== '') {
                $rules[] = array('keywords' => $keywords, 'reply' => $reply);
            }
        }
        return $rules;
    }
}

if (!function_exists('chatbot_keyword_reply')) {
    /**
     * Return the reply for the first rule any of whose keywords appear in the
     * message (case-insensitive substring), else $fallback (which may be '').
     *
     * @param string $message
     * @param array  $rules    from chatbot_parse_rules()
     * @param string $fallback
     * @return string
     */
    function chatbot_keyword_reply($message, array $rules, $fallback = '')
    {
        $haystack = strtolower((string) $message);
        foreach ($rules as $rule) {
            foreach ($rule['keywords'] as $kw) {
                if ($kw !== '' && strpos($haystack, $kw) !== false) {
                    return $rule['reply'];
                }
            }
        }
        return $fallback;
    }
}

if (!function_exists('chatbot_webhook_reply')) {
    /**
     * Ask a webhook for a reply. POSTs JSON {message, context} and expects a
     * JSON object with a "reply" string. The HTTP call is injectable:
     *   $httpFn(string $url, string $jsonBody): ?string  (raw response, or null)
     * When $httpFn is null a cURL implementation is used.
     *
     * @return string|null
     */
    function chatbot_webhook_reply($message, array $context, $url, $httpFn = null)
    {
        if (empty($url)) {
            return null;
        }
        $body = json_encode(array('message' => $message, 'context' => $context));
        if ($httpFn === null) {
            $httpFn = 'chatbot_http_post_json';
        }
        $raw = $httpFn($url, $body);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (is_array($data) && isset($data['reply']) && is_string($data['reply']) && $data['reply'] !== '') {
            return $data['reply'];
        }
        return null;
    }
}

if (!function_exists('chatbot_http_post_json')) {
    /** Default HTTP POST for the webhook responder. Returns the raw body or null. */
    function chatbot_http_post_json($url, $jsonBody)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json', 'Accept: application/json'));
        curl_setopt($ch, CURLOPT_USERAGENT, 'CommentsPress');
        $res = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err || !is_string($res)) {
            return null;
        }
        return $res;
    }
}

if (!function_exists('chatbot_mode')) {
    /** Resolve the chatbot mode for a client ('off'|'keyword'|'webhook'). */
    function chatbot_mode($client)
    {
        if (function_exists('clientSetting')) {
            $mode = strtolower((string) clientSetting($client, 'chatbotMode', 'off'));
            return in_array($mode, array('off', 'keyword', 'webhook'), true) ? $mode : 'off';
        }
        return 'off';
    }
}

if (!function_exists('chatbot_respond')) {
    /**
     * Produce a bot reply for a message given a client's configuration, or null
     * when the bot is off / declines (hand off to a human).
     *
     * @param string      $message
     * @param array|false $client
     * @param callable|null $httpFn injectable HTTP for the webhook responder
     * @return string|null
     */
    function chatbot_respond($message, $client, $httpFn = null)
    {
        $mode = chatbot_mode($client);
        if ($mode === 'off') {
            return null;
        }
        if ($mode === 'keyword') {
            $rules = chatbot_parse_rules(function_exists('clientSetting') ? clientSetting($client, 'chatbotRules', '') : '');
            $fallback = function_exists('clientSetting') ? (string) clientSetting($client, 'chatbotFallback', '') : '';
            $reply = chatbot_keyword_reply($message, $rules, $fallback);
            return $reply !== '' ? $reply : null;
        }
        // webhook
        $url = function_exists('clientSetting') ? (string) clientSetting($client, 'chatbotWebhook', '') : '';
        $context = array('client' => is_array($client) && isset($client['slug']) ? $client['slug'] : null);
        return chatbot_webhook_reply($message, $context, $url, $httpFn);
    }
}

if (!function_exists('chatbot_greeting')) {
    /** The opening bot message for a client, or '' if none. */
    function chatbot_greeting($client)
    {
        if (chatbot_mode($client) === 'off') {
            return '';
        }
        return function_exists('clientSetting') ? (string) clientSetting($client, 'chatbotGreeting', '') : '';
    }
}
