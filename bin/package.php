<?php
/**
 * Build a distributable CommentsPress release archive.
 *
 *   php bin/package.php [--out=release] [--format=zip|tar] [--composer=composer]
 *
 * Collects the release files (tracked files minus dev/local ones — see
 * library/package.php), stages them under release/commentspress-vX.Y.Z/,
 * installs the production Composer packages into the staged tree, archives it,
 * and writes a SHA-256 checksum. `vendor/` is included so the release runs on
 * shared hosting without Composer, but it never carries the development
 * packages of the working tree: test tooling does not belong on a web server.
 */
if (PHP_SAPI !== 'cli') {
    echo "Run from the command line.\n";
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/library/package.php';

$args = array();
foreach (array_slice($argv, 1) as $a) {
    if (strpos($a, '--') === 0 && strpos($a, '=') !== false) {
        list($k, $v) = explode('=', substr($a, 2), 2);
        $args[$k] = $v;
    }
}
$outDir = $root . '/' . (isset($args['out']) ? $args['out'] : 'release');
$version = trim(is_file($root . '/VERSION') ? (string) file_get_contents($root . '/VERSION') : '0.0.0');
$name = 'commentspress-v' . ($version ?: '0.0.0');
$format = isset($args['format']) ? $args['format'] : 'zip';

echo "==> Collecting files...\n";
$files = package_collect_files($root);
echo "    " . count($files) . " files\n";

@mkdir($outDir, 0755, true);
$archivePath = null;

// Stage the included files under <outDir>/<name>/... once (plain copies). Both
// archivers then package the staging tree in a single operation, avoiding the
// O(n^2) cost of appending files one at a time to a growing archive.
echo "==> Staging...\n";
$staging = $outDir . '/' . $name;
if (is_dir($staging)) {
    // clear a previous staging dir
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($staging, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($staging);
}
foreach ($files as $rel) {
    $dest = $staging . '/' . $rel;
    $destDir = dirname($dest);
    if (!is_dir($destDir)) {
        @mkdir($destDir, 0755, true);
    }
    copy($root . '/' . $rel, $dest);
}

echo "==> Installing production dependencies...\n";
$composer = isset($args['composer']) ? $args['composer'] : 'composer';
copy($root . '/composer.lock', $staging . '/composer.lock');
$out = array();
$rc = 0;
exec($composer . ' install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader'
    . ' --working-dir=' . escapeshellarg($staging) . ' 2>&1', $out, $rc);
@unlink($staging . '/composer.lock');
if ($rc !== 0 || !is_file($staging . '/vendor/autoload.php')) {
    fwrite(STDERR, implode("\n", $out) . "\nComposer failed (exit $rc). Pass --composer=/path/to/composer if it is not on PATH.\n");
    exit(1);
}

// Is the system `zip` command available (for hosts without ext-zip)?
$whichZip = @shell_exec((stripos(PHP_OS, 'WIN') === 0 ? 'where zip' : 'command -v zip') . ' 2>&1');
$zipCli = (is_string($whichZip) && trim($whichZip) !== '' && stripos($whichZip, 'not found') === false
    && stripos($whichZip, 'could not find') === false);

if ($format === 'zip' && class_exists('ZipArchive')) {
    $archivePath = $outDir . '/' . $name . '.zip';
    @unlink($archivePath);
    $zip = new ZipArchive();
    if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fwrite(STDERR, "Could not create zip.\n");
        exit(1);
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($staging, FilesystemIterator::SKIP_DOTS)
    );
    $prefixLen = strlen($outDir) + 1; // keep the <name>/ prefix inside the zip
    foreach ($it as $f) {
        if ($f->isFile()) {
            $local = substr(str_replace('\\', '/', $f->getPathname()), $prefixLen);
            $zip->addFile($f->getPathname(), $local);
        }
    }
    $zip->close();
} elseif ($format === 'zip' && $zipCli) {
    // No ext-zip, but the system `zip` command exists — zip the staged tree so
    // the archive root is <name>/.
    $archivePath = $outDir . '/' . $name . '.zip';
    @unlink($archivePath);
    $cwd = getcwd();
    chdir($outDir);
    $out = array();
    $rc = 0;
    exec('zip -r -q ' . escapeshellarg($name . '.zip') . ' ' . escapeshellarg($name), $out, $rc);
    chdir($cwd);
    if ($rc !== 0) {
        fwrite(STDERR, "system zip failed (exit $rc).\n");
        exit(1);
    }
} elseif (class_exists('PharData')) {
    // Fallback: tar.gz (requires phar.readonly=0: run `php -d phar.readonly=0`).
    if ($format === 'zip') {
        echo "    No zip support found (ext-zip or a zip command); writing a .tar.gz instead.\n";
    }
    $tar = $outDir . '/' . $name . '.tar';
    @unlink($tar);
    @unlink($tar . '.gz');
    try {
        $phar = new PharData($tar);
        // Single native operation over the staged tree (fast).
        $phar->buildFromDirectory($outDir, '#^' . preg_quote($staging, '#') . '#');
        $phar->compress(Phar::GZ);
        unset($phar);
        @unlink($tar);
        $archivePath = $tar . '.gz';
    } catch (Exception $e) {
        fwrite(STDERR, "PharData failed (" . $e->getMessage() . "). Re-run with: php -d phar.readonly=0 bin/package.php\n");
        exit(1);
    }
} else {
    fwrite(STDERR, "No ZipArchive or PharData available; install php-zip.\n");
    exit(1);
}

if (class_exists('ZipArchive')) {
    echo "==> Building the Softaculous package...\n";
    package_softaculous($root, $staging, $outDir . '/softaculous/commentspress', $version ?: '0.0.0');
    echo "    " . $outDir . "/softaculous/commentspress/\n";
} else {
    echo "==> Skipped the Softaculous package, which needs ext-zip.\n";
}

// Remove the staging tree now that the archive is built.
if (is_dir($staging)) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($staging, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($staging);
}

$sum = hash_file('sha256', $archivePath);
file_put_contents($archivePath . '.sha256', $sum . '  ' . basename($archivePath) . "\n");

echo "==> Wrote " . $archivePath . "\n";
echo "    SHA-256: " . $sum . "\n";
echo "Done.\n";
exit(0);
