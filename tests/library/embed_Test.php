<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../config/connections.php';
require_once __DIR__ . '/../../library/functions.php';
require_once __DIR__ . '/../../model/configuration-model.php';
require_once __DIR__ . '/../../model/clients-model.php';
require_once __DIR__ . '/../../library/embed.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * Tests the pure embed-theming logic: default/merged theme, CSS generation,
 * custom-CSS sanitization (XSS), value sanitization, and frame-origin checks.
 */
class embed_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testDefaultThemeHasCoreTokens()
    {
        $t = embed_default_theme();
        $this->assertMultiple(
            fn () => $this->assertArrayHasKey('colorAccent', $t),
            fn () => $this->assertArrayHasKey('mode', $t),
            fn () => $this->assertSame('light', $t['mode'])
        );
    }

    public function testThemeFromClientMergesSettings()
    {
        $client = array('settings' => json_encode(array('theme_colorAccent' => '#ff0000', 'theme_mode' => 'dark', 'customCss' => '.x{color:red}')));
        $t = embed_theme_from_client($client);
        $this->assertMultiple(
            fn () => $this->assertSame('#ff0000', $t['colorAccent']),
            fn () => $this->assertSame('dark', $t['mode']),
            fn () => $this->assertSame('.x{color:red}', $t['customCss']),
            // untouched tokens keep defaults
            fn () => $this->assertSame(embed_default_theme()['colorText'], $t['colorText'])
        );
    }

    public function testBuildCssEmitsCustomPropertiesAndAccent()
    {
        $css = embed_build_css(array('colorAccent' => '#123456'));
        $this->assertMultiple(
            fn () => $this->assertStringContainsString(':root{', $css),
            fn () => $this->assertStringContainsString('--cp-accent:#123456', $css),
            fn () => $this->assertStringContainsString('.cp-btn{', $css)
        );
    }

    public function testDarkModeEmitsDarkRule()
    {
        $css = embed_build_css(array('mode' => 'dark'));
        $this->assertMultiple(
            fn () => $this->assertStringContainsString('#0f1115', $css),
            fn () => $this->assertStringNotContainsString('@media', $css)
        );
    }

    public function testAutoModeUsesMediaQuery()
    {
        $css = embed_build_css(array('mode' => 'auto'));
        $this->assertStringContainsString('@media (prefers-color-scheme: dark)', $css);
    }

    public function testAvatarSquareUsesRadiusVar()
    {
        $css = embed_build_css(array('avatarShape' => 'square'));
        $this->assertStringContainsString('.cp-avatar{border-radius:var(--cp-radius);}', $css);
    }

    public function testCustomCssStrippedOfAngleBracketsAndScript()
    {
        $evil = '</style><script>alert(1)</script> .ok{color:green}';
        $out = embed_sanitize_custom_css($evil);
        // Removing < is the key defense: nothing can break out of
        // the <style> element or form a <script> tag. Residual inert text is fine.
        $this->assertMultiple(
            fn () => $this->assertStringNotContainsString('<', $out),
            fn () => $this->assertStringContainsString('.ok{color:green}', $out)
        );
    }

    public function testCustomCssNeutralizesDangerousConstructs()
    {
        $out = embed_sanitize_custom_css('a{background:url(javascript:alert(1))} b{x:expression(1)} @import "x";');
        $this->assertMultiple(
            fn () => $this->assertStringNotContainsString('javascript:', $out),
            fn () => $this->assertStringNotContainsString('expression(', $out),
            fn () => $this->assertStringNotContainsString('@import', $out)
        );
    }

    public function testCustomCssNestedConstructsDoNotReappear()
    {
        $nested = array('@im@importport "x";', 'a{background:url(javajavascript:script:alert(1))}', 'b{x:expresexpression(sion(1)}', '@im<port "x";');
        foreach ($nested as $css) {
            $this->assertDoesNotMatchRegularExpression('/@import|javascript:|expression\(/i', embed_sanitize_custom_css($css), $css);
        }
    }

    public function testCustomCssHiddenInCommentsRemoved()
    {
        $out = embed_sanitize_custom_css('/* </style> */ .a{color:red}');
        $this->assertMultiple(
            fn () => $this->assertStringNotContainsString('<', $out),
            fn () => $this->assertStringContainsString('.a{color:red}', $out)
        );
    }

    public function testBuildCssAppendsSanitizedCustom()
    {
        $css = embed_build_css(array('customCss' => '</style>.hax{}'));
        $this->assertMultiple(
            fn () => $this->assertStringNotContainsString('</style>', $css),
            fn () => $this->assertStringContainsString('.hax{}', $css)
        );
    }

    public function testChildSelectorsStayWhole()
    {
        $this->assertSame('.cp-comment > div{color:red}', embed_sanitize_custom_css('.cp-comment > div{color:red}'));
    }

    public function testOneSiteWinsOverTheCssForAll()
    {
        $css = embed_build_css(array('colorAccent' => '#123456', 'customCss' => '.own{}'), ':root{--cp-accent:red}</style>');
        $this->assertMultiple(
            fn () => $this->assertStringNotContainsString('<', $css),
            fn () => $this->assertGreaterThan(strpos($css, '--cp-accent:red'), strrpos($css, '--cp-accent:#123456')),
            fn () => $this->assertGreaterThan(strpos($css, '--cp-accent:red'), strpos($css, '.own{}')),
            fn () => $this->assertSame(1, substr_count(embed_build_css(array(), '.x{}'), '--cp-accent:'), 'a site that chose nothing does not undo it')
        );
    }

    public function testAWebsiteCanOnlyStyleItsOwnFrame()
    {
        $any = array('allowedOrigins' => '*');
        $css = 'https://a.com/comments.css';
        $this->assertMultiple(
            fn () => $this->assertSame($css, embed_page_css($css, 'https://a.com/', $any)),
            fn () => $this->assertSame($css, embed_page_css($css, 'https://A.com', $any)),
            fn () => $this->assertSame('', embed_page_css($css, 'https://evil.com/', $any)),
            fn () => $this->assertSame('', embed_page_css($css, '', $any)),
            fn () => $this->assertSame('', embed_page_css($css, 'https://a.com/', $any, 'https://b.com')),
            fn () => $this->assertSame('', embed_page_css('javascript:alert(1)', 'https://a.com/', $any)),
            fn () => $this->assertSame('', embed_page_css('https://a.com@evil.com/x.css', 'https://a.com/', $any)),
            fn () => $this->assertSame('', embed_page_css('https://a.com.evil.com/x.css', 'https://a.com/', $any))
        );
    }

    public function testCssSafeValueStripsBracesAndSemicolons()
    {
        $this->assertMultiple(
            fn () => $this->assertSame('red', embed_css_safe_value('red;}')),
            fn () => $this->assertSame('16px', embed_css_safe_value('16px'))
        );
    }

    public function testOriginAllowedWildcard()
    {
        $this->assertTrue(embed_origin_allowed(array('allowedOrigins' => '*'), 'https://anything.com'));
    }

    public function testOriginAllowedExactMatchOnly()
    {
        $client = array('allowedOrigins' => 'https://a.com, https://b.com');
        $this->assertMultiple(
            fn () => $this->assertTrue(embed_origin_allowed($client, 'https://b.com')),
            fn () => $this->assertFalse(embed_origin_allowed($client, 'https://evil.com')),
            fn () => $this->assertFalse(embed_origin_allowed($client, ''))
        );
    }

    public function testOriginAllowedLegacyClientPasses()
    {
        $this->assertTrue(embed_origin_allowed(false, 'https://x.com'));
    }

    public function testFrameAncestorsWildcard()
    {
        $this->assertMultiple(
            fn () => $this->assertSame('*', embed_frame_ancestors(array('allowedOrigins' => '*'))),
            fn () => $this->assertSame('*', embed_frame_ancestors(false)), // legacy/unknown
            fn () => $this->assertSame('*', embed_frame_ancestors(array('allowedOrigins' => '')))
        );
    }

    public function testFrameAncestorsExplicitOrigins()
    {
        $this->assertSame(
            "'self' https://a.com https://b.com",
            embed_frame_ancestors(array('allowedOrigins' => 'https://a.com, https://b.com'))
        );
    }

    public function testFrameAncestorsWildcardWinsIfListed()
    {
        $this->assertSame('*', embed_frame_ancestors(array('allowedOrigins' => 'https://a.com, *')));
    }

    public function testGlobalListLimitsEverySite()
    {
        $any = array('allowedOrigins' => '*');
        $own = array('allowedOrigins' => 'https://a.com, https://b.com');
        $this->assertMultiple(
            fn () => $this->assertSame(array('https://b.com', 'https://c.com'), embed_allowed_origins($any, 'https://b.com, https://c.com')),
            fn () => $this->assertSame(array('https://b.com'), embed_allowed_origins($own, 'https://b.com, https://c.com')),
            fn () => $this->assertSame(array('https://a.com', 'https://b.com'), embed_allowed_origins($own, '*')),
            fn () => $this->assertSame(array('https://c.com'), embed_allowed_origins(false, 'https://c.com'))
        );
    }

    public function testNothingInCommonAllowsOnlyTheInstallItself()
    {
        $own = array('allowedOrigins' => 'https://a.com');
        $this->assertMultiple(
            fn () => $this->assertSame("'self'", embed_frame_ancestors($own, 'https://c.com')),
            fn () => $this->assertFalse(embed_origin_allowed($own, 'https://a.com', 'https://c.com')),
            fn () => $this->assertFalse(embed_origin_allowed($own, 'https://c.com', 'https://c.com'))
        );
    }
}
