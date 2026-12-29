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
            'scripts/', 'sonar-project.properties', '.sonar-scanner/', '.scannerwork/',
            // vendor/ is rebuilt in the staging tree without development packages
            'vendor/',
            // design sources, scratch scripts and maintainer tooling
            'assets/', 'mail/', 'rest/', 'softaculous/',
            'bin/package.php', 'bin/softaculous-sql.php', 'library/package.php',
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

if (!function_exists('package_softaculous_sql')) {
    /**
     * The SQL file a Softaculous install imports: the schema of a freshly
     * migrated MySQL or MariaDB database plus the rows the installer adds, with
     * [[name]] marks where Softaculous fills in this install's values.
     *
     * @param PDO $db migrated database without any content of its own
     * @return string
     */
    function package_softaculous_sql($db)
    {
        // Parents before the tables that refer to them.
        $tables = array(
            'configuration', 'clients', 'users', 'user_client_roles', 'pages', 'threads', 'conversations',
            'comments', 'commentVotes', 'flaggedComment', 'contactForms', 'schema_version',
        );
        $found = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $unknown = array_udiff($found, $tables, 'strcasecmp');
        if ($unknown) {
            throw new RuntimeException('Tables missing from the Softaculous SQL: ' . implode(', ', $unknown));
        }

        $sql = "-- Made by bin/softaculous-sql.php. Run it again after adding a migration.\nSET NAMES utf8mb4;\n";
        foreach ($tables as $table) {
            $row = $db->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM);
            $create = preg_replace('/ AUTO_INCREMENT=\d+/', '', $row[1]);
            // MySQL 8's default collation does not exist on MariaDB.
            $create = preg_replace('/\) ENGINE=InnoDB.*$/', ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', $create);
            $create = str_replace(' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', '', $create);
            $create = str_replace(' COLLATE utf8mb4_unicode_ci', '', $create);
            $sql .= "\n" . $create . ";\n";
        }

        $insert = function ($table, array $values) use ($db) {
            return 'INSERT INTO `' . $table . '` (`' . implode('`, `', array_keys($values)) . '`) VALUES ('
                . implode(', ', array_map(array($db, 'quote'), $values)) . ");\n";
        };
        $config = $db->query('SELECT name, data FROM configuration ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
        $config['contactFormEmails'] = '[[cp_email]]';
        $config['app_secret'] = '[[cp_secret]]';
        // Web hosts have PHP's own mail set up, and the admin's address is on this domain by default.
        $config['app_mail_method'] = 'mail';
        $config['mail_from'] = '[[cp_email]]';
        $config['site_url'] = '[[softurl]]';
        $sql .= "\n";
        foreach ($config as $name => $data) {
            $sql .= $insert('configuration', array('name' => $name, 'data' => $data));
        }
        $settings = $db->query("SELECT settings FROM clients WHERE slug = 'default'")->fetchColumn();
        $sql .= $insert('clients', array(
            'id' => '[[cp_client_id]]', 'name' => 'Default', 'slug' => 'default', 'apiKey' => '[[cp_client_key]]',
            'allowedOrigins' => '*', 'settings' => (string) $settings,
        ));
        $sql .= $insert('users', array(
            'id' => '[[cp_admin_id]]', 'email' => '[[cp_email]]', 'displayName' => '[[cp_name]]',
            'password' => '[[admin_pass]]', 'clientLevel' => '3',
        ));
        foreach ($db->query('SELECT version, name FROM schema_version ORDER BY version')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $sql .= $insert('schema_version', $row);
        }
        return $sql;
    }
}

if (!function_exists('package_softaculous')) {
    /**
     * Write the Softaculous package folder: the install form and scripts from
     * softaculous/, and the staged release as a zip without its top folder.
     *
     * @param string $root    project root
     * @param string $staging staged release, vendor/ included
     * @param string $out     folder to create
     * @param string $version
     */
    function package_softaculous($root, $staging, $out, $version)
    {
        require_once $root . '/library/installer.php';
        @mkdir($out . '/images', 0755, true);

        $zip = new ZipArchive();
        if ($zip->open($out . '/commentspress.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create commentspress.zip');
        }
        $space = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($staging, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile()) {
                $zip->addFile($f->getPathname(), substr(str_replace('\\', '/', $f->getPathname()), strlen($staging) + 1));
                $space += $f->getSize();
            }
        }
        $connections = installer_connections_php();
        $zip->addFromString('config/connections.php', $connections);
        $zip->close();

        foreach (array('install.xml', 'install.php', 'install.js', 'upgrade.xml', 'upgrade.php', 'db.php', 'commentspress.sql') as $name) {
            copy($root . '/softaculous/' . $name, $out . '/' . $name);
        }
        foreach (glob($root . '/softaculous/images/*') as $image) {
            copy($image, $out . '/images/' . basename($image));
        }
        file_put_contents($out . '/info.xml', str_replace(
            array('@VERSION@', '@SPACE@'),
            array($version, (string) ($space + strlen($connections))),
            file_get_contents($root . '/softaculous/info.xml')
        ));
        // What Softaculous deletes when the install is removed.
        $top = array_values(array_diff(scandir($staging), array('.', '..')));
        file_put_contents($out . '/fileindex.php', implode("\n", $top) . "\n");
    }
}
