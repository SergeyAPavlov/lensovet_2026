<?php

declare(strict_types=1);

// Обёртка над vendor/bin/forkgen с кратким отчётом сборки. В ForkGen 1.2.0 нет
// --quiet/--verbose, а инкрементальная сборка печатает в skipped: по строке на каждую
// страницу из кэша ("  /about/ (unchanged)") — сотни строк. Обёртка запускает команду
// без изменений и убирает из stdout только строки "(unchanged)" (и пустой заголовок
// "skipped:"), сохраняя сводку, ошибки, предупреждения, причины "no route"/"uses now",
// stderr и код возврата.
//
//   php tools/forkgen-quiet.php build --config=site/config.php
//   php tools/forkgen-quiet.php build --config=site/config.php --output-dir=docs --clean

/**
 * Убирает из отчёта forkgen строки "  <url> (unchanged)" и пустой блок "skipped:".
 */
function filterReport(string $output): string
{
    if ($output === '') {
        return '';
    }

    $eol = str_contains($output, "\r\n") ? "\r\n" : "\n";
    $lines = preg_split('/\r\n|\n|\r/', rtrim($output, "\r\n"));

    if ($lines === false) {
        return $output;
    }

    $kept = [];
    $skipped = [];
    $inSkipped = false;

    $flushSkipped = static function () use (&$kept, &$skipped, &$inSkipped): void {
        if ($skipped !== []) {
            $kept[] = 'skipped:';

            foreach ($skipped as $line) {
                $kept[] = $line;
            }
        }

        $skipped = [];
        $inSkipped = false;
    };

    foreach ($lines as $line) {
        if (!$inSkipped && $line === 'skipped:') {
            $inSkipped = true;
            continue;
        }

        if ($inSkipped) {
            if (str_starts_with($line, '  ')) {
                if (preg_match('/^  .+ \(unchanged\)$/', $line) === 1) {
                    continue;
                }

                $skipped[] = $line;
                continue;
            }

            $flushSkipped();
        }

        $kept[] = $line;
    }

    if ($inSkipped) {
        $flushSkipped();
    }

    return $kept === [] ? '' : implode($eol, $kept) . $eol;
}

$root    = str_replace('\\', '/', dirname(__DIR__));
$forkgen = $root . '/vendor/bin/forkgen';

if (!is_file($forkgen)) {
    fwrite(STDERR, "ForkGen is not installed: {$forkgen}\nRun \"composer install\" first.\n");
    exit(2);
}

if (count($argv) < 2) {
    fwrite(STDERR, "Usage: php tools/forkgen-quiet.php COMMAND [OPTIONS]\n");
    exit(2);
}

$command = array_merge([PHP_BINARY, $forkgen], array_slice($argv, 1));
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => STDERR,
];

$process = proc_open($command, $descriptors, $pipes, $root);

if (!is_resource($process)) {
    fwrite(STDERR, 'Cannot start: ' . implode(' ', $command) . "\n");
    exit(1);
}

fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
fclose($pipes[1]);
$code = proc_close($process);

if (is_string($stdout) && $stdout !== '') {
    fwrite(STDOUT, filterReport($stdout));
}

exit($code);
