<?php
/**
 * Release-packaging helpers (pure, testable). The bin/package.php CLI uses these
 * to stage the files that belong in a distributable/Softaculous release,
 * excluding development-only and local files.
 *
 * PHP 7.4 compatible. No side effects on include.
 */

if (!function_exists('package_exclude_patterns')) {
    /**
     * Path fragments/prefixes excluded from a release. Matched against the
     * project-relative path with forward slashes.
     *
     * @return string[]
     */
    function package_exclude_patterns()
    {
        return array(
            '.git/', '.github/', '.gitlab-ci.yml', '.gitignore', '.gitattributes',
            '.vscode/', '.claude/', '.idea/', 'archive/', 'tests/', 'build/', 'node_modules/',
            'phpunit.xml', 'psalm.xml', 'psalm-baseline.xml', '.phpunit.result.cache',
            'composer.lock',           // only needed while staging vendor/
            'results.sarif', 'test-results/', 'debug.php',
            // vendor/ is rebuilt in the staging tree without development packages
            'vendor/',
            // design sources, scratch scripts and maintainer tooling
            'assets/', 'mail/', 'rest/', 'softaculous.json',
            'bin/package.php', 'library/package.php',
            // local/secret config — never ship
            'config/db.php', 'config/connections.php', 'config/env.php',
            'config/connections-a2.php', 'config/connections-awards.php',
            'config/connections-local.php', 'config/connections-webhost..php',
            'config/connections copy.php',
            'config/connections-ci.php', 'config/connections-github.php',
            'config/connections-gitlab.php',
            // git-ignored local files; the release gets the tracked template instead
            'library/mailFunctions.php', 'library/sso/',
            // release outputs
            'commentspress-', 'release/',
        );
    }
}

if (!function_exists('package_should_exclude')) {
    /**
     * Whether a project-relative path should be excluded from a release.
     *
     * @param string $rel forward-slashed, no leading "./"
     * @return bool
     */
    function package_should_exclude($rel)
    {
        // Normalize separators and strip a single leading "./" (NOT a charlist
        // ltrim, which would eat the leading dot of dotfiles like .git/.github).
        $rel = str_replace('\\', '/', $rel);
        if (strpos($rel, './') === 0) {
            $rel = substr($rel, 2);
        }
        $rel = ltrim($rel, '/');
        foreach (package_exclude_patterns() as $pat) {
            if (substr($pat, -1) === '/') {
                // directory prefix
                if (strpos($rel . '/', $pat) === 0) {
                    return true;
                }
            } elseif ($rel === $pat) {
                return true;
            } elseif (substr($pat, -1) === '-' && strpos(basename($rel), $pat) === 0) {
                // filename prefix (e.g. release archives "commentspress-*.zip")
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('package_release_copies')) {
    /**
     * Files the app needs that are git-ignored in a checkout, mapped to the
     * tracked template each one is copied from when a release is staged.
     *
     * @return array<string,string> release path => source path
     */
    function package_release_copies()
    {
        return array(
            'library/mailFunctions.php' => 'library/mailFunctions-sendGrid.php',
        );
    }
}

if (!function_exists('package_tracked_files')) {
    /**
     * Project-relative paths git tracks under $root, or null when $root is not
     * a usable git checkout (no git, no repository, a source tarball).
     *
     * @param string $root absolute project root
     * @return string[]|null
     */
    function package_tracked_files($root)
    {
        if (!function_exists('exec') || !file_exists($root . '/.git')) {
            return null;
        }
        $lines = array();
        $rc = 1;
        $devNull = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        @exec('git -C ' . escapeshellarg($root) . ' -c core.quotepath=off ls-files 2>' . $devNull, $lines, $rc);
        if ($rc !== 0 || empty($lines)) {
            return null;
        }
        $out = array();
        foreach ($lines as $line) {
            $rel = trim($line, "\" \t\r\n");
            if ($rel !== '' && is_file($root . '/' . $rel)) {
                $out[] = $rel;
            }
        }
        return $out;
    }
}

if (!function_exists('package_collect_files')) {
    /**
     * Collect project-relative file paths under $root that belong in a release
     * (i.e. not excluded). In a git checkout only tracked files are considered,
     * so a developer's ignored local files cannot end up in an archive; without
     * git the whole tree is walked and the exclusion list is the only filter.
     *
     * @param string $root absolute project root
     * @return string[] sorted relative paths
     */
    function package_collect_files($root)
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $out = array();
        $tracked = package_tracked_files($root);
        if ($tracked !== null) {
            foreach ($tracked as $rel) {
                if (!package_should_exclude($rel)) {
                    $out[] = $rel;
                }
            }
            sort($out);
            return $out;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $rel = ltrim(substr(str_replace('\\', '/', $fileInfo->getPathname()), strlen($root)), '/');
            if (!package_should_exclude($rel)) {
                $out[] = $rel;
            }
        }
        sort($out);
        return $out;
    }
}
