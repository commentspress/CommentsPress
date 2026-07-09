<?php
/**
 * Embeddable-widget theming helpers.
 *
 * A client's theme lives in its settings JSON (keys under `theme_*` plus a raw
 * `customCss`). These helpers merge a client's theme over the defaults and
 * render it as CSS custom properties, and provide the framing-origin check used
 * to set frame-ancestors / X-Frame-Options for the iframe page.
 *
 * The CSS builder and sanitizer are pure and unit-testable. PHP 7.4 compatible.
 */

if (!function_exists('embed_default_theme')) {
    /** @return array<string,string> default theme tokens */
    function embed_default_theme()
    {
        return array(
            'colorBg'      => '#ffffff',
            'colorText'    => '#1a1a1a',
            'colorAccent'  => '#2563eb',
            'colorMuted'   => '#6b7280',
            'colorBorder'  => '#e5e7eb',
            'fontFamily'   => 'system-ui, -apple-system, Segoe UI, Roboto, sans-serif',
            'radius'       => '8px',
            'avatarShape'  => 'circle', // circle | square
            'mode'         => 'light',  // light | dark | auto
            'customCss'    => '',
        );
    }
}

if (!function_exists('embed_theme_from_client')) {
    /**
     * Merge a client's stored theme settings over the defaults. Client settings
     * use `theme_<token>` keys (e.g. theme_colorAccent) plus `customCss`.
     *
     * @param array|false $client resolved client row (or false)
     * @return array
     */
    function embed_theme_from_client($client)
    {
        $theme = embed_default_theme();
        $settings = function_exists('clientDecodeSettings') ? clientDecodeSettings($client) : array();
        foreach ($theme as $token => $default) {
            $key = 'theme_' . $token;
            if (isset($settings[$key]) && $settings[$key] !== '') {
                $theme[$token] = $settings[$key];
            }
        }
        if (isset($settings['customCss'])) {
            $theme['customCss'] = $settings['customCss'];
        }
        return $theme;
    }
}

if (!function_exists('embed_sanitize_custom_css')) {
    /**
     * Neutralize anything that could break out of a <style> element or inject
     * script/behavior. We keep it conservative: no angle brackets, no
     * javascript:/expression()/@import/behaviors, no CSS comments hiding those.
     */
    function embed_sanitize_custom_css($css)
    {
        $css = (string) $css;
        // Strip CSS comments first so hidden payloads can't sneak through.
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        // Remove any angle brackets (prevents </style>, <script>, etc.).
        $css = str_replace(array('<', '>'), '', $css);
        // Kill dangerous constructs (case-insensitive).
        $css = preg_replace('/javascript\s*:/i', '', $css);
        $css = preg_replace('/expression\s*\(/i', '', $css);
        $css = preg_replace('/@import/i', '', $css);
        $css = preg_replace('/behaviou?r\s*:/i', '', $css); // paranoia; legacy IE behavior
        return trim($css);
    }
}

if (!function_exists('embed_css_safe_value')) {
    /**
     * Sanitize a single token value used inside a CSS declaration: no braces,
     * semicolons, angle brackets, or url()/expression()/javascript:.
     */
    function embed_css_safe_value($value)
    {
        $value = (string) $value;
        $value = str_replace(array('<', '>', '{', '}', ';'), '', $value);
        $value = preg_replace('/javascript\s*:/i', '', $value);
        $value = preg_replace('/expression\s*\(/i', '', $value);
        $value = preg_replace('/url\s*\(/i', '', $value);
        return trim($value);
    }
}

