<?php

declare(strict_types=1);

use ForkGen\Hook\Asset;
use ForkGen\Log\Logger;

// Хук "asset" (specs/spec.md, раздел 38): что окажется в output_dir, решает хук.
//
// Минифицируются только два файла сайта: static/css/style.css и static/js/site.js. Всё
// остальное — портреты и снимки галерей, картинки материалов, .doc и .pdf — копируется как
// есть: хук видит контентные ассеты (Asset::CONTENT), но не вмешивается.
//
// Минификатор консервативный, без внешних зависимостей: строки в кавычках копируются
// дословно; CSS теряет комментарии (кроме важных /*! ... */), отступы, пробелы вокруг
// { } ; , : и хвостовую «;» перед «}»; JS теряет комментарии /* ... */ и отступы, а переводы
// строк остаются там, где они могут участвовать в ASI. Переименований, склейки селекторов и
// прочих оптимизаций нет — вёрстка и поведение не меняются.
//
// Регулярные выражения и строчные комментарии // не разбираются: в site.js их нет. Если они
// появятся, сверьте результат минификации (composer build; сравнение build/ до и после).

$minifyCss = static function (string $css): string {
    $out = '';
    $length = strlen($css);
    $i = 0;

    while ($i < $length) {
        $char = $css[$i];

        // Комментарии: обычные убираются, важные (/*! ... */) остаются.
        if ($char === '/' && ($css[$i + 1] ?? '') === '*') {
            $end = strpos($css, '*/', $i + 2);
            $end = $end === false ? $length : $end + 2;

            if (($css[$i + 2] ?? '') === '!') {
                $out .= substr($css, $i, $end - $i);
            }

            $i = $end;
            continue;
        }

        // Строка в кавычках копируется дословно: внутри неё пробелы и знаки значимы.
        if ($char === '"' || $char === "'") {
            $j = $i + 1;

            while ($j < $length && $css[$j] !== $char && $css[$j] !== "\n") {
                $j += $css[$j] === '\\' ? 2 : 1;
            }

            $j = min($j + 1, $length);
            $out .= substr($css, $i, $j - $i);
            $i = $j;
            continue;
        }

        // Пробелы рядом с { } ; , и после «:» не нужны; в остальных местах серия
        // схлопывается до одного пробела (пробел перед селектором-псевдоклассом «a :hover»,
        // вокруг «+ - * /» в calc() и перед «!important» значим и остаётся).
        if (ctype_space($char)) {
            $j = $i + 1;

            while ($j < $length && ctype_space($css[$j])) {
                $j++;
            }

            $prev = $out === '' ? '' : $out[strlen($out) - 1];
            $next = $css[$j] ?? '';

            $drop = $prev === '' || $next === ''
                || strpos('{};,', $prev) !== false
                || strpos('{};,', $next) !== false
                || ($prev === ':' && $next !== ':');

            if (!$drop) {
                $out .= ' ';
            }

            $i = $j;
            continue;
        }

        // Последняя «;» в блоке не обязательна.
        if ($char === '}' && $out !== '' && $out[strlen($out) - 1] === ';') {
            $out = substr($out, 0, -1);
        }

        $out .= $char;
        $i++;
    }

    return rtrim($out) . "\n";
};

$minifyJs = static function (string $js): string {
    $out = '';
    $length = strlen($js);
    $i = 0;

    while ($i < $length) {
        $char = $js[$i];

        // Комментарии /* ... */ убираются; если по обе стороны от них был текст, на их месте
        // остаётся пробел, чтобы не склеить соседние токены.
        if ($char === '/' && ($js[$i + 1] ?? '') === '*') {
            $end = strpos($js, '*/', $i + 2);
            $end = $end === false ? $length : $end + 2;

            $prev = $out === '' ? '' : $out[strlen($out) - 1];
            $next = $js[$end] ?? '';

            if ($prev !== '' && !ctype_space($prev) && $next !== '' && !ctype_space($next)) {
                $out .= ' ';
            }

            $i = $end;
            continue;
        }

        // Строки ('...', "...", `...`) копируются дословно.
        if ($char === "'" || $char === '"' || $char === '`') {
            $j = $i + 1;

            while ($j < $length && $js[$j] !== $char) {
                $j += $js[$j] === '\\' ? 2 : 1;
            }

            $j = min($j + 1, $length);
            $out .= substr($js, $i, $j - $i);
            $i = $j;
            continue;
        }

        // Пробельная серия: после ; { } , она не нужна; в остальных местах — один пробел,
        // а если в серии был перевод строки, он сохраняется (может участвовать в ASI).
        if (ctype_space($char)) {
            $j = $i + 1;
            $newline = false;

            while ($j < $length && ctype_space($js[$j])) {
                if ($js[$j] === "\n" || $js[$j] === "\r") {
                    $newline = true;
                }

                $j++;
            }

            $prev = $out === '' ? '' : $out[strlen($out) - 1];

            if ($prev !== '' && strpos(';{},', $prev) === false) {
                $out .= $newline ? "\n" : ' ';
            }

            $i = $j;
            continue;
        }

        $out .= $char;
        $i++;
    }

    return rtrim($out) . "\n";
};

$minifiers = [
    'static/css/style.css' => $minifyCss,
    'static/js/site.js' => $minifyJs,
];

return static function (Asset $asset, Logger $logger) use ($minifiers): void {
    $minifier = $minifiers[$asset->file] ?? null;

    if ($minifier === null) {
        if (!copy($asset->from, $asset->to)) {
            throw new RuntimeException(sprintf('Cannot copy "%s" to "%s".', $asset->from, $asset->to));
        }

        return;
    }

    $source = file_get_contents($asset->from);

    if ($source === false) {
        throw new RuntimeException(sprintf('Cannot read "%s".', $asset->from));
    }

    if (file_put_contents($asset->to, $minifier($source)) === false) {
        throw new RuntimeException(sprintf('Cannot write "%s".', $asset->to));
    }
};
