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
            'composer.lock',           // vendor is shipped; lock is dev metadata
            'results.sarif',
            // local/secret config — never ship
            'config/db.php', 'config/connections.php', 'config/env.php',
            'config/connections-a2.php', 'config/connections-awards.php',
            'config/connections-local.php', 'config/connections-webhost..php',
            'config/connections copy.php',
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

if (!function_exists('package_collect_files')) {
    /**
     * Recursively collect project-relative file paths under $root that belong in
     * a release (i.e. not excluded).
     *
     * @param string $root absolute project root
     * @return string[] sorted relative paths
     */
    function package_collect_files($root)
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $out = array();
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
