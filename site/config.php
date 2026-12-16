<?php

declare(strict_types=1);

// Конфигурация сайта (specs/spec.md, раздел 2). Относительные пути считаются от каталога
// этого файла; абсолютные записаны через __DIR__, чтобы сайт собирался из любого каталога.
return [
    'content_dir'   => __DIR__ . '/content',
    'templates_dir' => __DIR__ . '/templates',
    'output_dir'    => dirname(__DIR__) . '/build',
    'assets_dir'    => __DIR__ . '/static',
    // Макеты (specs/spec.md, раздел 29): компилируются в site/templates/home/ командой
    // "composer mockups", сама сборка этот каталог не читает.
    'mockups_dir'   => __DIR__ . '/mockups',
    'cache_dir'     => dirname(__DIR__) . '/var',
    'incremental'   => true,
    'sitemap'       => true,
    'languages'     => ['ru'],
    // Хуки сборки (specs/spec.md, раздел 36): типографика текстов, раскрытая группа меню
    // «Новости», минификация css/js и служебные файлы GitHub Pages в корне сборки
    // (CNAME, .nojekyll, robots.txt). Файлы хуков — в site/hooks/.
    'hooks'         => [
        'field_text'    => __DIR__ . '/hooks/field-text.php',
        'page_rendered' => __DIR__ . '/hooks/page-rendered.php',
        'asset'         => __DIR__ . '/hooks/asset.php',
        'after_build'   => __DIR__ . '/hooks/after-build.php',
    ],
];
