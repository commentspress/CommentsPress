<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../../library/package.php';

use PHPUnit\Framework\TestCase;

/**
 * Release packaging exclusion rules — the guarantee that dev/local files never
 * ship and that runtime files (incl. vendored deps) do.
 */
class package_Test extends TestCase
{
    public function testExcludesDevAndLocalPaths()
    {
        foreach (array(
            'tests/library/foo_Test.php',
            '.git/config',
            '.github/workflows/ci.yml',
            '.gitlab-ci.yml',
            '.gitignore',
            'archive/ChangeLog.md',
            'phpunit.xml',
            'psalm.xml',
            'composer.lock',
            'config/connections.php',
            'config/db.php',
            'config/env.php',
            'commentspress-v1.0.0.zip',
            '.claude/settings.local.json',
            '.vscode/settings.json',
            'vendor/autoload.php',
            'vendor/phpunit/phpunit/phpunit',
            'library/mailFunctions.php',
            'library/package.php',
            'bin/package.php',
            'config/connections-ci.php',
            'assets/logoRaw.afdesign',
            'mail/testSmtp.php',
            'rest/users.rest',
            'softaculous.json',
        ) as $rel) {
            $this->assertTrue(package_should_exclude($rel), "should exclude $rel");
        }
    }

    public function testIncludesRuntimeFiles()
    {
        foreach (array(
            'index.php',
            'library/db.php',
            'library/migrator.php',
            'migrations/0001_init.php',
            'sql/schema/sqlite.sql',
            '.htaccess',
            'api/.htaccess',
            'bin/migrate.php',
            'library/mailFunctions-sendGrid.php',
            'config/connections.sample.php',
            'config/env.sample.php',
            'public/embed.js',
            'VERSION',
        ) as $rel) {
            $this->assertFalse(package_should_exclude($rel), "should include $rel");
        }
    }

    public function testDotfilesNotMangled()
    {
        // Regression: a leading "./" must be stripped without eating dotfile dots.
        $this->assertTrue(package_should_exclude('./.git/config'));
        $this->assertTrue(package_should_exclude('.github/dependabot.yml'));
    }

    public function testCollectFilesExcludesTestsAndGit()
    {
        $files = package_collect_files(dirname(__DIR__, 2));
        $this->assertNotEmpty($files);
        foreach ($files as $f) {
            $this->assertStringStartsNotWith('tests/', $f);
            $this->assertStringStartsNotWith('.git/', $f);
            $this->assertStringStartsNotWith('archive/', $f);
        }
        $this->assertContains('library/db.php', $files);
        $this->assertContains('migrations/0001_init.php', $files);
    }

    public function testCollectFilesLeavesVendorToTheStagingStep()
    {
        $files = package_collect_files(dirname(__DIR__, 2));
        foreach ($files as $f) {
            $this->assertStringStartsNotWith('vendor/', $f);
        }
        $this->assertContains('composer.json', $files);
        $this->assertContains('.htaccess', $files);
    }

    public function testCollectFilesSkipsUntrackedFilesInAGitCheckout()
    {
        $root = dirname(__DIR__, 2);
        if (package_tracked_files($root) === null) {
            $this->markTestSkipped('not a git checkout');
        }
        $stray = 'library/zz_untracked_' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($root . '/' . $stray, "<?php\n");
        try {
            $files = package_collect_files($root);
        } finally {
            unlink($root . '/' . $stray);
        }
        $this->assertNotContains($stray, $files);
    }

    public function testReleaseCopiesComeFromTrackedTemplates()
    {
        $root = dirname(__DIR__, 2);
        $copies = package_release_copies();
        $this->assertArrayHasKey('library/mailFunctions.php', $copies);
        foreach ($copies as $rel => $source) {
            $this->assertTrue(package_should_exclude($rel), "$rel is replaced, so the local copy must not ship");
            $this->assertFalse(package_should_exclude($source), "$source must ship");
            $this->assertFileExists($root . '/' . $source);
        }
    }
}
