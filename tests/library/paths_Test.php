<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/paths.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';

use PHPUnit\Framework\TestCase;

/**
 * The app finds its own folder, and nothing in it links to the domain root.
 */
class paths_Test extends TestCase
{
    use AssertMultipleTrait;

    public function testBaseIsWhatComesBeforeTheScript()
    {
        $cases = array(
            array('/home/me/public_html', '/home/me/public_html/index.php', '/index.php', '/'),
            array('/home/me/public_html', '/home/me/public_html/cp-manage/index.php', '/cp-manage/index.php', '/'),
            array('/home/me/public_html/comments', '/home/me/public_html/comments/index.php', '/comments/index.php', '/comments/'),
            // the folder has the same name as one of the app's own
            array('/srv/comments', '/srv/comments/comments/index.php', '/comments/comments/index.php', '/comments/'),
            array('/srv/a/b', '/srv/a/b/api/index.php', '/a/b/api/index.php', '/a/b/'),
            array('C:\\www\\cp', 'C:\\www\\cp\\accounts\\index.php', '/cp/accounts/index.php', '/cp/'),
            array('/srv/my site', '/srv/my site/index.php', '/my site/"x/index.php', '/my%20site/%22x/'),
            // cannot be told: a script outside the app, or no URL
            array('/srv/app', '/usr/bin/phpunit', 'phpunit', '/'),
            array('/srv/app', '/srv/application/index.php', '/index.php', '/'),
            array('/srv/app', '/srv/app/index.php', '', '/'),
        );
        foreach ($cases as $c) {
            $this->assertSame($c[3], cp_base_from($c[0], $c[1], $c[2]), $c[1] . ' as ' . $c[2]);
        }
    }

    public function testUrlJoinsWithoutDoublingTheSlash()
    {
        $this->assertMultiple(
            fn () => $this->assertSame(cp_base() . 'accounts/?action=login', cp_url('accounts/?action=login')),
            fn () => $this->assertSame(cp_url('cp-manage/'), cp_url('/cp-manage/')),
            fn () => $this->assertSame(cp_base(), cp_url())
        );
    }

    /** A link that starts with "/" leaves the app when it is installed in a folder. */
    public function testNoPageLinksToTheDomainRoot()
    {
        $root = dirname(__DIR__, 2);
        $found = array();
        foreach (array('.', 'accounts', 'admin', 'comments', 'common', 'conversations', 'docs', 'embed', 'form', 'install', 'users', 'view') as $dir) {
            foreach (glob($root . '/' . $dir . '/*.php') as $file) {
                // without comments, which still mention a few old addresses
                foreach (explode("\n", php_strip_whitespace($file)) as $line) {
                    if (preg_match('#\b(?:href|src|action)=["\']/(?!/)|location: /|url: ["\']/|[=:] ?["\']/api#i', $line)) {
                        $found[] = basename($dir) . '/' . basename($file) . ': ' . trim($line);
                    }
                }
            }
        }
        $this->assertSame(array(), $found);
    }
}
