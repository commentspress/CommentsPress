<?php
/**
 * Lightweight, dependency-free spam heuristics for comment moderation.
 *
 * spam_score() returns a numeric score from local signals (link count, banned
 * words, shouting, length); spam_should_hold() turns a score into a hold
 * decision against a threshold. Both are pure and unit-testable.
 *
 * An optional external checker (e.g. an Akismet-compatible service) can be
 * registered via spam_register_checker(); spam_check() consults it first and
 * falls back to the local heuristics. This keeps the vendor integration a
 * pluggable hook rather than a hard dependency. PHP 7.4 compatible.
 */

if (!function_exists('spam_count_links')) {
    /** Count URL-ish tokens in text. */
    function spam_count_links($text)
    {
        $count = preg_match_all('#\bhttps?://#i', (string) $text, $m);
        // also catch bare "www." and markdown/bbcode links
        $count += preg_match_all('#\bwww\.[a-z0-9-]+\.[a-z]{2,}#i', (string) $text, $m2);
        return (int) $count;
    }
}

if (!function_exists('spam_score')) {
    /**
     * Score a comment body. Higher = more spammy.
     *
     * Options (all optional):
     *   - banned_words:   array of lowercased substrings; each match adds 3
     *   - max_links:      links beyond this add 2 each (default 2)
     *
     * @param string $text
     * @param array  $options
     * @return int
     */
    function spam_score($text, array $options = array())
    {
        $text = (string) $text;
        $score = 0;

        $maxLinks = isset($options['max_links']) ? (int) $options['max_links'] : 2;
        $links = spam_count_links($text);
        if ($links > $maxLinks) {
            $score += ($links - $maxLinks) * 2;
        }

        $banned = isset($options['banned_words']) && is_array($options['banned_words']) ? $options['banned_words'] : array();
        if (!empty($banned)) {
            $lower = strtolower($text);
            foreach ($banned as $word) {
                $word = strtolower(trim((string) $word));
                if ($word !== '' && strpos($lower, $word) !== false) {
                    $score += 3;
                }
            }
        }

        // Shouting: mostly uppercase in a reasonably long message.
        $letters = preg_replace('/[^a-zA-Z]/', '', $text);
        if (strlen($letters) >= 20) {
            $upper = preg_replace('/[^A-Z]/', '', $text);
            if (strlen($upper) / strlen($letters) > 0.7) {
                $score += 2;
            }
        }

        return $score;
    }
}

if (!function_exists('spam_should_hold')) {
    /**
     * Decide whether a comment should be held for moderation.
     *
     * @param int $score     score from spam_score()
     * @param int $threshold hold when score >= threshold (default 3)
     * @return bool
     */
    function spam_should_hold($score, $threshold = 3)
    {
        return (int) $score >= (int) $threshold;
    }
}

if (!function_exists('spam_parse_banned_words')) {
    /** Parse a comma/newline separated banned-words string into a clean array. */
    function spam_parse_banned_words($raw)
    {
        if (is_array($raw)) {
            $parts = $raw;
        } else {
            $parts = preg_split('/[,\r\n]+/', (string) $raw);
        }
        $out = array();
        foreach ($parts as $p) {
            $p = strtolower(trim((string) $p));
            if ($p !== '') {
                $out[] = $p;
            }
        }
        return $out;
    }
}

if (!function_exists('spam_register_checker')) {
    /**
     * Register an external spam checker: fn(string $text, array $ctx): ?bool
     * returning true (spam), false (ham), or null (unknown / defer to local).
     */
    function spam_register_checker(?callable $checker = null)
    {
        static $registered = null;
        if (func_num_args() > 0) {
            $registered = $checker;
        }
        return $registered;
    }
}

if (!function_exists('spam_check')) {
    /**
     * Determine whether a comment should be held. Consults a registered external
     * checker first; on null/absent, falls back to the local heuristic score.
     *
     * @return array{hold:bool,score:int,source:string}
     */
    function spam_check($text, array $options = array())
    {
        $checker = spam_register_checker();
        if ($checker !== null) {
            $verdict = $checker($text, $options);
            if ($verdict === true) {
                return array('hold' => true, 'score' => 100, 'source' => 'external');
            }
            if ($verdict === false) {
                return array('hold' => false, 'score' => 0, 'source' => 'external');
            }
            // null => fall through to local heuristics
        }
        $score = spam_score($text, $options);
        $threshold = isset($options['threshold']) ? (int) $options['threshold'] : 3;
        return array('hold' => spam_should_hold($score, $threshold), 'score' => $score, 'source' => 'local');
    }
}
