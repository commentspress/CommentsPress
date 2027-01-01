<?php
/**
 * Outgoing mail. sendEmail() sends through the method chosen at install
 * (MAILMETHOD): disabled, mail (PHP's own mail function), smtp or sendgrid.
 *
 * A site can keep its own library/mailFunctions.php, which is never part of a
 * release. When that file defines sendEmail(), it is used instead of this one.
 *
 * PHP 7.4 compatible.
 */
if (!defined('APP_INIT')) {
    require_once __DIR__ . '/defaultRouting.php';
}
if (is_file(__DIR__ . '/mailFunctions.php')) {
    require_once __DIR__ . '/mailFunctions.php';
}

if (!function_exists('mail_method')) {
    /**
     * Normalise a stored mail method. Older installs saved "phpmailer" or
     * "default" for SMTP; anything unknown counts as disabled.
     *
     * @param string|null $method
     * @return string disabled|mail|smtp|sendgrid
     */
    function mail_method($method)
    {
        $method = strtolower(trim((string) $method));
        if ($method === 'phpmailer' || $method === 'default') {
            return 'smtp';
        }
        return in_array($method, array('mail', 'smtp', 'sendgrid'), true) ? $method : 'disabled';
    }
}

if (!function_exists('mail_recipients')) {
    /**
     * Split a comma separated recipient list into valid addresses.
     *
     * @param string $to
     * @return string[]
     */
    function mail_recipients($to)
    {
        $out = array();
        foreach (explode(',', (string) $to) as $address) {
            $address = trim($address);
            if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL)) {
                $out[] = $address;
            }
        }
        return $out;
    }
}

if (!function_exists('mail_sendgrid_payload')) {
    /**
     * The JSON body for SendGrid's v3 mail/send call.
     *
     * @param string   $from
     * @param string[] $recipients
     * @param string   $subject
     * @param string   $html
     * @param string   $replyTo
     * @return string
     */
    function mail_sendgrid_payload($from, array $recipients, $subject, $html, $replyTo = '')
    {
        $to = array();
        foreach ($recipients as $address) {
            $to[] = array('email' => $address);
        }
        $body = array(
            'personalizations' => array(array('to' => $to)),
            'from' => array('email' => $from),
            'subject' => (string) $subject,
            'content' => array(array('type' => 'text/html', 'value' => (string) $html)),
        );
        if ($replyTo !== '') {
            $body['reply_to'] = array('email' => $replyTo);
        }
        return json_encode($body);
    }
}

if (!function_exists('mail_send_sendgrid')) {
    /**
     * @return bool true when SendGrid accepted the message
     */
    function mail_send_sendgrid(array $config, array $recipients, $subject, $html)
    {
        $key = isset($config['SendGridKey']) ? $config['SendGridKey'] : '';
        if ($key === '' || !function_exists('curl_init')) {
            error_log('CommentsPress mail: SendGrid needs an API key and the curl extension.');
            return false;
        }
        $replyTo = isset($config['Reply-To']) ? $config['Reply-To'] : '';
        $curl = curl_init('https://api.sendgrid.com/v3/mail/send');
        curl_setopt_array($curl, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => mail_sendgrid_payload($config['From'], $recipients, $subject, $html, $replyTo),
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . $key,
                'Content-Type: application/json',
            ),
        ));
        curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        if ($error !== '' || $status < 200 || $status >= 300) {
            error_log('CommentsPress mail: SendGrid answered ' . $status . ($error !== '' ? ' (' . $error . ')' : ''));
            return false;
        }
        return true;
    }
}

if (!function_exists('mail_plain_text')) {
    /** The version of a message for mail readers that show no HTML. */
    function mail_plain_text($html)
    {
        $lines = preg_replace(array('#<(head|style|script)\b.*?</\1>#is', '#<br\s*/?>\n?#i', '#</(p|h[1-6]|li|tr)>\s*#i'), array('', "\n", "\n\n"), (string) $html);
        $text = html_entity_decode(strip_tags($lines), ENT_QUOTES, 'UTF-8');
        return trim(preg_replace('/\n{3,}/', "\n\n", preg_replace('/[ \t]*\n[ \t]*/', "\n", $text)));
    }
}

if (!function_exists('mail_send_phpmailer')) {
    /**
     * Send through PHPMailer, over SMTP or through PHP's mail function.
     *
     * @return bool
     */
    function mail_send_phpmailer($method, array $config, array $recipients, $subject, $html)
    {
        if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            $autoload = dirname(__DIR__) . '/vendor/autoload.php';
            if (is_file($autoload)) {
                require_once $autoload;
            }
        }
        if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            error_log('CommentsPress mail: PHPMailer is missing, run composer install.');
            return false;
        }
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->CharSet = 'UTF-8';
            if ($method === 'smtp') {
                $encryption = strtolower(isset($config['Encryption']) ? $config['Encryption'] : 'tls');
                $mail->isSMTP();
                $mail->Host = isset($config['Host']) ? $config['Host'] : '';
                $mail->Port = !empty($config['Port']) ? (int) $config['Port'] : 587;
                $mail->Timeout = 15;
                if ($encryption === 'ssl' || $encryption === 'tls') {
                    $mail->SMTPSecure = $encryption;
                } else {
                    $mail->SMTPSecure = '';
                    $mail->SMTPAutoTLS = false;
                }
                if (!empty($config['Username'])) {
                    $mail->SMTPAuth = true;
                    $mail->Username = $config['Username'];
                    $mail->Password = isset($config['Password']) ? $config['Password'] : '';
                }
            } else {
                $mail->isMail();
            }
            $mail->setFrom($config['From']);
            if (!empty($config['Reply-To'])) {
                $mail->addReplyTo($config['Reply-To']);
            }
            foreach ($recipients as $address) {
                $mail->addAddress($address);
            }
            $mail->isHTML(true);
            $mail->Subject = (string) $subject;
            $mail->Body = (string) $html;
            $mail->AltBody = mail_plain_text($html);
            return $mail->send();
        } catch (\Throwable $e) {
            error_log('CommentsPress mail: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('mail_send')) {
    /**
     * Send one message with an explicit method and config.
     *
     * @param string $method one of mail_method()'s values
     * @param array  $config getMailConfig()'s shape
     * @param string $to     comma separated recipients
     * @return bool false when mail is disabled, nobody valid is addressed, or sending failed
     */
    function mail_send($method, array $config, $subject, $to, $html)
    {
        $method = mail_method($method);
        $recipients = mail_recipients($to);
        if ($method === 'disabled' || empty($recipients)) {
            return false;
        }
        if (empty($config['From'])) {
            $config['From'] = 'noreply@example.com';
        }
        if ($method === 'sendgrid') {
            return mail_send_sendgrid($config, $recipients, $subject, $html);
        }
        return mail_send_phpmailer($method, $config, $recipients, $subject, $html);
    }
}

if (!function_exists('sendEmail')) {
    /**
     * @param string $subject
     * @param string $to  comma separated recipients
     * @param string $msg HTML body
     * @return bool
     */
    function sendEmail($subject, $to, $msg)
    {
        $method = defined('MAILMETHOD') ? MAILMETHOD : 'disabled';
        $config = function_exists('getMailConfig') ? getMailConfig() : array();
        return mail_send($method, $config, $subject, $to, $msg);
    }
}