if (!function_exists('embed_build_css')) {
    /**
     * Render a theme array into CSS: custom properties on :root, an avatar-shape
     * rule, an optional dark-mode block, and the sanitized custom CSS appended.
     *
     * @param array $theme
     * @return string
     */
    function embed_build_css(array $theme)
    {
        $t = array_merge(embed_default_theme(), $theme);
        $v = 'embed_css_safe_value';

        $vars = ':root{'
            . '--cp-bg:' . $v($t['colorBg']) . ';'
            . '--cp-text:' . $v($t['colorText']) . ';'
            . '--cp-accent:' . $v($t['colorAccent']) . ';'
            . '--cp-muted:' . $v($t['colorMuted']) . ';'
            . '--cp-border:' . $v($t['colorBorder']) . ';'
            . '--cp-font:' . $v($t['fontFamily']) . ';'
            . '--cp-radius:' . $v($t['radius']) . ';'
            . '}';

        $avatarRadius = ($t['avatarShape'] === 'square') ? 'var(--cp-radius)' : '50%';
        $base = 'body{background:var(--cp-bg);color:var(--cp-text);font-family:var(--cp-font);margin:0;padding:12px;}'
            . '.cp-avatar{border-radius:' . $avatarRadius . ';}'
            . '.cp-btn{background:var(--cp-accent);color:#fff;border:0;border-radius:var(--cp-radius);padding:8px 12px;cursor:pointer;}'
            . '.cp-comment{border-bottom:1px solid var(--cp-border);padding:8px 0;}'
            . '.cp-muted{color:var(--cp-muted);font-size:.85em;}'
            . '.cp-children{margin-left:20px;border-left:2px solid var(--cp-border);padding-left:12px;}'
            . 'textarea.cp-input{width:100%;font-family:var(--cp-font);border:1px solid var(--cp-border);border-radius:var(--cp-radius);padding:8px;box-sizing:border-box;}';

        $dark = '';
        if ($t['mode'] === 'dark' || $t['mode'] === 'auto') {
            $darkVars = 'background:#0f1115;color:#e6e6e6;';
            $rule = 'body{' . $darkVars . '}.cp-comment{border-color:#2a2f3a;}.cp-children{border-color:#2a2f3a;}';
            if ($t['mode'] === 'dark') {
                $dark = $rule;
            } else { // auto -> only when the viewer prefers dark
                $dark = '@media (prefers-color-scheme: dark){' . $rule . '}';
            }
        }

        $custom = embed_sanitize_custom_css($t['customCss']);
        return $vars . $base . $dark . ($custom !== '' ? "\n/* custom */\n" . $custom : '');
    }
}

if (!function_exists('embed_frame_ancestors')) {
    /**
     * The CSP `frame-ancestors` value for a client: the space-separated list of
     * its allowed origins, or "*" when it allows any (or is unknown/legacy).
     * This restricts which sites may frame the widget.
     *
     * @param array|false $client
     * @return string
     */
    function embed_frame_ancestors($client)
    {
        if (!is_array($client) || !isset($client['allowedOrigins'])) {
            return '*';
        }
        $list = array();
        foreach (explode(',', (string) $client['allowedOrigins']) as $o) {
            $o = trim($o);
            if ($o !== '') {
                $list[] = $o;
            }
        }
        if (empty($list) || in_array('*', $list, true)) {
            return '*';
        }
        return implode(' ', $list);
    }
}

if (!function_exists('embed_send_frame_headers')) {
    /** Emit the frame-ancestors CSP header for a client's widget (no-op if sent). */
    function embed_send_frame_headers($client)
    {
        if (headers_sent()) {
            return;
        }
        header('Content-Security-Policy: frame-ancestors ' . embed_frame_ancestors($client));
    }
}

if (!function_exists('embed_origin_allowed')) {
    /**
     * Whether $origin is permitted to frame/consume a client's widget. '*' in
     * the client's allowedOrigins permits any; otherwise an exact match.
     *
     * @param array|false $client
     * @param string      $origin
     * @return bool
     */
    function embed_origin_allowed($client, $origin)
    {
        if (!is_array($client) || !isset($client['allowedOrigins'])) {
            return true; // unscoped/legacy: don't block
        }
        $list = array_map('trim', explode(',', (string) $client['allowedOrigins']));
        if (in_array('*', $list, true)) {
            return true;
        }
        return $origin !== '' && in_array($origin, $list, true);
    }
}
