<?php
/**
 * The texts of the emails and what goes around them, as an admin can change
 * them under Settings, Emails. Only what was changed is stored.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

/**
 * The emails by id: where they are used, the original text, the values that can
 * go into it with an example of each, and the one it cannot do without.
 */
function email_templates()
{
    $person = array('name' => 'Pat', 'site' => 'https://comments.example.com', 'link' => 'https://comments.example.com/accounts/?action=example');
    return array(
        'confirm' => array(
            'label' => 'Confirm an email address',
            'subject' => 'Confirm your email address',
            'body' => "Hello {name},\n\nSomeone made an account with this address on {site}. If it was you, open this link within a day and confirm it:\n\n{link}\n\nIf it was not you, ignore this email.",
            'values' => $person,
            'needs' => 'link',
        ),
        'reset' => array(
            'label' => 'Reset a password',
            'subject' => 'Reset your password',
            'body' => "Hello {name},\n\nSomeone asked to reset your password on {site}. To choose a new one, open this link within an hour:\n\n{link}\n\nIf it was not you, ignore this email. Your password stays the same.",
            'values' => $person,
            'needs' => 'link',
        ),
        'pending' => array(
            'label' => 'A comment waits for review, to moderators',
            'subject' => 'CommentsPress: a comment needs moderation',
            'body' => "A new comment on \"{page}\" is waiting for review. {reason}",
            'values' => array('page' => 'my-first-post', 'reason' => 'It looks like spam.'),
            'needs' => '',
        ),
        'flagged' => array(
            'label' => 'A comment was reported, to moderators',
            'subject' => 'CommentsPress: a comment was reported',
            'body' => 'A reader reported a comment as {reason}. It is under Flagged in the admin pages.',
            'values' => array('reason' => 'spam'),
            'needs' => '',
        ),
        'contact' => array(
            'label' => 'A message from the contact form, to you',
            'subject' => '[Contact] {subject}',
            'body' => "{message}\n\nFrom: {from}",
            'values' => array('subject' => 'A question', 'message' => "Hello,\ndo you ship to Norway?", 'from' => 'pat@example.com'),
            'needs' => 'message',
        ),
        'reply' => array(
            'label' => 'Your reply to a contact message',
            'subject' => 'Re: {subject}',
            'body' => '{message}',
            'values' => array('subject' => 'A question', 'message' => "Hello Pat,\nyes, we do."),
            'needs' => 'message',
        ),
    );
}

/** What goes around every email, and its CSS. */
function email_look_defaults()
{
    return array(
        'layout' => "<div class=\"mail\">\n{content}\n</div>",
        'css' => ".mail { max-width: 600px; font: 16px/1.5 Arial, Helvetica, sans-serif; color: #222222; }\n.mail a { color: #b91c1c; word-break: break-all; }",
    );
}

/** What is stored under a name, or the original. */
function email_text($name, $original)
{
    $row = getConfigData('email_' . $name);
    return $row && trim((string) $row['data']) !== '' ? $row['data'] : $original;
}

/** Keep a text, or nothing when it is the original, so that a later version can improve it. */
function email_text_save($name, $text, $original)
{
    $text = trim(str_replace("\r\n", "\n", (string) $text));
    setConfigValue('email_' . $name, $text === $original ? '' : $text);
}

/** Why a text cannot be saved, or ''. */
function email_template_problem($id, $subject, $body)
{
    $template = email_templates()[$id];
    preg_match_all('/\{([a-z]+)\}/', $subject . ' ' . $body, $used);
    $unknown = array_diff($used[1], array_keys($template['values']));
    if ($unknown) {
        return 'There is no {' . reset($unknown) . '} in this email.';
    }
    if ($template['needs'] !== '' && trim($body) !== '' && strpos($body, '{' . $template['needs'] . '}') === false) {
        return 'The text needs {' . $template['needs'] . '}, or the email is of no use.';
    }
    return '';
}

/**
 * The subject and HTML of an email.
 *
 * @param array $values what goes into the text, not escaped
 * @param array $texts  subject, body, layout or css to use instead of the stored ones
 * @return array{subject:string,html:string}
 */
function email_render($id, array $values, array $texts = array())
{
    $template = email_templates()[$id];
    $look = email_look_defaults();
    $texts += array(
        'subject' => email_text($id . '_subject', $template['subject']),
        'body' => email_text($id . '_body', $template['body']),
        'layout' => email_text('layout', $look['layout']),
        'css' => email_text('css', $look['css']),
    );
    $plain = $texts['body'] === strip_tags($texts['body']);
    $inSubject = $inBody = array();
    foreach ($values as $name => $value) {
        $inSubject['{' . $name . '}'] = (string) $value;
        $safe = htmlspecialchars((string) $value, ENT_QUOTES);
        $inBody['{' . $name . '}'] = $plain && $name === 'link' ? '<a href="' . $safe . '">' . $safe . '</a>' : nl2br($safe);
    }
    $body = $texts['body'];
    if ($plain) {
        $paragraphs = preg_split('/\n\s*\n/', trim(str_replace("\r\n", "\n", htmlspecialchars($body, ENT_QUOTES, 'UTF-8', false))));
        $body = '<p>' . implode("</p>\n<p>", array_map('nl2br', $paragraphs)) . '</p>';
    }
    // One pass each, so a name such as {link} stays what it is.
    $content = strtr($body, $inBody);
    return array(
        'subject' => trim(preg_replace('/\s+/', ' ', strtr($texts['subject'], $inSubject))),
        'html' => "<!DOCTYPE html>\n<html><head><meta charset=\"utf-8\"><style>\n" . str_ireplace('</style', '', $texts['css']) . "\n</style></head><body>\n"
            . strtr($texts['layout'], array('{content}' => $content)) . "\n</body></html>",
    );
}

/** Send one of the emails. False when it could not be sent. */
function email_send($id, $to, array $values)
{
    $mail = email_render($id, $values);
    return (bool) sendEmail($mail['subject'], $to, $mail['html']);
}
