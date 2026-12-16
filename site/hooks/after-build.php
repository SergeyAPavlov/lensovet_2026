<?php

declare(strict_types=1);

use ForkGen\Config\SiteConfig;
use ForkGen\Log\Logger;

// Хук "after_build" (specs/spec.md, раздел 36.6): служебные файлы GitHub Pages в корне
// сборки — CNAME, .nojekyll и robots.txt.
//
// Раньше CNAME и .nojekyll копировал оверлей site/publish/ (tools/copy-publish.php), теперь
// их пишет хук: он срабатывает на каждой успешной сборке, и в build/, и в docs/
// (composer publish), — а в оверлее остались только заглушки старых адресов Drupal
// (node/..., taxonomy/..., image/, forum/).
//
// Домен тот же, что в base_url из site/routes.yaml: https://lensovet.su. Адрес sitemap
// указывает на sitemap.xml, который генератор пишет в корень сборки (ключ 'sitemap' => true
// в site/config.php).

$domain = 'lensovet.su';

return static function (SiteConfig $config, Logger $logger) use ($domain): void {
    $dir = rtrim($config->outputDir, '/\\');

    $files = [
        'CNAME' => $domain . "\n",
        '.nojekyll' => '',
        'robots.txt' => "User-agent: *\nDisallow:\n\nSitemap: https://" . $domain . "/sitemap.xml\n",
    ];

    foreach ($files as $name => $contents) {
        if (file_put_contents($dir . DIRECTORY_SEPARATOR . $name, $contents) === false) {
            throw new RuntimeException(sprintf('Cannot write "%s" in "%s".', $name, $dir));
        }
    }
};
