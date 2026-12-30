<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../library/paths.php';

/** Escape a value for HTML text or an attribute. */
function cp_e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES);
}

/** A stored timestamp as people read it, e.g. "29 Dec 2026, 16:05". */
function cp_date($value)
{
    $time = strtotime((string) $value);
    return $time ? date('j M Y, H:i', $time) : '';
}

/**
 * One labelled input.
 *
 * @param array $o type, hint, id, and any other attribute (true prints it bare)
 */
function cp_field($name, $label, $value = '', array $o = array())
{
    $id = isset($o['id']) ? $o['id'] : 'f-' . $name;
    $hint = isset($o['hint']) ? $o['hint'] : '';
    $attributes = array('type' => isset($o['type']) ? $o['type'] : 'text') + array_diff_key($o, array('hint' => 1, 'id' => 1));
    echo '<div class="form-block"><label for="' . cp_e($id) . '">' . cp_e($label) . '</label>'
        . '<input id="' . cp_e($id) . '" name="' . cp_e($name) . '" value="' . cp_e($value) . '"';
    foreach ($attributes as $attribute => $setting) {
        echo $setting === true ? ' ' . $attribute : ' ' . $attribute . '="' . cp_e($setting) . '"';
    }
    echo $hint !== '' ? ' aria-describedby="' . cp_e($id) . '-hint">' . '<p class="hint" id="' . cp_e($id) . '-hint">' . cp_e($hint) . '</p>' : '>';
    echo '</div>';
}

/** A credential: never printed back, and left alone when saved empty. */
function cp_secret_field($name, $label, $stored, array $o = array())
{
    cp_field($name, $label, '', $o + array(
        'type' => 'password',
        'autocomplete' => 'new-password',
        'placeholder' => (string) $stored !== '' ? 'Saved. Leave empty to keep it.' : 'Not set',
    ));
}

/** A checkbox with its label. */
function cp_check($name, $label, $checked)
{
    echo '<label class="cp-check"><input type="checkbox" name="' . cp_e($name) . '" value="1"' . ($checked ? ' checked' : '') . '> ' . cp_e($label) . '</label>';
}

/** A select from value => label. */
function cp_select($name, $label, array $options, $current, $id = '')
{
    $id = $id !== '' ? $id : 'f-' . $name;
    echo '<div class="form-block"><label for="' . cp_e($id) . '">' . cp_e($label) . '</label><select id="' . cp_e($id) . '" name="' . cp_e($name) . '">';
    foreach ($options as $value => $text) {
        echo '<option value="' . cp_e($value) . '"' . ((string) $value === (string) $current ? ' selected' : '') . '>' . cp_e($text) . '</option>';
    }
    echo '</select></div>';
}

/** The result of the last action, once. The stored text is HTML its author escaped. */
function cp_message()
{
    if (!empty($_SESSION['message'])) {
        echo '<div class="message" role="status">' . $_SESSION['message'] . '</div>';
    }
    unset($_SESSION['message']);
}

/**
 * Everything above a page's own content.
 *
 * @param string $title  heading and tab title
 * @param string $active the admin action to mark in the navigation
 * @param bool   $narrow a single form
 */
function page_start($title, $active = '', $narrow = false)
{
    $titleValue = $title === 'CommentsPress' ? $title : $title . ' - CommentsPress';
    echo '<!DOCTYPE html><html lang="en">';
    include __DIR__ . '/head.php';
    echo '<body>';
    include __DIR__ . '/header.php';
    echo '<main' . ($narrow ? ' class="narrow"' : '') . '><div class="wrap">';
    cp_message();
    echo '<h1>' . cp_e($title) . '</h1>';
}

/** Everything below it. */
function page_end()
{
    echo '</div></main>';
    include __DIR__ . '/footer.php';
    echo '</body></html>';
}
