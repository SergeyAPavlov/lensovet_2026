<?php

declare(strict_types=1);

// Копирует оверлей site/publish/ (заглушки старых адресов Drupal) в целевую сборку:
// build/ после локальной сборки или docs/ после публикации. Служебные файлы GitHub Pages
// (CNAME, .nojekyll, robots.txt) в оверлей не входят: их пишет хук site/hooks/after-build.php.
//
// Защита от перезаписи: если файл в цели уже есть и это не прежняя копия оверлея (по
// манифесту в var/publish-copies/), скрипт перечисляет конфликты и ничего не пишет.
// Устаревшие файлы прежнего оверлея удаляются, если они не изменились.
//
//   php tools/copy-publish.php build
//   php tools/copy-publish.php docs

function isAbsolutePath(string $path): bool
{
    return preg_match('#^([A-Za-z]:[\\\\/]|[\\\\/])#', $path) === 1;
}

function displayPath(string $path, string $root): string
{
    return str_starts_with($path, $root . '/') ? substr($path, strlen($root) + 1) : $path;
}

/**
 * @return array<string, string> относительный путь (через /) => sha256
 */
function overlayFiles(string $source): array
{
    $files = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $info) {
        if (!$info->isFile()) {
            continue;
        }

        $path = str_replace('\\', '/', $info->getPathname());
        $relative = substr($path, strlen($source) + 1);
        $files[$relative] = (string) hash_file('sha256', $path);
    }

    ksort($files);

    return $files;
}

function removeEmptyParents(string $dir, string $stop): void
{
    while ($dir !== $stop && str_starts_with($dir, $stop . '/')) {
        $entries = @scandir($dir);

        if ($entries === false || count($entries) > 2) {
            break;
        }

        if (!@rmdir($dir)) {
            break;
        }

        $dir = dirname($dir);
    }
}

$root   = str_replace('\\', '/', dirname(__DIR__));
$source = $root . '/site/publish';
$arg    = trim((string) ($argv[1] ?? ''));

if ($arg === '--help' || $arg === '-h') {
    echo "Usage: php tools/copy-publish.php TARGET_DIR\n";
    echo "Example: php tools/copy-publish.php build\n";
    echo "         php tools/copy-publish.php docs\n";
    exit(0);
}

if ($arg === '') {
    fwrite(STDERR, "Usage: php tools/copy-publish.php TARGET_DIR\n");
    exit(2);
}

$target = isAbsolutePath($arg)
    ? rtrim(str_replace('\\', '/', $arg), '/')
    : rtrim($root . '/' . trim(str_replace('\\', '/', $arg), '/'), '/');

if (!is_dir($source)) {
    fwrite(STDERR, "Publish overlay is missing: {$source}\n");
    exit(2);
}

if (!is_dir($target)) {
    fwrite(STDERR, "Target directory does not exist: {$target}\nRun the site build first.\n");
    exit(2);
}

if ($target === $root || $target === $source) {
    fwrite(STDERR, "Refusing to copy publish overlay into {$target}\n");
    exit(2);
}

$files = overlayFiles($source);
$manifestDir = $root . '/var/publish-copies';
$manifestPath = $manifestDir . '/' . sha1($target) . '.json';
$previous = [];

if (is_file($manifestPath)) {
    $saved = json_decode((string) file_get_contents($manifestPath), true);

    if (is_array($saved) && ($saved['target'] ?? null) === $target && is_array($saved['files'] ?? null)) {
        $previous = $saved['files'];
    }
}

$collisions = [];
$toCopy = [];
$unchanged = 0;

foreach ($files as $relative => $hash) {
    $destination = $target . '/' . $relative;

    if (!is_file($destination)) {
        $toCopy[$relative] = $hash;
        continue;
    }

    $destinationHash = (string) hash_file('sha256', $destination);

    if ($destinationHash === $hash) {
        $unchanged++;
        continue;
    }

    if (isset($previous[$relative]) && $previous[$relative] === $destinationHash) {
        $toCopy[$relative] = $hash;
        continue;
    }

    $collisions[] = $relative;
}

if ($collisions !== []) {
    fwrite(STDERR, "Refusing to overwrite files not created from site/publish in " . displayPath($target, $root) . "/:\n");

    foreach ($collisions as $relative) {
        fwrite(STDERR, "  {$relative}\n");
    }

    fwrite(STDERR, "Check for a route collision or rebuild the target with --clean.\n");
    exit(1);
}

$copied = 0;

foreach ($toCopy as $relative => $hash) {
    $destination = $target . '/' . $relative;
    $dir = dirname($destination);

    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        fwrite(STDERR, "Cannot create directory: {$dir}\n");
        exit(1);
    }

    if (!copy($source . '/' . $relative, $destination)) {
        fwrite(STDERR, "Cannot copy {$relative} to {$destination}\n");
        exit(1);
    }

    $copied++;
}

$removed = 0;

foreach ($previous as $relative => $oldHash) {
    if (isset($files[$relative])) {
        continue;
    }

    $destination = $target . '/' . $relative;

    if (!is_file($destination) || hash_file('sha256', $destination) !== $oldHash) {
        continue;
    }

    if (unlink($destination)) {
        $removed++;
        removeEmptyParents(dirname($destination), $target);
    }
}

if (!is_dir($manifestDir) && !mkdir($manifestDir, 0777, true) && !is_dir($manifestDir)) {
    fwrite(STDERR, "Cannot create manifest directory: {$manifestDir}\n");
    exit(1);
}

$manifest = json_encode(
    ['target' => $target, 'files' => $files],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
);

if ($manifest === false || file_put_contents($manifestPath, $manifest . "\n") === false) {
    fwrite(STDERR, "Cannot write publish manifest: {$manifestPath}\n");
    exit(1);
}

printf(
    "Publish overlay: %d files in %s/ (%d copied, %d unchanged, %d removed).\n",
    count($files),
    displayPath($target, $root),
    $copied,
    $unchanged,
    $removed,
);
exit(0);
