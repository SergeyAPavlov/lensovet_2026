<?php

declare(strict_types=1);

// Публикация сайта для GitHub Pages (ветка master, каталог /docs):
//   1. forkgen build --config=site/config.php --output-dir=docs --clean через
//      tools/forkgen-quiet.php (краткий отчёт без строк unchanged);
//   2. копирование оверлея site/publish/ (153 заглушки старых адресов; CNAME, .nojekyll и
//      robots.txt пишет хук after-build.php на шаге 1);
//   3. проверка имён путей в docs/.
//
// Запуск: composer publish или php tools/publish-docs.php.

function runCommand(array $command, string $cwd): int
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => STDOUT,
        2 => STDERR,
    ];

    $process = proc_open($command, $descriptors, $pipes, $cwd);

    if (!is_resource($process)) {
        fwrite(STDERR, 'Cannot start: ' . implode(' ', $command) . "\n");
        return 1;
    }

    fclose($pipes[0]);

    return proc_close($process);
}

$root    = str_replace('\\', '/', dirname(__DIR__));
$docs    = $root . '/docs';
$forkgen = $root . '/vendor/bin/forkgen';

if (!is_file($forkgen)) {
    fwrite(STDERR, "ForkGen is not installed: {$forkgen}\nRun \"composer install\" first.\n");
    exit(2);
}

$steps = [
    [PHP_BINARY, __DIR__ . '/forkgen-quiet.php', 'build', '--config=' . $root . '/site/config.php', '--output-dir=' . $docs, '--clean'],
    [PHP_BINARY, __DIR__ . '/copy-publish.php', $docs],
    [PHP_BINARY, __DIR__ . '/check-paths.php', $docs],
];

foreach ($steps as $command) {
    $code = runCommand($command, $root);

    if ($code !== 0) {
        fwrite(STDERR, "Publish stopped: command exited with code {$code}.\n");
        exit($code);
    }
}

echo "Published site is ready in docs/.\n";
exit(0);
