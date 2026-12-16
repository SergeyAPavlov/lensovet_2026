<?php

declare(strict_types=1);

use ForkGen\Hook\FieldText;
use ForkGen\Log\Logger;

// Хук "field_text" (specs/spec.md, раздел 36.4): типографика текстовых полей.
//
// Хук получает сырой текст файла до правил формата, поэтому типографика не должна задевать
// разметку. Участки, где кавычка или дефис — часть кода, а не текста, маскируются и в
// заменах не участвуют: блоки ``` / ~~~, <pre>, <code>, <script>, <style>, HTML-комментарии
// и теги (вместе с атрибутами), адреса ссылок Markdown, голые URL и встроенный код `...`.
// Поля формата html (rubrics.html, body.html галерей) не меняются совсем.
//
// Замены две и обе консервативные:
//   * «пробел - пробел» -> «пробел — пробел»: «1990 - 1993» становится «1990 — 1993»,
//     дефисы внутри слов («кое-что», «из-за») и отступы списков не трогаются;
//   * парные лапки "..." -> «...» (вложенные — „...“); если лапок в поле нечётное число,
//     поле не меняется: пары не из чего собрать.
// Повторный прогон ничего не меняет: лапок и « - » в результате уже нет.

$mask = static function (string $pattern, string $text, array &$saved): string {
    return (string) preg_replace_callback(
        $pattern,
        static function (array $match) use (&$saved): string {
            $saved[] = $match[0];

            return "\x01" . (count($saved) - 1) . "\x02";
        },
        $text,
    );
};

$restore = static function (string $text, array $saved): string {
    return (string) preg_replace_callback(
        '~\x01(\d+)\x02~',
        static function (array $match) use ($saved): string {
            return $saved[(int) $match[1]] ?? $match[0];
        },
        $text,
    );
};

// Парные лапки: «...» на верхнем уровне, „...“ внутри них. Направление определяется по
// соседним символам, а в спорных местах — по глубине вложенности.
$quotes = static function (string $text): string {
    if (substr_count($text, '"') % 2 !== 0) {
        return $text;
    }

    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);

    if ($chars === false) {
        return $text;
    }

    $out = '';
    $depth = 0;
    $count = count($chars);

    for ($i = 0; $i < $count; $i++) {
        $char = $chars[$i];

        if ($char !== '"') {
            $out .= $char;
            continue;
        }

        $prev = $i > 0 ? $chars[$i - 1] : '';
        $next = $i + 1 < $count ? $chars[$i + 1] : '';

        $beforeOpening = $prev === '' || strpos(" \t\r\n([{«„—–-\x02", $prev) !== false;
        $afterClosing = $next === '' || strpos(" \t\r\n.,;:!?)]}»“\x01", $next) !== false;

        if ($beforeOpening && $next !== '' && strpos(" \t\r\n", $next) === false) {
            $opening = true;
        } elseif ($afterClosing && !$beforeOpening) {
            $opening = false;
        } else {
            $opening = $depth === 0;
        }

        if ($opening) {
            $out .= $depth === 0 ? '«' : '„';
            $depth++;
        } else {
            $depth = max(0, $depth - 1);
            $out .= $depth === 0 ? '»' : '“';
        }
    }

    return $out;
};

return static function (FieldText $field, Logger $logger) use ($mask, $restore, $quotes): string {
    if ($field->format === 'html') {
        return $field->text;
    }

    $text = $field->text;

    if (strpos($text, '"') === false && strpos($text, ' - ') === false) {
        return $text;
    }

    $saved = [];

    $text = $mask('#(?ms)^[ \t]*(`{3,}|~{3,}).*?(?:^[ \t]*\1|\z)#', $text, $saved);
    $text = $mask('#<(pre|code|script|style)\b[^>]*>.*?</\1\s*>#is', $text, $saved);
    $text = $mask('#<!--.*?-->#s', $text, $saved);
    $text = $mask('#<[^>]*>#s', $text, $saved);
    $text = $mask('#\]\([^)\n]*\)#', $text, $saved);
    $text = $mask('#https?://[^\s<>"\'()\[\]]+#', $text, $saved);
    $text = $mask('#`[^`\n]*`#', $text, $saved);

    $text = (string) preg_replace('#(?<![ \t\r\n]) - #', ' — ', $text);
    $text = $quotes($text);

    return $restore($text, $saved);
};
