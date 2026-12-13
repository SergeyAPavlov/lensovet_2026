<?php

declare(strict_types=1);

// Страницы по адресам старого сайта на Drupal. Content-каталоги генератора не могут
// начинаться с цифры (docs/spec.md, 3.1), а старые адреса — /node/59, /taxonomy/term/49 —
// как раз такие. Поэтому заглушки строятся после forkgen из готового build/404.html:
// берётся каркас сайта, в него подставляются старый заголовок, canonical на новый адрес
// и ссылка «Страница переехала». Карта — site/legacy.json, таблица — docs/legacy-urls.md.

$root     = dirname(__DIR__);
$mapPath  = $root . '/site/legacy.json';
$shell    = $root . '/build/404.html';
$routes   = $root . '/site/routes.yaml';

$mapping = json_decode((string) file_get_contents($mapPath), true);

if (!is_array($mapping)) {
    fwrite(STDERR, "Cannot read site/legacy.json\n");
    exit(1);
}

if (!is_file($shell)) {
    fwrite(STDERR, "build/404.html is missing; run forkgen build first\n");
    exit(1);
}

$baseUrl = 'https://lensovet.example';
$schema  = (string) file_get_contents($routes);

if (preg_match('/^\s*base_url:\s*["\']?([^"\'\s]+)/m', $schema, $match) === 1) {
    $baseUrl = rtrim($match[1], '/');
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
function renderLegacy(string $shellHtml, string $baseUrl, string $oldPath, array $row): string
{
    $title       = htmlspecialchars(trim($row['title']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $target      = (string) $row['target'];
    $targetTitle = htmlspecialchars(trim($row['target_title']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $href        = htmlspecialchars($target, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $canonical   = htmlspecialchars($baseUrl . $target, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $old         = htmlspecialchars($oldPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $html = preg_replace('/<title>.*?<\/title>/su', '<title>' . $title . ' — Ленсовет</title>', $shellHtml, 1);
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
function targetFile(string $root, string $target): string
{
    $target = trim($target, '/');

    return $target === ''
        ? $root . '/build/index.html'
        : $root . '/build/' . $target . '/index.html';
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

    if (!is_file(targetFile($root, $target))) {
        fwrite(STDERR, "Target page is missing for {$oldPath}: {$target}\n");
        exit(1);
    }

    $output = $root . '/build' . rtrim($oldPath, '/') . '/index.html';
    $dir    = dirname($output);

    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        fwrite(STDERR, "Cannot create {$dir}\n");
        exit(1);
    }

    file_put_contents($output, renderLegacy($shellHtml, $baseUrl, $oldPath, $row));
    $count++;
}

echo "Legacy pages: {$count}\n";
