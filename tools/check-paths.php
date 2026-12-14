<?php

declare(strict_types=1);

// Проверка правила имён сборки: все каталоги и файлы в build/ или docs/ — только строчная
// латиница, цифры, "-", "_" и "." (specs/project-spec.md, раздел 3.1). Кириллица, заглавные
// буквы и пробелы в опубликованных путях — ошибка: они ломают URL и расходятся между
// файловыми системами. Исключения — технические файлы GitHub Pages в корне: CNAME и
// .nojekyll.
//
//   php tools/check-paths.php [DIR]
//
// DIR по умолчанию build; для опубликованного снимка — docs.

function isAbsolutePath(string $path): bool
{
    return preg_match('#^([A-Za-z]:[\\\\/]|[\\\\/])#', $path) === 1;
}

$root = str_replace('\\', '/', dirname(__DIR__));
$arg  = trim((string) ($argv[1] ?? ''));

if ($arg === '--help' || $arg === '-h') {
    echo "Usage: php tools/check-paths.php [DIR]\n";
    echo "Default DIR: build (relative to the project root).\n";
    exit(0);
}

if ($arg === '') {
    $arg = 'build';
}

$dir = isAbsolutePath($arg)
    ? rtrim(str_replace('\\', '/', $arg), '/')
    : rtrim($root . '/' . trim(str_replace('\\', '/', $arg), '/'), '/');
$display = str_starts_with($dir, $root . '/') ? substr($dir, strlen($root) + 1) : $dir;

if (!is_dir($dir)) {
    fwrite(STDERR, "Directory does not exist: {$dir}\nRun \"composer build\" or \"composer publish\" first.\n");
    exit(2);
}

$pattern = '/^[a-z0-9_][a-z0-9._-]*$/';
$allowedRoot = [
    'CNAME'     => true,
    '.nojekyll' => true,
];
$checked = 0;
$bad = [];

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

foreach ($iterator as $info) {
    $path = $info->getPathname();
    $relative = str_replace('\\', '/', substr($path, strlen($dir) + 1));

    if ($relative === '') {
        continue;
    }

    $checked++;

    if (isset($allowedRoot[$relative])) {
        continue;
    }

    foreach (explode('/', $relative) as $segment) {
        if (preg_match($pattern, $segment) !== 1) {
            $bad[$relative] = $segment;
            break;
        }
    }
}

if ($bad !== []) {
    fwrite(STDERR, "Found paths outside the lowercase Latin rule in {$display}/:\n");

    foreach ($bad as $path => $segment) {
        fwrite(STDERR, "  {$path} (segment \"{$segment}\")\n");
    }

    fwrite(STDERR, "Rename the content or fix the slug/transliteration and rebuild.\n");
    exit(1);
}

printf(
    "Checked %d paths in %s/: lowercase Latin letters, digits, \"-\", \"_\" and \".\".\n",
    $checked,
    $display,
);
exit(0);
