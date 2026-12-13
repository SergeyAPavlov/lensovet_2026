<?php

declare(strict_types=1);

// Проверка правила имён сборки: все каталоги и файлы в build/ — только строчная латиница,
// цифры, "-", "_" и "." (docs/project-spec.md, раздел 3.1). Кириллица, заглавные буквы и
// пробелы в опубликованных путях — ошибка: они ломают URL и расходятся между файловыми
// системами. Запускается после build; при отсутствии build/ просит сначала собрать сайт.

$root = dirname(__DIR__) . '/build';

if (!is_dir($root)) {
    fwrite(STDERR, "Build directory does not exist: {$root}\nRun \"composer build\" first.\n");
    exit(2);
}

$pattern = '/^[a-z0-9_][a-z0-9._-]*$/';
$checked = 0;
$bad = [];

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

foreach ($iterator as $info) {
    $path = $info->getPathname();
    $relative = str_replace('\\', '/', substr($path, strlen($root) + 1));

    if ($relative === '') {
        continue;
    }

    $checked++;

    foreach (explode('/', $relative) as $segment) {
        if (preg_match($pattern, $segment) !== 1) {
            $bad[$relative] = $segment;
            break;
        }
    }
}

if ($bad !== []) {
    fwrite(STDERR, "Found build paths outside the lowercase Latin rule:\n");

    foreach ($bad as $path => $segment) {
        fwrite(STDERR, "  {$path} (segment \"{$segment}\")\n");
    }

    fwrite(STDERR, "Rename the content or fix the slug/transliteration and rebuild.\n");
    exit(1);
}

printf("Checked %d build paths: lowercase Latin letters, digits, \"-\", \"_\" and \".\".\n", $checked);
exit(0);
