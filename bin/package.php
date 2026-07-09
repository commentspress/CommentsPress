<?php
/**
 * Build a distributable CommentsPress release archive.
 *
 *   php bin/package.php [--out=release] [--format=zip|tar]
 *
 * Collects the release files (excluding dev/local files — see library/package.php),
 * stages them under release/commentspress-vX.Y.Z/, archives that, and writes a
 * SHA-256 checksum. `vendor/` IS included so the release runs on shared hosting
 * without Composer.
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

if ($format === 'zip' && class_exists('ZipArchive')) {
    $archivePath = $outDir . '/' . $name . '.zip';
    @unlink($archivePath);
    $zip = new ZipArchive();
    if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fwrite(STDERR, "Could not create zip.\n");
        exit(1);
    }
    foreach ($files as $rel) {
        $zip->addFile($root . '/' . $rel, $name . '/' . $rel);
    }
    $zip->close();
} elseif (class_exists('PharData')) {
    // Fallback: tar.gz (requires phar.readonly=0: run `php -d phar.readonly=0`).
    $tar = $outDir . '/' . $name . '.tar';
    @unlink($tar);
    @unlink($tar . '.gz');
    try {
        $phar = new PharData($tar);
        foreach ($files as $rel) {
            $phar->addFile($root . '/' . $rel, $name . '/' . $rel);
        }
        $phar->compress(Phar::GZ);
        unlink($tar);
        $archivePath = $tar . '.gz';
    } catch (Exception $e) {
        fwrite(STDERR, "PharData failed (" . $e->getMessage() . "). Re-run with: php -d phar.readonly=0 bin/package.php\n");
        exit(1);
    }
} else {
    fwrite(STDERR, "No ZipArchive or PharData available; install php-zip.\n");
    exit(1);
}

$sum = hash_file('sha256', $archivePath);
file_put_contents($archivePath . '.sha256', $sum . '  ' . basename($archivePath) . "\n");

echo "==> Wrote " . $archivePath . "\n";
echo "    SHA-256: " . $sum . "\n";
echo "Done.\n";
exit(0);
