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
];
