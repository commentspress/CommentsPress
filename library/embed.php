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
     * script/behavior. We keep it conservative: no < (> is a child selector), no
     * javascript:/expression()/@import/behaviors, no CSS comments hiding those.
     * Repeats until nothing changes, because removing one match can join the text
     * around it into another (@im@importport).
     */
    function embed_sanitize_custom_css($css)
    {
        $css = (string) $css;
        do {
            $before = $css;
            $css = preg_replace('#/\*.*?\*/#s', '', $css);
            $css = str_replace('<', '', $css);
            $css = str_ireplace('@import', '', $css);
            $css = preg_replace(array('/javascript\s*:/i', '/expression\s*\(/i', '/behaviou?r\s*:/i'), '', $css);
        } while ($css !== $before);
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
     * What the site chose comes after the CSS for all sites, so it wins.
     *
     * @param array  $theme
     * @param string $global CSS for all sites
     * @return string
     */
    function embed_build_css(array $theme, $global = '')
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
            . '.cp-input{max-width:100%;font-family:var(--cp-font);border:1px solid var(--cp-border);border-radius:var(--cp-radius);padding:8px;box-sizing:border-box;}'
            . 'textarea.cp-input{width:100%;}';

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
        $global = embed_sanitize_custom_css($global);
        if ($global !== '') {
            $own = '';
            foreach (array('colorBg' => 'bg', 'colorText' => 'text', 'colorAccent' => 'accent') as $token => $name) {
                if ($t[$token] !== embed_default_theme()[$token]) {
                    $own .= '--cp-' . $name . ':' . $v($t[$token]) . ';';
                }
            }
            $base .= "\n/* all sites */\n" . $global . "\n" . ($own !== '' ? ':root{' . $own . '}' : '');
        }
        return $vars . $base . $dark . ($custom !== '' ? "\n/* custom */\n" . $custom : '');
    }
}

if (!function_exists('embed_client_css')) {
    /** All the CSS of one site's comments and chat. */
    function embed_client_css($client)
    {
        $row = getConfigData('customCss');
        return embed_build_css(embed_theme_from_client($client), $row ? $row['data'] : '');
    }
}

if (!function_exists('embed_page_css')) {
    /**
     * The stylesheet a website gives its own comments, or ''. A page's CSS does
     * not reach into the frame, so data-css names a file to load there. It has
     * to come from the website the frame is on, and that has to be allowed.
     *
     * @param string      $url      absolute address
     * @param string      $referrer address of the page around the frame
     * @param array|false $client
     * @param string      $global
     * @return string
     */
    function embed_page_css($url, $referrer, $client, $global = '*')
    {
        $origin = function ($address) {
            return preg_match('#^https?://[a-z0-9.-]+(:\d+)?(?=/|$)#i', (string) $address, $found) ? strtolower($found[0]) : '';
        };
        $from = $origin($url);
        return $from !== '' && $from === $origin($referrer) && embed_origin_allowed($client, $from, $global) ? $url : '';
    }
}

if (!function_exists('embed_stylesheets')) {
    /** The link tags of a widget page. The mark in the address makes a changed style show at once. */
    function embed_stylesheets($client, $slug)
    {
        $files = array(cp_url('embed/theme.css.php?client=') . urlencode($slug) . '&v=' . substr(md5(embed_client_css($client)), 0, 8));
        $own = embed_page_css(
            isset($_GET['css']) && is_string($_GET['css']) ? $_GET['css'] : '',
            isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
            $client,
            allowedWebsites()
        );
        if ($own !== '') {
            $files[] = $own;
        }
        foreach ($files as $file) {
            echo '<link rel="stylesheet" href="' . htmlspecialchars($file, ENT_QUOTES) . '">' . "\n";
        }
    }
}

if (!function_exists('embed_allowed_origins')) {
    /**
     * The websites that may use a client: array('*') for any, or a list, which
     * is empty when the client and the global setting have none in common. The
     * global setting is a limit for every client, also for one that allows any.
     *
     * @param array|false $client
     * @param string      $global '*' or addresses separated by commas
     * @return string[]
     */
    function embed_allowed_origins($client, $global = '*')
    {
        $split = function ($origins) {
            $list = array_values(array_filter(array_map('trim', explode(',', (string) $origins)), 'strlen'));
            return !$list || in_array('*', $list, true) ? array('*') : $list;
        };
        $own = $split(is_array($client) && isset($client['allowedOrigins']) ? $client['allowedOrigins'] : '*');
        $all = $split($global);
        if ($all === array('*')) {
            return $own;
        }
        return $own === array('*') ? $all : array_values(array_intersect($own, $all));
    }
}

if (!function_exists('embed_frame_ancestors')) {
    /**
     * The CSP `frame-ancestors` value for a client: "*" when any website may
     * frame the widget, otherwise this install itself and the allowed ones.
     *
     * @param array|false $client
     * @param string      $global
     * @return string
     */
    function embed_frame_ancestors($client, $global = '*')
    {
        $list = embed_allowed_origins($client, $global);
        return $list === array('*') ? '*' : implode(' ', array_merge(array("'self'"), $list));
    }
}

if (!function_exists('embed_send_frame_headers')) {
    /** Emit the frame-ancestors CSP header for a client's widget (no-op if sent). */
    function embed_send_frame_headers($client)
    {
        if (headers_sent()) {
            return;
        }
        header('Content-Security-Policy: frame-ancestors ' . embed_frame_ancestors($client, allowedWebsites()));
    }
}

if (!function_exists('embed_origin_allowed')) {
    /**
     * Whether $origin is permitted to frame/consume a client's widget: any when
     * the list is '*', otherwise an exact match.
     *
     * @param array|false $client
     * @param string      $origin
     * @param string      $global
     * @return bool
     */
    function embed_origin_allowed($client, $origin, $global = '*')
    {
        $list = embed_allowed_origins($client, $global);
        return $list === array('*') || ($origin !== '' && in_array($origin, $list, true));
    }
}
