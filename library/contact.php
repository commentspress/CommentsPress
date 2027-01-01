<?php
/**
 * Contact-form helpers: spam honeypot and per-client recipient resolution.
 *
 * The honeypot is a hidden field bots tend to fill; a filled honeypot means the
 * submission should be silently discarded (accepted to the sender, dropped
 * server-side). Recipients resolve from the client's `contactFormEmails` setting
 * with a fallback to the global configuration value.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

if (!function_exists('contact_is_honeypot_filled')) {
    /**
     * True when the honeypot field is non-empty (=> treat as spam).
     *
     * @param array  $input     request payload
     * @param string $fieldName honeypot field name (default 'website')
     */
    function contact_is_honeypot_filled(array $input, $fieldName = 'website')
    {
        return isset($input[$fieldName]) && trim((string) $input[$fieldName]) !== '';
    }
}

if (!function_exists('contact_recipients')) {
    /**
     * Resolve the recipient list for a client as an array of clean addresses.
     * Reads the per-client `contactFormEmails` setting (comma-separated), which
     * falls back to the global configuration value.
     *
     * @param array|false $client
     * @return string[]
     */
    function contact_recipients($client)
    {
        $raw = '';
        if (function_exists('clientSetting')) {
            $raw = (string) clientSetting($client, 'contactFormEmails', '');
        } elseif (function_exists('getConfigData')) {
            $row = getConfigData('contactFormEmails');
            $raw = ($row && isset($row['data'])) ? $row['data'] : '';
        }
        $out = array();
        foreach (explode(',', $raw) as $addr) {
            $addr = trim($addr);
            if ($addr !== '' && filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                $out[] = $addr;
            }
        }
        return $out;
    }
}

require_once __DIR__ . '/email_templates.php';

if (!function_exists('contact_notify')) {
    /**
     * Best-effort email of a contact submission to the client's recipients.
     * Never throws. Returns the number of recipients attempted.
     */
    function contact_notify($client, $subject, $body, $fromEmail)
    {
        if (!function_exists('sendEmail')) {
            return 0;
        }
        $sent = 0;
        foreach (contact_recipients($client) as $to) {
            try {
                email_send('contact', $to, array('subject' => $subject, 'message' => $body, 'from' => $fromEmail));
                $sent++;
            } catch (\Throwable $e) {
                // swallow per-recipient failures
            }
        }
        return $sent;
    }
}
