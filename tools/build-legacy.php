<?php

declare(strict_types=1);

// Страницы по адресам старого сайта на Drupal. Content-каталоги генератора не могут
// начинаться с цифры (specs/spec.md, 3.1), а старые адреса — /node/59, /taxonomy/term/49 —
// как раз такие. Заглушки строятся из готового build/404.html: берётся каркас сайта,
// в него подставляются старый заголовок, canonical на новый адрес и ссылка «Страница
// переехала». Карта — site/legacy.json, таблица — specs/legacy-urls.md.
//
// Обычно готовые заглушки лежат в site/publish/ и копируются оттуда при сборке и
// публикации. Скрипт нужен, чтобы пересобрать их вручную после изменения
// site/legacy.json, build/404.html или base_url:
//
//   composer build && composer refresh-legacy
//   php tools/build-legacy.php site/publish

/** Абсолютный путь (POSIX или Windows, включая UNC). */
function isAbsolutePath(string $path): bool
{
    return preg_match('#^([A-Za-z]:[\\\\/]|[\\\\/])#', $path) === 1;
}

/** Удалить каталог со всем содержимым (для очистки устаревших заглушек). */
function removeDirectory(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }

    @rmdir($dir);
}

$root      = str_replace('\\', '/', dirname(__DIR__));
$mapPath   = $root . '/site/legacy.json';
$buildRoot = $root . '/build';
$shell     = $buildRoot . '/404.html';
$routes    = $root . '/site/routes.yaml';
$outputArg = trim((string) ($argv[1] ?? ''));

if ($outputArg === '--help' || $outputArg === '-h') {
    echo "Usage: php tools/build-legacy.php [OUTPUT_DIR]\n";
    echo "Default OUTPUT_DIR: build (relative to the project root).\n";
    echo "Overlay for publication: php tools/build-legacy.php site/publish\n";
    exit(0);
}

if ($outputArg === '') {
    $outputArg = 'build';
}

$outputRoot = isAbsolutePath($outputArg)
    ? rtrim(str_replace('\\', '/', $outputArg), '/')
    : rtrim($root . '/' . trim(str_replace('\\', '/', $outputArg), '/'), '/');
$display = str_starts_with($outputRoot, $root . '/') ? substr($outputRoot, strlen($root) + 1) : $outputRoot;

if ($outputRoot === '' || $outputRoot === $root) {
    fwrite(STDERR, "Refusing to write legacy pages into the project root\n");
    exit(2);
}

$mapping = json_decode((string) file_get_contents($mapPath), true);

if (!is_array($mapping)) {
    fwrite(STDERR, "Cannot read site/legacy.json\n");
    exit(1);
}

if (!is_file($shell)) {
    fwrite(STDERR, "build/404.html is missing; run forkgen build first\n");
    exit(1);
}

$baseUrl   = 'https://lensovet.su';
$metaTitle = 'Ленсовет';
$schema    = (string) file_get_contents($routes);

if (preg_match('/^\s*base_url:\s*["\']?([^"\'\s]+)/m', $schema, $match) === 1) {
    $baseUrl = rtrim($match[1], '/');
}

if (preg_match('/^\s*meta_title:\s*["\']?([^"\'\r\n]+)["\']?\s*$/m', $schema, $match) === 1) {
    $metaTitle = trim($match[1]);
}

$pages = array_merge(
    $mapping['nodes'] ?? [],
    $mapping['terms'] ?? [],
    $mapping['static'] ?? [],
);

$shellHtml = (string) file_get_contents($shell);
$count     = 0;

/**
 * @param array{title: string, target: string, target_title: string} $row
 */
function renderLegacy(string $shellHtml, string $baseUrl, string $metaTitle, string $oldPath, array $row): string
{
    $title       = htmlspecialchars(trim($row['title']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $target      = (string) $row['target'];
    $targetTitle = htmlspecialchars(trim($row['target_title']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $href        = htmlspecialchars($target, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $canonical   = htmlspecialchars($baseUrl . $target, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $old         = htmlspecialchars($oldPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $siteTitle   = htmlspecialchars($metaTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $html = preg_replace('/<title>.*?<\/title>/su', '<title>' . $title . ' — ' . $siteTitle . '</title>', $shellHtml, 1);
    $html = preg_replace(
        '/<link rel="canonical"[^>]*>/u',
        '<link rel="canonical" href="' . $canonical . '">' . "\n" . '<meta name="robots" content="noindex, follow">',
        (string) $html,
        1,
    );
    $html = preg_replace(
        '/<span class="crumbs__current"[^>]*>.*?<\/span>/su',
        '<span class="crumbs__current" aria-current="page">' . $title . '</span>',
        (string) $html,
        1,
    );
    $html = preg_replace(
        '/<h1 class="article__title">.*?<\/h1>/su',
        '<h1 class="article__title">' . $title . '</h1>',
        (string) $html,
        1,
    );

    $body = '<div class="prose"><p>Страница переехала, см. по ссылке: '
        . '<a href="' . $href . '">«' . $targetTitle . '»</a>.</p>' . "\n"
        . '<p class="legacy-note">Старый адрес: <code>' . $old . '</code>.</p></div>';

    return (string) preg_replace('/<div class="prose">.*?<\/div>/su', $body, (string) $html, 1);
}

/** Путь готовой страницы по URL нового сайта, например /news/foo/ → build/news/foo/index.html. */
function targetFile(string $buildRoot, string $target): string
{
    $target = trim($target, '/');

    return $target === ''
        ? $buildRoot . '/index.html'
        : $buildRoot . '/' . $target . '/index.html';
}

// Чистим только верхние каталоги старых адресов (node, taxonomy, image, forum), чтобы
// удалить устаревшие заглушки и не задеть CNAME/.nojekyll в site/publish/.
$legacyTopDirs = [];

foreach (array_keys($pages) as $oldPath) {
    if (!is_string($oldPath) || !str_starts_with($oldPath, '/')) {
        continue;
    }

    $segment = explode('/', trim($oldPath, '/'))[0] ?? '';

    if ($segment !== '') {
        $legacyTopDirs[$segment] = true;
    }
}

foreach (array_keys($legacyTopDirs) as $segment) {
    removeDirectory($outputRoot . '/' . $segment);
}

foreach ($pages as $oldPath => $row) {
    if (!is_string($oldPath) || !str_starts_with($oldPath, '/') || str_contains($oldPath, '..')) {
        fwrite(STDERR, "Bad old path: " . (string) $oldPath . "\n");
        exit(1);
    }

    if (!is_array($row) || !isset($row['title'], $row['target'], $row['target_title'])) {
        fwrite(STDERR, "Bad mapping for " . $oldPath . "\n");
        exit(1);
    }

    $target = (string) $row['target'];

    if (!is_file(targetFile($buildRoot, $target))) {
        fwrite(STDERR, "Target page is missing for {$oldPath}: {$target}\n");
        exit(1);
    }

    $output = $outputRoot . rtrim($oldPath, '/') . '/index.html';
    $dir    = dirname($output);

    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        fwrite(STDERR, "Cannot create {$dir}\n");
        exit(1);
    }

    file_put_contents($output, renderLegacy($shellHtml, $baseUrl, $metaTitle, $oldPath, $row));
    $count++;
}

echo "Legacy pages: {$count} → {$display}/\n";
