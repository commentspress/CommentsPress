<?php
/**
 * Moderation notifications.
 *
 * The decision of WHETHER to notify is a pure, testable function; the actual
 * send is best-effort (never fails the request). Notifications are gated by a
 * per-client `notifyModerators` setting (falling back to the global config).
 *
 * PHP 7.4 compatible.
 */

if (!function_exists('should_notify_moderators')) {
    /**
     * Whether to email moderators about a new pending/flagged comment.
     *
     * @param array|false $client   resolved client row (or false)
     * @param string      $event    'pending' | 'flagged'
     * @return bool
     */
    function should_notify_moderators($client, $event = 'pending')
    {
        // Flagged content is always worth surfacing; pending is opt-in per client.
        if ($event === 'flagged') {
            $default = true;
        } else {
            $default = false;
        }
        if (function_exists('clientSettingBool')) {
            return clientSettingBool($client, 'notifyModerators', $default);
        }
        return $default;
    }
}

if (!function_exists('notify_moderators')) {
    /**
     * Best-effort: email each moderator of a client. Never throws.
     *
     * @param string $clientId
     * @param string $subject
     * @param string $body
     * @return int number of recipients attempted
     */
    function notify_moderators($clientId, $subject, $body)
    {
        if (empty($clientId) || !function_exists('listClientModerators') || !function_exists('sendEmail')) {
            return 0;
        }
        $sent = 0;
        try {
            $mods = listClientModerators($clientId);
            foreach ($mods as $mod) {
                if (empty($mod['email'])) {
                    continue;
                }
                try {
                    sendEmail($subject, $mod['email'], $body);
                    $sent++;
                } catch (\Throwable $e) {
                    // swallow per-recipient failures
                }
            }
        } catch (\Throwable $e) {
            // never let notification failure affect the caller
        }
        return $sent;
    }
}
