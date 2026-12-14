<?php

declare(strict_types=1);

// Разовая утилита переноса архива старого сайта (Drupal 6) в контент генератора
// (specs/spec.md, разделы 3, 26). Не часть сборки: читает materials/*.sql|*.xml,
// пишет отчёт в var/, после утверждения карты рубрик — контент в site/content.
//
//   php tools/import-drupal.php --report            # только чтение и отчёт (режим по умолчанию)
//   php tools/import-drupal.php --report --out=var/x.md
//   php tools/import-drupal.php --write             # отчёт + контент в site/content
//
// Согласованные решения по контенту:
//   - даты из базы не переносим: у материалов нет поля date, порядок задаёт node_id = nid;
//   - рубрики — теги, дочернему дописывается родитель («ВДК, Протоколы»);
//   - дубли терминов разводятся уточнением («Юбилейное заседание 2005/2010»);
//   - узлы типа page уходят в общий маршрут /info/*, восемь биографий (BIO_PAGE_NIDS) —
//     в /bio/*, image и forum откладываются;
//   - фотогалереи 24/25/26 утилита не импортирует: их снимки перенесены вручную
//     в site/content/gallery (раздел 5.12), а в текстах вместо <img> стоит заглушка
//     <div class="note">.

const ROOT = __DIR__ . '/..';

const SOURCES = [
    'sql'    => 'materials/lensovet_sql.sql',      // последняя выгрузка, главный источник
    'sql2'   => 'materials/lensovet_node_1.sql',   // вторая выгрузка той же таблицы, контроль
    'xml'    => 'materials/lensovet.export.xml',   // более старая выгрузка, контроль
];

// Карта «nid → маршрут» прошлого запуска --write: по ней повторный запуск находит свои
// каталоги и не плодит дубли со суффиксом. Файл скрытый, генератор его не читает.
const IMPORT_MANIFEST = 'site/content/.import.json';

// Словаря vocabulary в дампе нет: имена выведены по составу терминов.
const VOCABULARIES = [
    1 => 'Темы',
    2 => 'Фотогалереи',
    3 => 'Депутаты',
    4 => 'Дискуссия',
];

// Фотогалереи-альбомы: в них только снимки, а сами файлы лежат на lensovet.su и в комплекте
// отсутствуют. Утилита их не импортирует — альбомы добавлены вручную в /gallery/ (раздел 5.12).
const DEFERRED_GALLERIES = [24, 25, 26];

// Восемь страниц Drupal — биографии депутатов. После выделения раздела /bio/ они живут
// в site/content/bio, остальные page-узлы (служебные) — в site/content/info.
const BIO_PAGE_NIDS = [33, 34, 35, 42, 43, 44, 45, 118];


$options = parseOptions($argv ?? []);
$out     = [];

// ── Разбор дампа ─────────────────────────────────────────────────────────────

/**
 * Читает все INSERT-кортежи перечисленных таблиц. Разметка в дампе машинная:
 * строки в кавычках с экранированием обратной косой, `\r\n` записаны литералами.
 *
 * @param  list<string> $tables
 * @return array<string, list<array<string, int|string|null>>>
 */
function parseInserts(string $sql, array $tables): array
{
    $result = [];

    foreach ($tables as $table) {
        $needle = 'INSERT INTO `' . $table . '`';
        $pos    = 0;

        while (($start = strpos($sql, $needle, $pos)) !== false) {
            $open  = strpos($sql, '(', $start + strlen($needle));
            $close = strpos($sql, ')', $open);
            $cols  = array_map(
                static fn (string $c): string => trim($c, " `\t\r\n"),
                explode(',', substr($sql, $open + 1, $close - $open - 1)),
            );

            $valuesAt = strpos($sql, 'VALUES', $close);
            $i        = $valuesAt + 6;
            $length   = strlen($sql);

            while ($i < $length) {
                $i = skipBlank($sql, $i);

                if ($i >= $length || $sql[$i] !== '(') {
                    break;
                }

                $i++;
                $values = [];

                while ($i < $length) {
                    $i = skipBlank($sql, $i);

                    if ($sql[$i] === "'") {
                        [$value, $i] = readQuoted($sql, $i + 1);
                        $values[]    = $value;
                    } elseif (strtoupper(substr($sql, $i, 4)) === 'NULL') {
                        $values[] = null;
                        $i += 4;
                    } else {
                        $from = $i;

                        while ($i < $length && $sql[$i] !== ',' && $sql[$i] !== ')') {
                            $i++;
                        }

                        $raw      = trim(substr($sql, $from, $i - $from));
                        $values[] = is_numeric($raw) ? $raw + 0 : $raw;
                    }

                    if ($i >= $length) {
                        break;
                    }

                    if ($sql[$i] === ',') {
                        $i++;
                        continue;
                    }

                    if ($sql[$i] === ')') {
                        $i++;
                        break;
                    }
                }

                if (count($cols) === count($values)) {
                    /** @var array<string, int|string|null> $row */
                    $row            = array_combine($cols, $values);
                    $result[$table][] = $row;
                }

                $next = skipBlank($sql, $i);

                if ($next >= $length || $sql[$next] !== ',') {
                    $i = $next;
                    break;
                }

                $i = $next + 1;
            }

            $pos = $i;
        }
    }

    return $result;
}

function skipBlank(string $sql, int $i): int
{
    $length = strlen($sql);

    while ($i < $length && strpos(" \t\r\n", $sql[$i]) !== false) {
        $i++;
    }

    return $i;
}

/**
 * Читает строковый литерал до закрывающей кавычки, разворачивая экранирование MySQL.
 *
 * @return array{0: string, 1: int} значение и позиция после закрывающей кавычки
 */
function readQuoted(string $sql, int $i): array
{
    $length = strlen($sql);
    $buffer = '';

    while ($i < $length) {
        $char = $sql[$i];

        if ($char === '\\') {
            $next   = $sql[$i + 1] ?? '';
            $buffer .= match ($next) {
                '0'     => "\x00",
                'n'     => "\n",
                'r'     => "\r",
                't'     => "\t",
                'Z'     => "\x1a",
                default => $next,
            };
            $i += 2;
            continue;
        }

        if ($char === "'") {
            if (($sql[$i + 1] ?? '') === "'") {
                $buffer .= "'";
                $i += 2;
                continue;
            }

            return [$buffer, $i + 1];
        }

        $buffer .= $char;
        $i++;
    }

    return [$buffer, $i];
}

// ── Параметры и источники ────────────────────────────────────────────────────

/** @param list<string> $argv @return array{mode: string, out: string} */
function parseOptions(array $argv): array
{
    $mode = 'report';
    $out  = 'var/import-report.md';

    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--write') {
            $mode = 'write';
        } elseif ($arg === '--report') {
            $mode = 'report';
        } elseif (str_starts_with($arg, '--out=')) {
            $out = substr($arg, 6);
        } else {
            fwrite(STDERR, "Неизвестный параметр: {$arg}\n");
            exit(2);
        }
    }

    return ['mode' => $mode, 'out' => $out];
}

function readSource(string $relative): string
{
    $path = ROOT . '/' . $relative;

    if (!is_file($path)) {
        fwrite(STDERR, "Нет файла: {$relative}\n");
        exit(1);
    }

    return (string) file_get_contents($path);
}

/**
 * Узлы из SQL: только поля, которые переносим. `created`/`changed` читаются ради отчёта,
 * `revisions` (страница правок Drupal) не нужен.
 *
 * @param  array<string, list<array<string, int|string|null>>> $dump
 * @return array<int, array<string, mixed>>
 */
function nodesFromSql(array $dump): array
{
    $nodes = [];

    foreach ($dump['node'] ?? [] as $row) {
        $nid           = (int) $row['nid'];
        $nodes[$nid]   = [
            'nid'     => $nid,
            'type'    => (string) $row['type'],
            'title'   => (string) $row['title'],
            'status'  => (int) $row['status'],
            'created' => (int) $row['created'],
            'changed' => (int) $row['changed'],
            'teaser'  => (string) $row['teaser'],
            'body'    => (string) $row['body'],
            'format'  => (int) $row['format'],
        ];
    }

    ksort($nodes);

    return $nodes;
}

/**
 * Узлы из XML-выгрузки. Файл записан в windows-1251, хотя объявляет utf-8:
 * перекодируем целиком до разбора. Тело и тизер там заэкранированы (`&lt;p&gt;`),
 * поэтому декодируем дважды — иначе сравнение с SQL даст ложные расхождения.
 *
 * @return array<int, array<string, string>>
 */
function nodesFromXml(string $raw): array
{
    $utf8 = mb_convert_encoding($raw, 'UTF-8', 'Windows-1251');
    // В выгрузке есть служебные символы (form feed и подобные) — XML 1.0 их запрещает.
    $utf8 = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', ' ', $utf8) ?? $utf8;
    $xml  = simplexml_load_string($utf8);

    if ($xml === false) {
        fwrite(STDERR, "XML не разобрался\n");
        exit(1);
    }

    $nodes = [];

    foreach ($xml->node as $node) {
        $nid         = (int) $node['nid'];
        $nodes[$nid] = [
            'type'   => (string) $node['type'],
            'title'  => decodeXml((string) $node->title),
            'teaser' => decodeXml((string) $node->teaser),
            'body'   => decodeXml((string) $node->body),
        ];
    }

    ksort($nodes);

    return $nodes;
}

function decodeXml(string $value): string
{
    return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

// ── Текст ────────────────────────────────────────────────────────────────────

function plainText(string $html): string
{
    $text = str_replace(["\r\n", '<br>', '<br/>', '<br />'], ["\n", ' ', ' ', ' '], $html);
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text;

    return trim($text);
}

/**
 * Таблица транслита: одна для слагов материалов и значений коллекций. Ключи — строчная
 * кириллица; вызывающий код сначала приводит значение к нижнему регистру.
 *
 * @return array<string, string>
 */
function translitMap(): array
{
    return [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'j', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shh', 'ъ' => '',
        'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'ju', 'я' => 'ja',
    ];
}

/** Слаг каталога материала: в site/content принята латиница (charter, vdk-protocols). */
function translit(string $title): string
{
    $slug = mb_strtolower($title, 'UTF-8');
    $slug = strtr($slug, translitMap());
    $slug = preg_replace('/[^a-z0-9]+/u', '-', $slug) ?? '';
    $slug = trim($slug, '-');

    if ($slug === '') {
        return 'material';
    }

    // Каталог контента не может начинаться с цифры (specs/spec.md 3.1).
    if (preg_match('/^\d/', $slug) === 1) {
        $slug = 'm-' . $slug;
    }

    // Длинный заголовок режем по границе слова, а не посреди слова.
    if (strlen($slug) > 60) {
        $slug = substr($slug, 0, 60);
        $cut  = strrpos($slug, '-');

        if ($cut !== false && $cut >= 20) {
            $slug = substr($slug, 0, $cut);
        }
    }

    return $slug;
}

function typeLabel(string $type): string
{
    return match ($type) {
        'story' => 'материал',
        'page'  => 'страница',
        'image' => 'изображение',
        'forum' => 'форум',
        default => $type,
    };
}

function shortDate(int $timestamp): string
{
    return $timestamp > 0 ? date('Y-m-d', $timestamp) : '—';
}

function cut(string $text, int $limit): string
{
    $text = plainText($text);

    return mb_strlen($text, 'UTF-8') <= $limit
        ? $text
        : mb_substr($text, 0, $limit - 1, 'UTF-8') . '…';
}

/** Ячейка markdown-таблицы: вертикальная черта и переводы строк ломают разметку. */
function cell(string $text): string
{
    return str_replace(['|', "\n", "\r"], ['\\|', ' ', ''], trim($text));
}

/** Русская форма числительного: plural(5, ['узел', 'узла', 'узлов']) → 'узлов'. */
function plural(int $count, array $forms): string
{
    $tail  = abs($count) % 100;
    $last  = $tail % 10;

    if ($tail > 10 && $tail < 20) {
        return $forms[2];
    }

    return match ($last) {
        1       => $forms[0],
        2, 3, 4 => $forms[1],
        default => $forms[2],
    };
}

// ── Термины и рубрики ────────────────────────────────────────────────────────

/**
 * Термины с частотой использования. Имя термина в словаре «Темы» не уникально
 * («Публикации» tid 6 и 15, «Юбилейное заседание» tid 4 и 55), поэтому строится
 * отдельная таблица отображаемых имён: дубль получает уточнение годом из родителя
 * или, если года нет, — именем родителя.
 *
 * @param  array<string, list<array<string, int|string|null>>> $dump
 * @return array<int, array{vid: int, name: string, parent: int, usage: int, tag: string, chain: list<string>}>
 */
function termMap(array $dump): array
{
    $terms = [];
    $usage = [];

    foreach ($dump['term_node'] ?? [] as $row) {
        $tid         = (int) $row['tid'];
        $usage[$tid] = ($usage[$tid] ?? 0) + 1;
    }

    $parents = [];

    foreach ($dump['term_hierarchy'] ?? [] as $row) {
        $parents[(int) $row['tid']] = (int) $row['parent'];
    }

    foreach ($dump['term_data'] ?? [] as $row) {
        $tid         = (int) $row['tid'];
        $terms[$tid] = [
            'vid'    => (int) $row['vid'],
            'name'   => (string) $row['name'],
            'parent' => $parents[$tid] ?? 0,
            'usage'  => $usage[$tid] ?? 0,
        ];
    }

    ksort($terms);

    // Группы одинаковых имён внутри словаря — кандидаты на уточнение.
    $groups = [];

    foreach ($terms as $tid => $term) {
        $groups[$term['vid'] . '|' . $term['name']][] = $tid;
    }

    $display = [];

    foreach ($groups as $group) {
        if (count($group) === 1) {
            $display[$group[0]] = $terms[$group[0]]['name'];
            continue;
        }

        foreach ($group as $tid) {
            $parentName = $terms[$terms[$tid]['parent']]['name'] ?? '';

            if ($parentName === '') {
                // Корневой термин из группы сохраняет имя как есть, уточняется только дубль.
                $display[$tid] = $terms[$tid]['name'];
                continue;
            }

            if (preg_match('/^Юбилей\s+(\d{4})$/u', $parentName, $match) === 1) {
                $display[$tid] = $terms[$tid]['name'] . ' ' . $match[1];
                continue;
            }

            $display[$tid] = $terms[$tid]['name'] . ' ' . $parentName;
        }
    }

    foreach ($terms as $tid => $term) {
        $chain   = [];
        $current = $tid;
        $guard   = 0;

        while ($current > 0 && $guard++ < 10) {
            $chain[] = $display[$current] ?? $terms[$current]['name'];
            $current = $terms[$current]['parent'] ?? 0;
        }

        $terms[$tid]['tag']   = $display[$tid];
        $terms[$tid]['chain'] = array_values(array_unique(array_reverse($chain)));
    }

    return $terms;
}

// ── Картинки, ссылки, тизеры ────────────────────────────────────────────────

/**
 * @param  array<int, array<string, mixed>> $nodes
 * @return array{total: int, files: array<string, array{count: int, nids: list<int>, alts: list<string>, captions: list<string>, linked: bool}>, noAlt: int, inLink: int}
 */
function imageReport(array $nodes): array
{
    $files  = [];
    $total  = 0;
    $noAlt  = 0;
    $inLink = 0;

    foreach ($nodes as $nid => $node) {
        $body = (string) $node['body'];

        if (preg_match_all('/<img\b[^>]*>/i', $body, $matches, PREG_OFFSET_CAPTURE) === 0) {
            continue;
        }

        foreach ($matches[0] as [$tag, $offset]) {
            $total++;
            $src   = attr($tag, 'src');
            $alt   = attr($tag, 'alt');
            $inTag = preg_match('/<a\b[^>]*>(?:(?!<\/a>).)*$/isu', substr($body, 0, $offset)) === 1;

            if ($alt === '') {
                $noAlt++;
            }

            if ($inTag) {
                $inLink++;
            }

            $key = $src === '' ? '(нет src)' : $src;

            if (!isset($files[$key])) {
                $files[$key] = ['count' => 0, 'nids' => [], 'alts' => [], 'captions' => [], 'linked' => false];
            }

            $files[$key]['count']++;
            $files[$key]['nids'][$nid] = $nid;

            if ($alt !== '' && !in_array($alt, $files[$key]['alts'], true)) {
                $files[$key]['alts'][] = $alt;
            }

            // Кадр внутри ссылки — это галерея: абзац вокруг общий для всех миниатюр,
            // подписью он не является, поэтому подпись берём только у свободных картинок.
            $caption = $inTag ? '' : captionAround($body, $offset);

            if ($caption !== '' && count($files[$key]['captions']) < 3 && !in_array($caption, $files[$key]['captions'], true)) {
                $files[$key]['captions'][] = $caption;
            }

            $files[$key]['linked'] = $files[$key]['linked'] || $inTag;
        }
    }

    return ['total' => $total, 'files' => $files, 'noAlt' => $noAlt, 'inLink' => $inLink];
}

function attr(string $tag, string $name): string
{
    if (preg_match('/\b' . preg_quote($name, '/') . '\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $m) !== 1) {
        return '';
    }

    return trim(($m[2] ?? '') . ($m[3] ?? '') . ($m[4] ?? ''));
}

/** Подпись, которую поставит конвертер: короткий абзац с единственной картинкой. */
function captionAround(string $body, int $offset): string
{
    $open  = strrpos(substr($body, 0, $offset), '<p');
    $start = $open === false ? $offset : $open;
    $close = strpos($body, '</p>', $offset);
    $end   = $close === false ? min(strlen($body), $offset + 400) : $close;
    $chunk = substr($body, $start, $end - $start);

    // Абзац с десятком миниатюр — не подпись, а тело галереи.
    if (preg_match_all('/<img\b/i', $chunk) !== 1) {
        return '';
    }

    $text = plainText($chunk);

    return mb_strlen($text, 'UTF-8') <= 120 ? $text : '';
}

/**
 * @param  array<int, array<string, mixed>> $nodes
 * @return array{total: int, nodeLinks: list<int>, termLinks: list<int>, files: list<string>, oldSite: list<string>, external: array<string, int>, other: list<string>, empty: int}
 */
function linkReport(array $nodes): array
{
    $result = [
        'total' => 0, 'nodeLinks' => [], 'termLinks' => [], 'files' => [],
        'oldSite' => [], 'external' => [], 'other' => [], 'empty' => 0, 'emptySamples' => [],
    ];

    foreach ($nodes as $node) {
        if (preg_match_all('/<a\b[^>]*>/i', (string) $node['body'], $matches) === 0) {
            continue;
        }

        foreach ($matches[0] as $tag) {
            $result['total']++;
            $href = attr($tag, 'href');

            if ($href === '') {
                $result['empty']++;

                if (count($result['emptySamples']) < 5) {
                    $result['emptySamples'][] = $tag;
                }

                continue;
            }

            // Вложения старого сайта: файл переносится в каталог записи, адрес — относительный.
            $path = stripHost($href);

            if (preg_match('~^/?files/(.+)$~', $path, $m) === 1) {
                $result['files'][$m[1]] = $m[1];
                continue;
            }

            if (preg_match('#/node/(\d+)#', $href, $m) === 1) {
                $result['nodeLinks'][(int) $m[1]] = (int) $m[1];
                continue;
            }

            if (preg_match('#/taxonomy/term/(\d+)#', $href, $m) === 1) {
                $result['termLinks'][(int) $m[1]] = (int) $m[1];
                continue;
            }

            if (preg_match('#^(?:https?:)?//(?:www\.)?lensovet#i', $href) === 1) {
                $result['oldSite'][$href] = $href;
                continue;
            }

            if (preg_match('#^(?:https?:)?//([^/]+)#i', $href, $m) === 1) {
                $host                    = strtolower($m[1]);
                $result['external'][$host] = ($result['external'][$host] ?? 0) + 1;
                continue;
            }

            if (str_starts_with($href, 'mailto:') || str_starts_with($href, '#')) {
                continue;
            }

            $result['other'][$href] = $href;
        }
    }

    $result['nodeLinks'] = array_values($result['nodeLinks']);
    $result['termLinks'] = array_values($result['termLinks']);
    $result['files']     = array_values($result['files']);
    $result['oldSite']   = array_values($result['oldSite']);
    $result['other']     = array_values($result['other']);
    arsort($result['external']);

    return $result;
}

/**
 * @param  array<int, array<string, mixed>> $nodes
 * @return array{empty: int, sameAsBody: int, noPeriod: int, long: int, avg: int}
 */
function teaserReport(array $nodes): array
{
    $result  = ['empty' => 0, 'sameAsBody' => 0, 'noPeriod' => 0, 'long' => 0, 'avg' => 0];
    $lengths = [];

    foreach ($nodes as $node) {
        $teaser = plainText((string) $node['teaser']);

        if ($teaser === '') {
            $result['empty']++;
            continue;
        }

        $lengths[] = mb_strlen($teaser, 'UTF-8');

        if ($teaser === plainText((string) $node['body'])) {
            $result['sameAsBody']++;
        }

        if (preg_match('/[.!?…:»"]$/u', $teaser) !== 1) {
            $result['noPeriod']++;
        }

        if (mb_strlen($teaser, 'UTF-8') > 300) {
            $result['long']++;
        }
    }

    $result['avg'] = $lengths === [] ? 0 : (int) round(array_sum($lengths) / count($lengths));

    return $result;
}

// ── Отчёт ────────────────────────────────────────────────────────────────────

/**
 * @param  array{nodes: array<int, array<string, mixed>>, dupe: array<int, array<string, mixed>>, xml: array<int, array<string, string>>, terms: array<int, array<string, mixed>>} $ctx
 */
function renderReport(array $ctx): string
{
    $sections = [
        reportSources($ctx),
        reportTypes($ctx),
        reportTerms($ctx),
        reportPages($ctx),
        reportImages($ctx),
        reportLinks($ctx),
        reportText($ctx),
        reportCompare($ctx),
        reportNext($ctx),
    ];

    return "# Отчёт импорта архива Ленсовета (Drupal 6 → site/content)\n\n"
        . 'Дата прогона: ' . date('Y-m-d H:i') . ' · режим: ' . match ($ctx['options']['mode']) {
            'write' => '**запись**, контент в `site/content` создан или обновлён.',
            default => '**только чтение**, в `site/content` ничего не записано.',
        }
        . "\n\n" . implode("\n", array_filter($sections)) . "\n";
}

/** @param array<string, mixed> $ctx */
function reportSources(array $ctx): string
{
    $nodes     = $ctx['nodes'];
    $dupe      = $ctx['dupe'];
    $xml       = $ctx['xml'];
    $onlySql   = array_values(array_diff(array_keys($nodes), array_keys($xml)));
    $onlyXml   = array_values(array_diff(array_keys($xml), array_keys($nodes)));
    $identical = 0;
    $differ    = [];

    foreach ($nodes as $nid => $node) {
        $other = $dupe[$nid] ?? null;

        if ($other !== null && $other['title'] === $node['title'] && $other['body'] === $node['body']) {
            $identical++;
        } else {
            $differ[] = $nid;
        }
    }

    $lines   = [];
    $lines[] = '## 1. Источники';
    $lines[] = '';
    $lines[] = '| Файл | Узлов | Роль |';
    $lines[] = '|---|---|---|';
    $lines[] = sprintf('| `%s` | %d | главный: последняя выгрузка (14.03.2020), UTF-8 |', SOURCES['sql'], count($nodes));
    $lines[] = sprintf('| `%s` | %d | контроль: та же таблица, снята 13.03.2020 |', SOURCES['sql2'], count($dupe));
    $lines[] = sprintf('| `%s` | %d | контроль: узлы от 11.03.2020, байты windows-1251 |', SOURCES['xml'], count($xml));
    $lines[] = '';
    $lines[] = sprintf(
        'Два SQL-дампа совпадают по заголовку и телу у %d из %d узлов%s.',
        $identical,
        count($nodes),
        $differ === [] ? ' — это буквально одна и та же таблица' : '; расходятся nid ' . implode(', ', $differ),
    );
    $lines[] = sprintf(
        'В XML нет %d %s из %d: `%s` — они есть только в SQL.',
        count($onlySql),
        plural(count($onlySql), ['узла', 'узлов', 'узлов']),
        count($nodes),
        implode('`, `', $onlySql),
    );
    $lines[] = $onlyXml === []
        ? 'Узлов, которые есть только в XML, нет: SQL — надмножество.'
        : 'Есть только в XML: `' . implode('`, `', $onlyXml) . '`.';
    $lines[] = '';

    return implode("\n", $lines);
}

/** @param array<string, mixed> $ctx */
function reportTypes(array $ctx): string
{
    $nodes   = $ctx['nodes'];
    $byType  = [];
    $hidden  = [];
    $empty   = [];
    $formats = [];

    foreach ($nodes as $nid => $node) {
        $type             = (string) $node['type'];
        $byType[$type]    = ($byType[$type] ?? 0) + 1;
        $format           = (int) $node['format'];
        $formats[$format] = ($formats[$format] ?? 0) + 1;

        if ((int) $node['status'] === 0) {
            $hidden[] = $nid;
        }

        if (trim((string) $node['body']) === '') {
            $empty[] = $nid;
        }
    }

    arsort($byType);

    $dest = [
        'story' => '`site/content/news/<слаг>/` — материал',
        'page'  => '`site/content/bio/<слаг>/` — биография депутата, `site/content/info/<слаг>/` — служебная страница',
        'image' => 'отложено (фотогалереи)',
        'forum' => 'отложено (форума на сайте нет)',
    ];

    $lines   = [];
    $lines[] = '## 2. Типы узлов';
    $lines[] = '';
    $lines[] = '| Тип | Что это | Узлов | Куда идёт |';
    $lines[] = '|---|---|---|---|';

    foreach ($byType as $type => $count) {
        $lines[] = sprintf('| `%s` | %s | %d | %s |', $type, typeLabel((string) $type), $count, $dest[$type] ?? '—');
    }

    ksort($formats);

    $lines[] = '';
    $lines[] = sprintf(
        'Снято с публикации (`status = 0`): %d%s.',
        count($hidden),
        $hidden === [] ? '' : ' — nid ' . implode(', ', $hidden),
    );

    foreach ($hidden as $nid) {
        $lines[] = sprintf(
            'nid %d — `%s` «%s», последняя правка %s: снят сознательно, в перенос по умолчанию не входит.',
            $nid,
            (string) $nodes[$nid]['type'],
            cell((string) $nodes[$nid]['title']),
            shortDate((int) $nodes[$nid]['changed']),
        );
    }

    $emptyTypes = [];

    foreach ($empty as $nid) {
        $type              = (string) $nodes[$nid]['type'];
        $emptyTypes[$type] = ($emptyTypes[$type] ?? 0) + 1;
    }

    $emptyDetail = [];

    foreach ($emptyTypes as $type => $count) {
        $emptyDetail[] = sprintf('`%s` — %d', $type, $count);
    }

    $lines[] = sprintf(
        'Пустое тело: %d%s.',
        count($empty),
        $empty === [] ? '' : ' — nid ' . implode(', ', $empty) . ' (' . implode(', ', $emptyDetail) . ')',
    );

    $formatList = [];

    foreach ($formats as $format => $count) {
        $formatList[] = sprintf('%d — %d', $format, $count);
    }

    $lines[] = 'Формат ввода Drupal (`format`): ' . implode(', ', $formatList) . '.';
    $lines[] = '';

    return implode("\n", $lines);
}

/** @param array<string, mixed> $ctx */
function reportTerms(array $ctx): string
{
    /** @var array<int, array<string, mixed>> $terms */
    $terms = $ctx['terms'];
    $lines = [];
    $lines[] = '## 3. Рубрики → теги';
    $lines[] = '';
    $lines[] = 'Словаря `vocabulary` в дампе нет, имена словарей выведены по составу терминов.';
    $lines[] = 'Цепочка — то, что попадёт в `tags.md`: родитель и есть раздел, поэтому';
    $lines[] = 'дочерним он дописывается автоматически.';
    $lines[] = '';
    $lines[] = '| tid | Словарь | Имя | Родитель | Записей | Теги в `tags.md` |';
    $lines[] = '|---|---|---|---|---|---|';

    foreach ($terms as $tid => $term) {
        if ((int) $term['vid'] !== 1) {
            continue;
        }

        $parent  = (int) $term['parent'];
        $lines[] = sprintf(
            '| %d | %s | %s | %s | %d | %s |',
            $tid,
            VOCABULARIES[1],
            cell((string) $term['name']),
            $parent === 0 ? '—' : cell((string) ($terms[$parent]['name'] ?? '?')),
            (int) $term['usage'],
            cell(implode(', ', $term['chain'])),
        );
    }

    $tags = [];

    foreach ($terms as $term) {
        if ((int) $term['vid'] === 1) {
            foreach ($term['chain'] as $name) {
                $tags[$name] = $name;
            }
        }
    }

    $renamed = [];

    foreach ($terms as $tid => $term) {
        if ((int) $term['vid'] === 1 && $term['tag'] !== $term['name']) {
            $renamed[] = sprintf('tid %d «%s» → «%s»', $tid, $term['name'], $term['tag']);
        }
    }

    $lines[] = '';
    $lines[] = sprintf(
        'После переноса в коллекции `tags` окажется **%d %s**.',
        count($tags),
        plural(count($tags), ['значение', 'значения', 'значений']),
    );
    $lines[] = $renamed === []
        ? 'Дублей имён нет.'
        : 'Дубли разведены уточнением: ' . implode('; ', $renamed) . '.';
    $lines[] = '';
    $deferred = [];

    foreach ([2, 3, 4] as $vid) {
        $count = 0;
        $used  = 0;

        foreach ($terms as $term) {
            if ((int) $term['vid'] === $vid) {
                $count++;
                $used += (int) $term['usage'] > 0 ? 1 : 0;
            }
        }

        $deferred[] = sprintf(
            '%s — %d %s, с записями %d',
            VOCABULARIES[$vid],
            $count,
            plural($count, ['термин', 'термина', 'терминов']),
            $used,
        );
    }

    $lines[] = 'Отложено по вашему решению: ' . implode('; ', $deferred) . '.';
    $lines[] = '';

    return implode("\n", $lines);
}

/** @param array<string, mixed> $ctx */
function reportPages(array $ctx): string
{
    $nodes = $ctx['nodes'];
    $lines = [];
    $lines[] = '## 4. Страницы (type = page) → `/info/*`';
    $lines[] = '';
    $lines[] = '| nid | Заголовок | Знаков в теле | Слаг |';
    $lines[] = '|---|---|---|---|';

    foreach ($nodes as $nid => $node) {
        if ((string) $node['type'] !== 'page') {
            continue;
        }

        $lines[] = sprintf(
            '| %d | %s | %d | `%s` |',
            $nid,
            cell((string) $node['title']),
            mb_strlen(plainText((string) $node['body']), 'UTF-8'),
            translit((string) $node['title']),
        );
    }

    $bio    = [];
    $others = [];

    foreach ($nodes as $nid => $node) {
        if ((string) $node['type'] !== 'page') {
            continue;
        }

        $title = trim((string) $node['title']);

        if (preg_match('/^(?:[А-ЯЁ]{3,}\s+[А-ЯЁ][а-яё]+|[А-ЯЁ][а-яё]+\s+[А-ЯЁ][а-яё]+\s+[А-ЯЁ][а-яё]+)/u', $title) === 1) {
            $bio[] = $nid;
        } else {
            $others[] = '«' . $title . '»';
        }
    }

    $lines[] = '';
    $lines[] = sprintf(
        'Из %d страниц %d — биографии депутатов (nid %s). Словарь «Депутаты» отложен,',
        count($bio) + count($others),
        count($bio),
        implode(', ', $bio),
    );
    $lines[] = 'но сами страницы — не галереи, поэтому переносятся общим маршрутом `/info/*`.';
    $lines[] = 'Остальные страницы: ' . implode(', ', $others) . '.';
    $lines[] = '';

    return implode("\n", $lines);
}

/** @param array<string, mixed> $ctx */
function reportImages(array $ctx): string
{
    /** @var array<int, array<string, mixed>> $nodes */
    $nodes  = $ctx['nodes'];
    $report = imageReport($nodes);
    $files  = $report['files'];
    uasort($files, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);

    $lines   = [];
    $lines[] = '## 5. Фотографии: заглушки вместо снимков';
    $lines[] = '';
    $lines[] = sprintf(
        'Тегов `<img>` в телах: **%d**, уникальных адресов: **%d**, без `alt`: **%d**, внутри ссылки `<a>`: **%d**.',
        $report['total'],
        count($files),
        $report['noAlt'],
        $report['inLink'],
    );
    $lines[] = '';
    $lines[] = 'Самих файлов нет ни в выгрузке, ни на диске: фотографии остались на сайте';
    $lines[] = '`http://lensovet.su/`. Утилита снимки не скачивает, а галереи 24/25/26 перенесены';
    $lines[] = 'вручную в `/gallery/` (раздел 5.12), поэтому вместо каждой картинки в тело идёт';
    $lines[] = 'заглушка, а не `<img>` на несуществующий файл.';
    $lines[] = '';
    $lines[] = 'Картинка внутри ссылки — это миниатюра галереи: `<a href="/images/x.JPG"><img src="/images/x/th/x.JPG"></a>.';
    $lines[] = 'Пара «ссылка + миниатюра» заменяется **одной** заглушкой с адресом полного кадра:';
    $lines[] = 'иначе на странице остались бы ссылки в пустоту и двойной счёт снимков.';
    $lines[] = 'У галерейных кадров подписи нет (абзац вокруг общий для десятка миниатюр),';
    $lines[] = 'поэтому заглушка называет только файл — подпись допишется, когда появятся фотографии.';
    $lines[] = '';
    $lines[] = 'В самом дампе `<img>` больше: 358 вхождений, ещё 30 лежат в колонке `revisions`';
    $lines[] = '(история правок Drupal) — она не переносится.';
    $lines[] = '';
    $lines[] = 'Вместо каждой картинки в тело идёт заглушка, единая точка поиска — `Фотография отсутствует`:';
    $lines[] = '';
    $lines[] = '```html';
    $lines[] = '<div class="note"><p>Фотография отсутствует. Файл: <code>/images/0404/IMG_2042w.jpg</code>.</p></div>';
    $lines[] = '```';
    $lines[] = '';
    $lines[] = 'Это HTML, а не fenced div `::: note`: генератор читает fenced div как поле,';
    $lines[] = 'и вторая заметка в том же теле упала бы с `Duplicate field "note"`.';
    $lines[] = '';
    $perNode = [];

    foreach ($nodes as $nid => $node) {
        $count = preg_match_all('/<img\b/i', (string) $node['body']);

        if ($count > 0) {
            $perNode[$nid] = $count;
        }
    }

    arsort($perNode);

    $lines[] = '| nid | Материал | Картинок | Знаков текста |';
    $lines[] = '|---|---|---|---|';

    $shown = 0;

    foreach ($perNode as $nid => $count) {
        if ($shown++ >= 15) {
            break;
        }

        $lines[] = sprintf(
            '| %d | %s | %d | %d |',
            $nid,
            cell(cut((string) $nodes[$nid]['title'], 70)),
            $count,
            mb_strlen(plainText((string) $nodes[$nid]['body']), 'UTF-8'),
        );
    }

    if (count($perNode) > 15) {
        $lines[] = sprintf(
            '| … ещё %d %s | | | |',
            count($perNode) - 15,
            plural(count($perNode) - 15, ['материал', 'материала', 'материалов']),
        );
    }

    $galleryOnly  = [];
    $galleryCount = 0;

    foreach ($perNode as $nid => $count) {
        if ($count >= 20 && mb_strlen(plainText((string) $nodes[$nid]['body']), 'UTF-8') < 600) {
            $galleryOnly[] = $nid;
            $galleryCount += $count;
        }
    }

    $lines[] = '';

    if ($galleryOnly !== []) {
        $lines[] = sprintf(
            'Материалы `%s` — чистые фотогалереи: %d из %d картинок при тексте короче 600 знаков.',
            implode('`, `', $galleryOnly),
            $galleryCount,
            $report['total'],
        );
        $lines[] = 'Они **отложены целиком** вместе с фотографиями: переносить в них нечего, кроме снимков,';
        $lines[] = 'а снимки лежат на `lensovet.su`. Остальные материалы получат заглушки вместо своих картинок.';
        $lines[] = '';
    }
    $lines[] = '| Файл | Раз | Материалы (nid) | alt | Подпись из абзаца |';
    $lines[] = '|---|---|---|---|---|';

    $shown = 0;

    foreach ($files as $src => $file) {
        if ($shown++ >= 40) {
            break;
        }

        $lines[] = sprintf(
            '| %s | %d | %s%s | %s | %s |',
            cell('`' . $src . '`'),
            $file['count'],
            implode(', ', array_slice(array_values($file['nids']), 0, 5)),
            count($file['nids']) > 5 ? ', …' : '',
            $file['alts'] === [] ? '—' : cell(cut(implode(' / ', $file['alts']), 60)),
            $file['captions'] === [] ? '—' : cell((string) $file['captions'][0]),
        );
    }

    if (count($files) > 40) {
        $lines[] = sprintf('| … ещё %d адресов | | | | |', count($files) - 40);
    }

    $lines[] = '';

    return implode("\n", $lines);
}

/** @param array<string, mixed> $ctx */
function reportLinks(array $ctx): string
{
    /** @var array<int, array<string, mixed>> $nodes */
    $nodes         = $ctx['nodes'];
    /** @var array<int, array<string, mixed>> $terms */
    $terms         = $ctx['terms'];
    $report        = linkReport($nodes);
    $unknownNodes  = array_values(array_diff($report['nodeLinks'], array_keys($nodes)));
    $unknownTerms  = array_values(array_diff($report['termLinks'], array_keys($terms)));

    $lines   = [];
    $lines[] = '## 6. Ссылки в текстах';
    $lines[] = '';
    $lines[] = sprintf('Всего `<a>`: %d, из них без `href`: %d.', $report['total'], $report['empty']);

    if ($report['emptySamples'] !== []) {
        $lines[] = 'Без `href` — это якоря и остатки разметки, тег снимается, текст остаётся: `'
            . implode('`, `', $report['emptySamples']) . '`.';
    }
    $lines[] = sprintf(
        'Внутренние на узлы (`/node/<nid>`): %d уникальных целей%s.',
        count($report['nodeLinks']),
        $unknownNodes === [] ? ' — все узлы есть в базе' : '; **нет в базе: ' . implode(', ', $unknownNodes) . '**',
    );
    $lines[] = sprintf(
        'Внутренние на термины (`/taxonomy/term/<tid>`): %d %s%s.',
        count($report['termLinks']),
        plural(count($report['termLinks']), ['цель', 'цели', 'целей']),
        $unknownTerms === [] ? ' — все термины есть в базе' : '; нет в базе: ' . implode(', ', $unknownTerms),
    );
    $lines[] = sprintf(
        'Ссылки на старый сайт (`lensovet.*`): %d%s.',
        count($report['oldSite']),
        $report['oldSite'] === [] ? '' : ' — ' . '`' . implode('`, `', array_slice($report['oldSite'], 0, 5)) . '`',
    );
    $lines[] = sprintf(
        'Вложения старого сайта (`/files/`): %d%s.',
        count($report['files']),
        $report['files'] === [] ? '' : ' — `' . implode('`, `', $report['files'])
            . '`; файл кладётся в каталог записи, ссылка переписывается в относительную',
    );
    $lines[] = sprintf(
        'Прочие относительные: %d%s.',
        count($report['other']),
        $report['other'] === [] ? '' : ' — `' . implode('`, `', array_slice($report['other'], 0, 8)) . '`',
    );
    $lines[] = '';

    if ($report['external'] !== []) {
        $lines[] = '| Внешний домен | Ссылок |';
        $lines[] = '|---|---|';

        $shown = 0;

        foreach ($report['external'] as $host => $count) {
            if ($shown++ >= 15) {
                break;
            }

            $lines[] = sprintf('| %s | %d |', cell((string) $host), $count);
        }

        $lines[] = '';
    }

    return implode("\n", $lines);
}

/** @param array<string, mixed> $ctx */
function reportText(array $ctx): string
{
    /** @var array<int, array<string, mixed>> $nodes */
    $nodes   = $ctx['nodes'];
    $teasers = teaserReport($nodes);
    $tags    = [];
    $nbsp    = 0;
    $crlf    = 0;
    $broken  = 0;
    $spaced  = 0;

    foreach ($nodes as $node) {
        $body    = (string) $node['body'];
        $nbsp   += substr_count($body, '&nbsp;');
        $crlf   += substr_count($body, "\r\n") > 0 ? 1 : 0;
        $broken += preg_match_all('/(?<=[а-яё])Р/u', $body);
        $spaced += preg_match_all('/(?<=[а-яё] )Р(?=[а-яё])/u', $body);

        if (preg_match_all('/<\/?([a-z][a-z0-9]*)/i', $body, $matches) > 0) {
            foreach ($matches[1] as $tag) {
                $tag          = strtolower((string) $tag);
                $tags[$tag]   = ($tags[$tag] ?? 0) + 1;
            }
        }
    }

    arsort($tags);
    $pairs = [];

    foreach (array_slice($tags, 0, 20, true) as $tag => $count) {
        $pairs[] = sprintf('`%s` %d', $tag, $count);
    }

    $lines   = [];
    $lines[] = '## 7. Тизеры и разметка тел';
    $lines[] = '';
    $lines[] = sprintf(
        'Тизеры: пустых %d, совпадают с телом целиком %d, без завершающей точки %d, длиннее 300 знаков %d, средняя длина %d знаков.',
        $teasers['empty'],
        $teasers['sameAsBody'],
        $teasers['noPeriod'],
        $teasers['long'],
        $teasers['avg'],
    );
    $lines[] = 'Пустой тизер в карточке ленты даст пустое место, поэтому для таких материалов';
    $lines[] = 'тизер собирается из первого абзаца тела (до 280 знаков), как и тизер длиннее 280.';
    $lines[] = '';
    $lines[] = 'Теги в телах (открывающие и закрывающие): ' . implode(', ', $pairs) . '.';
    $lines[] = sprintf('`&nbsp;` — %d, тел с CRLF — %d (переводы строк разворачиваются в LF).', $nbsp, $crlf);
    $lines[] = '';
    $lines[] = sprintf(
        'Дефект выгрузки: знак вопроса стал буквой `Р` («построитьРГде»). Случаев, где `Р` стоит вплотную после строчной буквы, — **%d**:',
        $broken,
    );
    $lines[] = sprintf(
        'при записи они починятся в `? `. Ещё %d вида « Р» («истину Рдепутаты») неотличимы от обычных слов',
        $spaced,
    );
    $lines[] = 'на `Р` («в России», «Аркадия Райкина»), поэтому остаются как есть — это правка руками по тексту.';
    $lines[] = '';

    return implode("\n", $lines);
}

/** @param array<string, mixed> $ctx */
function reportCompare(array $ctx): string
{
    /** @var array<int, array<string, mixed>> $nodes */
    $nodes = $ctx['nodes'];
    /** @var array<int, array<string, string>> $xml */
    $xml   = $ctx['xml'];
    $common   = array_values(array_intersect(array_keys($nodes), array_keys($xml)));
    $titleDif = [];
    $bodyDif  = [];
    $teasDif  = [];

    foreach ($common as $nid) {
        if (plainText((string) $nodes[$nid]['title']) !== plainText($xml[$nid]['title'])) {
            $titleDif[] = $nid;
        }

        if (plainText((string) $nodes[$nid]['body']) !== plainText($xml[$nid]['body'])) {
            $bodyDif[$nid] = mb_strlen(plainText((string) $nodes[$nid]['body']), 'UTF-8')
                - mb_strlen(plainText($xml[$nid]['body']), 'UTF-8');
        }

        if (trim($xml[$nid]['teaser']) !== ''
            && plainText((string) $nodes[$nid]['teaser']) !== plainText($xml[$nid]['teaser'])) {
            $teasDif[] = $nid;
        }
    }

    $lines   = [];
    $lines[] = '## 8. Сверка XML и SQL по общим узлам';
    $lines[] = '';
    $lines[] = sprintf('Общих узлов: %d. Сравнение по тексту без разметки.', count($common));
    $lines[] = '';
    $lines[] = '| Поле | Расхождений | nid |';
    $lines[] = '|---|---|---|';
    $lines[] = sprintf(
        '| Заголовок | %d | %s |',
        count($titleDif),
        $titleDif === [] ? '—' : implode(', ', array_slice($titleDif, 0, 12)),
    );
    $lines[] = sprintf(
        '| Тизер (где в XML непустой) | %d | %s |',
        count($teasDif),
        $teasDif === [] ? '—' : implode(', ', array_slice($teasDif, 0, 12)),
    );
    $lines[] = sprintf(
        '| Тело | %d | %s |',
        count($bodyDif),
        $bodyDif === [] ? '—' : implode(', ', array_slice(array_keys($bodyDif), 0, 12)),
    );
    $lines[] = '';

    // Причина расхождений — порча текста при XML-выгрузке: часть букв заменена на «??».
    $lossy      = [];
    $lossyTotal = 0;
    $lossyTitle = 0;

    foreach ($xml as $nid => $node) {
        $count = substr_count($node['teaser'] . ' ' . $node['body'], '??');

        if ($count > 0) {
            $lossy[$nid] = $count;
            $lossyTotal += $count;
        }

        if (str_contains($node['title'], '??')) {
            $lossyTitle++;
        }
    }

    $explained   = count(array_intersect(array_keys($bodyDif), array_keys($lossy)));
    $unexplained = array_values(array_diff(array_keys($bodyDif), array_keys($lossy)));
    $examples    = [];

    foreach (array_slice($lossy, 0, 5, true) as $nid => $count) {
        $examples[] = sprintf('nid %d — %d', $nid, $count);
    }

    $sqlLossy = 0;

    foreach ($nodes as $node) {
        $sqlLossy += substr_count((string) $node['title'] . ' ' . (string) $node['teaser'] . ' ' . (string) $node['body'], '??');
    }

    $lines[] = sprintf(
        'В %d из %d узлов XML буквы заменены на «??», всего %d %s (%s).',
        count($lossy),
        count($xml),
        $lossyTotal,
        plural($lossyTotal, ['место', 'места', 'мест']),
        implode(', ', $examples),
    );
    $lines[] = 'Пример: в XML «ПОЛОЖЕН??Е» там, где в базе «ПОЛОЖЕНИЕ».';
    $lines[] = $lossyTitle === count($titleDif)
        ? sprintf('Заголовков с «??» в XML: %d — столько же заголовков расходятся с базой.', $lossyTitle)
        : sprintf('Заголовков с «??» в XML: %d, расхождений заголовков с базой: %d.', $lossyTitle, count($titleDif));
    $lines[] = sprintf(
        'Потерей букв объясняются %d из %d расхождений тела%s.',
        $explained,
        count($bodyDif),
        $unexplained === [] ? '' : '; остальные ' . count($unexplained) . ': `' . implode('`, `', $unexplained) . '`',
    );
    $lines[] = '';
    $lines[] = 'Вывод: XML годится только для сверки состава узлов, тексты берутся из SQL:';
    $lines[] = sprintf('последовательностей «??» в SQL %d, то есть потерь нет вовсе.', $sqlLossy);
    $lines[] = '';

    return implode("\n", $lines);
}

/** @param array<string, mixed> $ctx */
function reportNext(array $ctx): string
{
    /** @var array<int, array<string, mixed>> $nodes */
    $nodes   = $ctx['nodes'];
    $slugs   = [];
    $collide = [];
    $empty   = [];

    foreach ($nodes as $nid => $node) {
        $title = plainText((string) $node['title']);

        if ($title === '') {
            $empty[] = $nid;
            continue;
        }

        $slug = translit($title);

        if (isset($slugs[$slug])) {
            $collide[$slug][] = $nid;
            continue;
        }

        $slugs[$slug] = $nid;
    }

    $stories = 0;
    $pages   = 0;
    $other   = 0;
    $skipped = 0;
    $gallery = 0;

    foreach ($nodes as $node) {
        if ((int) $node['status'] === 0) {
            $skipped++;
            continue;
        }

        if (in_array((int) $node['nid'], DEFERRED_GALLERIES, true)) {
            $gallery++;
            continue;
        }

        match ((string) $node['type']) {
            'story' => $stories++,
            'page'  => $pages++,
            default => $other++,
        };
    }

    $lines   = [];
    $lines[] = '## 9. Слаги и итог переноса';
    $lines[] = '';
    $lines[] = sprintf('Уникальных слагов: %d из %d узлов.', count($slugs) + count($collide), count($nodes));
    $lines[] = $collide === []
        ? 'Коллизий слагов нет.'
        : 'Коллизии (второй узел получит суффикс `-<nid>`): ' . implode('; ', array_map(
            static fn (string $slug, array $nids): string => $slug . ' → ' . implode(', ', $nids),
            array_keys($collide),
            $collide,
        )) . '.';
    $lines[] = $empty === [] ? 'Пустых заголовков нет.' : 'Пустые заголовки: nid ' . implode(', ', $empty) . ' — слаг будет `material-<nid>`.';
    $lines[] = '';
    $lines[] = sprintf(
        'К переносу: **%d %s** в `news/`, **%d %s** в `info/`.',
        $stories,
        plural($stories, ['материал', 'материала', 'материалов']),
        $pages,
        plural($pages, ['страница', 'страницы', 'страниц']),
    );
    $lines[] = sprintf(
        'Отложено: %d %s (nid `%s`) — в них только снимки, и %d %s типов `image`/`forum`.',
        $gallery,
        plural($gallery, ['фотогалерея', 'фотогалереи', 'фотогалерей']),
        implode('`, `', DEFERRED_GALLERIES),
        $other,
        plural($other, ['узел', 'узла', 'узлов']),
    );

    if ($skipped > 0) {
        $lines[] = sprintf(
            'Ещё %d %s снят с публикации и не переносится.',
            $skipped,
            plural($skipped, ['материал', 'материала', 'материалов']),
        );
    }

    $lines[] = '';
    $lines[] = 'Режим `--write` пишет материалы в `site/content/news/<слаг>/`: `title.md`, `body.md`,';
    $lines[] = '`teaser.md`, `tags.md`, `rubrics.html`, `node_id.md` (node_id = nid); биографии — в';
    $lines[] = '`site/content/bio/<слаг>/`, служебные страницы — в `site/content/info/<слаг>/`:';
    $lines[] = '`title.md` и `body.md`. Каталоги, которые уже есть в `content/`, не перезаписываются —';
    $lines[] = 'слаг получает суффикс `-<nid>`; маршруты прошлого запуска помнит';
    $lines[] = '`site/content/.import.json`, поэтому повтор идемпотентен.';
    $lines[] = 'Ссылки на вложения старого сайта (`/files/…`) переписываются в относительные: файл';
    $lines[] = 'кладётся в каталог записи (`site/content/news/<слаг>/`) и копируется генератором';
    $lines[] = 'в сборку как ассет; сами файлы утилита не скачивает — их переносят отдельно.';
    $lines[] = '';
    $lines[] = 'Что сделано в генераторе под этот контент:';
    $lines[] = '';
    $lines[] = '1. `site/routes.yaml` — три `sort: date` → `sort: node_id` (главная, `/news`, `/tags/*`); новый маршрут:';
    $lines[] = '';
    $lines[] = '```yaml';
    $lines[] = '  - path: /info/*';
    $lines[] = '    blocks:';
    $lines[] = '      - { name: body, template: page }';
    $lines[] = '```';
    $lines[] = '';
    $lines[] = '2. `site/templates/news-item.html`, `site/templates/article/open.html` и макет';
    $lines[] = '   `site/mockups/article.html` — без `<time>`: даты публикации в базе нет,';
    $lines[] = '   в шапке материала остаются рубрика и «Материал из архива».';
    $lines[] = '3. В готовых материалах-примерах `site/content/news/*` — `node_id.md` = 0:';
    $lines[] = '   сортировка по node_id требует поля у каждой записи, примеры уходят в конец ленты.';
    $lines[] = '';

    return implode("\n", $lines);
}

// ── Карта переноса и запись контента ─────────────────────────────────────────

/** Узел идёт в контент: опубликован, тип переносится, галерея не отложена. */
function isImported(array $node): bool
{
    if ((int) $node['status'] === 0) {
        return false;
    }

    if (in_array((int) $node['nid'], DEFERRED_GALLERIES, true)) {
        return false;
    }

    return in_array((string) $node['type'], ['story', 'page'], true);
}

/**
 * Раздел контента для узла: `bio` — биография депутата, `info` — служебная страница,
 * `news` — материал ленты.
 *
 * @param array<string, mixed> $node
 */
function nodeSection(array $node): string
{
    if ((string) $node['type'] !== 'page') {
        return 'news';
    }

    return in_array((int) $node['nid'], BIO_PAGE_NIDS, true) ? 'bio' : 'info';
}

/**
 * Каталог материала: `news/<слаг>` для story, `bio/<слаг>` для биографии,
 * `info/<слаг>` для служебной страницы. Слаги уникальны внутри раздела; чужой занятый
 * слаг получает суффикс `-<nid>`. Каталог, записанный прошлым запуском, узнаётся по
 * манифесту `site/content/.import.json` и используется снова — вместе со старым слагом.
 *
 * @param  array<int, array<string, mixed>> $nodes
 * @return array<int, array{route: string, slug: string}>
 */
function importMap(array $nodes): array
{
    $manifest = readManifest();
    $own      = array_flip($manifest); // route → nid
    $map      = [];
    $taken    = ['news' => [], 'bio' => [], 'info' => []];

    foreach (array_keys($taken) as $section) {
        foreach (glob(ROOT . '/site/content/' . $section . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            // null — каталог не наш: перезаписывать его нельзя, слаг считается занятым.
            $taken[$section][$name] = $own[$section . '/' . $name] ?? null;
        }
    }

    foreach ($nodes as $nid => $node) {
        if (!isImported($node)) {
            continue;
        }

        $section = nodeSection($node);
        $base    = translit(squash(plainText((string) $node['title'])));
        $slug    = $base;

        // Повторный запуск сохраняет адрес прошлого прогона. Старый маршрут info/…
        // у биографии читается как bio/…: каталоги переехали при выделении раздела.
        $previous = $manifest[$nid] ?? '';

        if ($previous !== '') {
            [$oldSection, $oldSlug] = explode('/', $previous, 2) + [1 => ''];

            if ($oldSection === $section || ($section === 'bio' && $oldSection === 'info')) {
                $slug = $oldSlug;
            }
        }

        if (array_key_exists($slug, $taken[$section]) && $taken[$section][$slug] !== $nid) {
            $slug = $base . '-' . $nid;
        }

        $taken[$section][$slug] = $nid;
        $map[$nid]             = ['route' => $section . '/' . $slug, 'slug' => $slug];
    }

    return $map;
}

/** @return array<int, string> nid → маршрут, записанный прошлым запуском `--write` */
function readManifest(): array
{
    $path = ROOT . '/' . IMPORT_MANIFEST;

    if (!is_file($path)) {
        return [];
    }

    $data = json_decode((string) file_get_contents($path), true);

    return is_array($data) ? array_map('strval', $data) : [];
}

/** @param array<int, string> $routes */
function writeManifest(array $routes): void
{
    ksort($routes);

    file_put_contents(
        ROOT . '/' . IMPORT_MANIFEST,
        json_encode($routes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
    );
}

/**
 * Значения tags.md по узлам: термины словаря «Темы» с цепочкой родителей
 * («ВДК, Протоколы»). Термины остальных словарей отложены вместе с разделами.
 *
 * @param  array<string, list<array<string, int|string|null>>> $dump
 * @param  array<int, array<string, mixed>>                    $terms
 * @return array<int, list<string>>
 */
function nodeTags(array $dump, array $terms): array
{
    $byNode = [];

    foreach ($dump['term_node'] ?? [] as $row) {
        $byNode[(int) $row['nid']][] = (int) $row['tid'];
    }

    $tags = [];

    foreach ($byNode as $nid => $tids) {
        $values = [];

        foreach ($tids as $tid) {
            if ((int) ($terms[$tid]['vid'] ?? 0) !== 1) {
                continue;
            }

            foreach ($terms[$tid]['chain'] as $name) {
                $values[$name] = $name;
            }
        }

        if ($values !== []) {
            $tags[$nid] = array_values($values);
        }
    }

    return $tags;
}

/** Slug значения коллекции: правило 26.3 — нижний регистр, транслит, не-латиница в дефисы. */
function tagSlug(string $value): string
{
    $slug = mb_strtolower(trim($value), 'UTF-8');
    $slug = strtr($slug, translitMap());
    $slug = preg_replace('/[^a-z0-9]+/u', '-', $slug) ?? '';

    return trim($slug, '-');
}

/** Поле rubrics: ссылки на страницы рубрик, как в готовых материалах content/news. */
function rubricsHtml(array $tags): string
{
    $links = [];

    foreach ($tags as $tag) {
        $links[] = sprintf(
            '<a href="/tags/%s/">%s</a>',
            tagSlug($tag),
            htmlspecialchars($tag, ENT_QUOTES, 'UTF-8'),
        );
    }

    return implode(', ', $links);
}

/**
 * Дефекты дампа: заглавная `Р` вместо `?` после строчной буквы (59 мест, «иначеРКак»),
 * неразрывные пробелы, управляющие символы. Тексты — единственный источник, где это видно.
 */
function cleanText(string $text): string
{
    $text = preg_replace('/\x{00A0}/u', ' ', $text) ?? $text;
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', ' ', $text) ?? $text;
    $text = preg_replace('/(?<=[а-яё])Р(?=[\p{L}(])/u', '? ', $text) ?? $text;
    $text = preg_replace('/(?<=[а-яё])Р(?!\p{L})/u', '?', $text) ?? $text;

    return $text;
}

/** Текст в одну строку: схлопнутые пробелы, починенный `Р`. */
function squash(string $text): string
{
    $text = preg_replace('/\s+/u', ' ', cleanText($text)) ?? $text;

    return trim($text);
}

function domAttr(DOMElement $element, string $name): string
{
    return $element->hasAttribute($name) ? trim((string) $element->getAttribute($name)) : '';
}

/** Абсолютные адреса старого сайта → пути: ссылки переносятся относительными. */
function stripHost(string $url): string
{
    $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if (preg_match('~^https?://(?:www\.)?lensovet\.(?:spb\.ru|su)(?=/|$)~i', $url) === 1) {
        return (string) preg_replace('~^https?://(?:www\.)?lensovet\.(?:spb\.ru|su)~i', '', $url);
    }

    return $url;
}

/**
 * Адрес ссылки старого сайта → адрес нового. `null` — цель не переносится
 * (отложенная галерея, битый nid): остаётся текст без ссылки.
 *
 * @param array{nid: int, map: array<int, array{route: string, slug: string}>, termRoutes: array<int, string>} $ctx
 */
function rewriteHref(string $href, array $ctx): ?string
{
    $href = squash(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if ($href === '') {
        return null;
    }

    if ($href[0] === '#') {
        return $href;
    }

    $path = stripHost($href);

    // Вложение старого сайта: файл кладётся в каталог записи, поэтому адрес относительный.
    if (preg_match('~^/?files/(.+)$~', $path, $match) === 1) {
        return $match[1];
    }

    if (preg_match('~^/?node/(\d+)(?:#(\S+))?$~', $path, $match) === 1) {
        $nid = (int) $match[1];

        if (!isset($ctx['map'][$nid])) {
            return null;
        }

        $url = '/' . $ctx['map'][$nid]['route'] . '/';

        return isset($match[2]) && $match[2] !== '' ? $url . '#' . $match[2] : $url;
    }

    if (preg_match('~^/?taxonomy/term/(\d+)$~', $path, $match) === 1) {
        return $ctx['termRoutes'][(int) $match[1]] ?? null;
    }

    return $path;
}

/**
 * Текст абзаца: markdown-разметка экранирована. В тексте верхнего уровня (тела без
 * HTML-абзацев) пустая строка — граница абзаца, одиночный перевод — жёсткий перенос:
 * так Drupal показывал формат plain text.
 */
function mdText(string $text, bool $breaks = false): string
{
    $text = str_replace(["\r\n", "\r"], "\n", cleanText($text));
    $text = strtr($text, [
        '\\' => '\\\\',
        '*'  => '\\*',
        '_'  => '\\_',
        '`'  => '\\`',
        '['  => '\\[',
        ']'  => '\\]',
        '<'  => '&lt;',
        '>'  => '&gt;',
    ]);

    if (!$breaks) {
        return preg_replace('/\s+/u', ' ', $text) ?? $text;
    }

    $text = preg_replace('/[ \t]*\n[ \t]*\n[ \t\n]*/u', "\n\n", $text) ?? $text;
    $text = preg_replace('/[ \t]*\n/u', "\\\n", $text) ?? $text;
    $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;

    return $text;
}

/**
 * Строка, начинающаяся с markdown-маркера, стала бы списком или цитатой — экранируем.
 * У нумерованного пункта экранируется точка или скобка: `\1` Markdown не понимает.
 */
function escapeLineStarts(string $text): string
{
    $text = preg_replace('/^([ \t]*)(\d+)([.)])(\s)/mu', '$1$2\\\\$3$4', $text) ?? $text;

    return preg_replace('/^([ \t]*)([#>]|[-+*]\s)/mu', '$1\\\\$2', $text) ?? $text;
}

/**
 * Тело материала → Markdown генератора (CommonMark + GFM, specs/spec.md 6.3).
 * Заголовки опускаются на уровень, картинки становятся заглушками, ссылки — новыми.
 *
 * @param array{nid: int, map: array<int, array{route: string, slug: string}>, termRoutes: array<int, string>} $ctx
 */
function bodyToMarkdown(string $html, array $ctx): string
{
    $html = preg_replace('/<!--.*?-->/s', ' ', $html) ?? $html;

    if (trim(strip_tags($html)) === '' && stripos($html, '<img') === false) {
        return '';
    }

    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML(
        '<?xml encoding="UTF-8"><div>' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $root = $document->getElementsByTagName('div')->item(0);

    if (!$root instanceof DOMElement) {
        return '';
    }

    $markdown = trim(mdChildren($root, $ctx, true));
    // Строки из одних <br> — это граница абзаца, а не текст с обратной косой.
    $markdown = preg_replace('/^[ \t]*\\\\[ \t]*$/mu', '', $markdown) ?? $markdown;
    // Жёсткий перенос в конце абзаца или фрагмента ничего не разрывает: убираем
    // только обратную косую, пустые строки остаются границей абзаца.
    $markdown = preg_replace('/\\\\[ \t]*(?=\n\n|$)/u', '', $markdown) ?? $markdown;
    $markdown = preg_replace('/[ \t]+\n/u', "\n", $markdown) ?? $markdown;
    $markdown = preg_replace('/\n[ \t]+/u', "\n", $markdown) ?? $markdown;
    $markdown = preg_replace('/\n{3,}/u', "\n\n", $markdown) ?? $markdown;

    return trim(str_replace("\n \n", "\n\n", $markdown));
}

/**
 * Дети узла. Верхний уровень тела — это абзацы: строчные куски подряд собираются
 * в один блок, блочные теги и картинки его закрывают.
 *
 * @param array{nid: int, map: array<int, array{route: string, slug: string}>, termRoutes: array<int, string>} $ctx
 */
function mdChildren(DOMNode $node, array $ctx, bool $top = false): string
{
    if (!$top) {
        $out = '';

        foreach ($node->childNodes as $child) {
            $out .= mdNode($child, $ctx);
        }

        return $out;
    }

    $out    = '';
    $inline = '';

    $flush = static function () use (&$inline, &$out): void {
        $text   = trim($inline);
        $inline = '';

        if ($text !== '') {
            $out .= mdBlock(escapeLineStarts($text));
        }
    };

    foreach ($node->childNodes as $child) {
        if ($child instanceof DOMText) {
            // Пустая строка в тексте — граница абзаца (формат plain text в Drupal).
            foreach (explode("\n\n", mdText((string) $child->nodeValue, true)) as $index => $part) {
                if ($index > 0) {
                    $flush();
                }

                $inline .= $part;
            }

            continue;
        }

        if (!$child instanceof DOMElement) {
            continue;
        }

        $tag = strtolower($child->nodeName);

        if ($tag === 'img' || ($tag === 'a' && $child->getElementsByTagName('img')->length > 0)) {
            $flush();
            $out .= mdBlock(implode("\n\n", $tag === 'img' ? [imageNoteFor($child)] : imageNotes($child)));
            continue;
        }

        if (in_array($tag, ['a', 'b', 'strong', 'i', 'em', 'cite', 'span', 'font', 'br', 'code', 'u', 's', 'sub', 'sup', 'small'], true)) {
            $inline .= mdNode($child, $ctx);
            continue;
        }

        $flush();
        $out .= mdNode($child, $ctx);
    }

    $flush();

    return $out;
}

/** @param array{nid: int, map: array<int, array{route: string, slug: string}>, termRoutes: array<int, string>} $ctx */
function mdNode(DOMNode $node, array $ctx): string
{
    if ($node instanceof DOMText) {
        return mdText((string) $node->nodeValue);
    }

    if (!$node instanceof DOMElement) {
        return '';
    }

    return match (strtolower($node->nodeName)) {
        'script', 'style', 'head', 'noscript' => '',
        'br'    => "\\\n",
        'img'   => '',
        'a'     => mdAnchor($node, $ctx),
        'b', 'strong' => mdWrap($node, $ctx, 'strong'),
        'i', 'em', 'cite' => mdWrap($node, $ctx, 'em'),
        'code'  => mdWrap($node, $ctx, 'code'),
        'table' => mdBlock(mdRawTable($node, $ctx)),
        'ol'    => mdList($node, $ctx, true),
        'ul'    => mdList($node, $ctx, false),
        'p', 'div', 'li', 'blockquote',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => mdBlock(mdBlockContent($node, $ctx)),
        default => mdChildren($node, $ctx),
    };
}


/** Блочный фрагмент отделяется пустой строкой — иначе GFM склеит его с соседом. */
function mdBlock(string $inner): string
{
    $inner = trim($inner);

    return $inner === '' ? '' : "\n\n" . $inner . "\n\n";
}

/** @param array{nid: int, map: array<int, array{route: string, slug: string}>, termRoutes: array<int, string>} $ctx */
function mdBlockContent(DOMElement $element, array $ctx): string
{
    $tag   = strtolower($element->nodeName);
    $notes = imageNotes($element);
    $inner = trim(mdChildren($element, $ctx));

    if ($inner !== '') {
        $inner = escapeLineStarts($inner);

        if (preg_match('/^h([1-6])$/', $tag, $match) === 1) {
            // Заголовок страницы — h1 шаблона, поэтому телесный h1 становится h2.
            $inner = str_repeat('#', max(2, min(6, (int) $match[1]))) . ' ' . $inner;
        }
    }

    return implode("\n\n", array_filter([...$notes, $inner], static fn (string $part): bool => $part !== ''));
}

/**
 * Курсив и жирный остаются HTML-тегами: в старых текстах `**`/`*` стоят после знаков
 * препинания и вплотную к словам, и CommonMark такие пары не разбирает — звёздочки
 * проступили бы в тексте. Внутри тега Markdown продолжает работать (6.3).
 *
 * @param array{nid: int, map: array<int, array{route: string, slug: string}>, termRoutes: array<int, string>} $ctx
 */
function mdWrap(DOMElement $element, array $ctx, string $tag): string
{
    $inner = trim(mdChildren($element, $ctx));
    $inner = preg_replace('/\s+/u', ' ', $inner) ?? $inner;

    return $inner === '' ? '' : '<' . $tag . '>' . $inner . '</' . $tag . '>';
}

/** @param array{nid: int, map: array<int, array{route: string, slug: string}>, termRoutes: array<int, string>} $ctx */
function mdList(DOMElement $element, array $ctx, bool $ordered): string
{
    $items = [];
    $index = 0;
    $notes = [];

    foreach ($element->childNodes as $child) {
        if (!$child instanceof DOMElement || strtolower($child->nodeName) !== 'li') {
            continue;
        }

        $inner = trim(mdChildren($child, $ctx));
        $inner = preg_replace('/[ \t]*\\\\\n\s*/u', ' ', $inner) ?? $inner;
        $inner = preg_replace('/\s+/u', ' ', $inner) ?? $inner;
        $inner = trim($inner);
        $index++;

        foreach (imageNotes($child) as $note) {
            $notes[] = $note;
        }

        if ($inner !== '') {
            $items[] = ($ordered ? $index . '.' : '-') . ' ' . $inner;
        }
    }

    if ($items === []) {
        return '';
    }

    return implode("\n\n", [...$notes, implode("\n", $items)]);
}

/** @param array{nid: int, map: array<int, array{route: string, slug: string}>, termRoutes: array<int, string>} $ctx */
function mdAnchor(DOMElement $element, array $ctx): string
{
    if ($element->getElementsByTagName('img')->length > 0) {
        return ''; // ссылка вокруг снимка: он уже стал заглушкой
    }

    $name = domAttr($element, 'name');

    if ($name !== '' && !$element->hasAttribute('href')) {
        return '<a id="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '"></a>';
    }

    $inner = trim(mdChildren($element, $ctx));
    $href  = rewriteHref(domAttr($element, 'href'), $ctx);

    if ($href === null) {
        return $inner;
    }

    $inner  = $inner === '' ? htmlspecialchars($href, ENT_QUOTES, 'UTF-8') : $inner;
    $target = preg_match('/[\s()]/u', $href) === 1
        ? '<' . str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $href) . '>'
        : $href;

    return '[' . $inner . '](' . $target . ')';
}

/**
 * Заглушки картинок блока: пара «ссылка на полный кадр + миниатюра» даёт одну запись,
 * подпись берётся только у одиночного снимка с коротким текстом рядом.
 *
 * @return list<string>
 */
function imageNotes(DOMElement $block): array
{
    $notes = [];

    foreach ($block->getElementsByTagName('img') as $img) {
        $notes[] = imageNoteFor($img);
    }

    return $notes;
}

/** @param DOMElement $img тег <img>; адрес полного кадра берётся у ссылки вокруг миниатюры */
function imageNoteFor(DOMElement $img): string
{
    $src = stripHost(domAttr($img, 'src'));

    if ($src === '') {
        return '';
    }

    $link = $img->parentNode;

    if ($link instanceof DOMElement && strtolower($link->nodeName) === 'a') {
        $full = stripHost(domAttr($link, 'href'));

        if (preg_match('~^/images/.+\.(?:jpe?g|gif|png)$~i', $full) === 1) {
            $src = $full;
        }
    }

    return imageNote($src, imageCaption($img));
}

/** Заглушка вместо снимка: файлов в комплекте нет, они лежат на lensovet.su. */
function imageNote(string $src, string $caption): string
{
    // HTML, а не fenced div: генератор считает `::: note` полем, и двух заметок
    // в одном теле было бы «Duplicate field "note"» (specs/spec.md 6.4).
    $text = 'Фотография отсутствует.';

    if ($caption !== '') {
        $text .= ' Подпись: «' . htmlspecialchars($caption, ENT_QUOTES, 'UTF-8') . '».';
    }

    $text .= ' Файл: <code>' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '</code>.';

    return '<div class="note"><p>' . $text . '</p></div>';
}

function imageCaption(DOMElement $img): string
{
    $alt = squash(domAttr($img, 'alt'));

    if ($alt !== '') {
        return $alt;
    }

    $parent = $img->parentNode;

    if (!$parent instanceof DOMElement || strtolower($parent->nodeName) !== 'p') {
        return '';
    }

    if ($parent->getElementsByTagName('img')->length !== 1) {
        return '';
    }

    $text = squash($parent->textContent);

    return mb_strlen($text, 'UTF-8') <= 120 ? $text : '';
}

/**
 * Таблица остаётся HTML: в ней объединённые ячейки и абзацы, GFM-таблица такое не выразит.
 * Ссылки внутри переписываются, пустые строки убираются — иначе HTML-блок оборвётся.
 *
 * @param array{nid: int, map: array<int, array{route: string, slug: string}>, termRoutes: array<int, string>} $ctx
 */
function mdRawTable(DOMElement $element, array $ctx): string
{
    $html = (string) $element->ownerDocument?->saveHTML($element);

    $html = preg_replace_callback(
        '/\shref\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i',
        static function (array $match) use ($ctx): string {
            $value = $match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : $match[4]);
            $href  = rewriteHref($value, $ctx);

            return $href === null ? '' : ' href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"';
        },
        $html,
    ) ?? $html;

    $html = str_replace('&nbsp;', ' ', $html);
    $html = preg_replace('/\n\s*\n/u', "\n", $html) ?? $html;

    return trim($html);
}

// ── Запись контента ──────────────────────────────────────────────────────────

/**
 * Пишет контент в site/content: `news/<слаг>/` для материала, `info/<слаг>/` для страницы.
 * Готовые каталоги не перезаписываются — их слаги учтены при построении карты.
 *
 * @param  array<string, mixed> $ctx
 * @return array{news: int, bios: int, pages: int, files: int, notes: int, attachments: int, unlinked: int}
 */
function writeContent(array $ctx): array
{
    /** @var array<int, array<string, mixed>> $nodes */
    $nodes = $ctx['nodes'];
    $map   = importMap($nodes);
    $tags  = nodeTags($ctx['dump'], $ctx['terms']);

    $termRoutes = [];

    foreach ($ctx['terms'] as $tid => $term) {
        if ((int) $term['vid'] === 1) {
            $termRoutes[$tid] = '/tags/' . tagSlug((string) $term['tag']) . '/';
        }
    }

    $stats = ['news' => 0, 'bios' => 0, 'pages' => 0, 'files' => 0, 'notes' => 0, 'attachments' => 0, 'unlinked' => 0];

    foreach ($map as $nid => $item) {
        $node    = $nodes[$nid];
        $isStory = (string) $node['type'] === 'story';
        $html    = (string) $node['body'];
        $dir     = ROOT . '/site/content/' . $item['route'];
        $body    = bodyToMarkdown($html, ['nid' => $nid, 'map' => $map, 'termRoutes' => $termRoutes]);

        writeField($dir, 'title.md', squash(plainText((string) $node['title'])) . "\n");
        writeField($dir, 'body.md', $body === '' ? '' : $body . "\n");

        $stats['notes'] += substr_count($body, 'Фотография отсутствует');

        if (preg_match_all('/<a\b[^>]*>/i', $html, $match) > 0) {
            $attachments = [];

            foreach ($match[0] as $tag) {
                if (preg_match('~^/?files/(.+)$~', stripHost(attr($tag, 'href'))) === 1) {
                    $attachments[attr($tag, 'href')] = true;
                }
            }

            $stats['attachments'] += count($attachments);
        }

        if (preg_match_all('~/?node/(\d+)~i', $html, $match) > 0) {
            foreach (array_unique($match[1]) as $target) {
                $stats['unlinked'] += isset($map[(int) $target]) ? 0 : 1;
            }
        }

        if (!$isStory) {
            if (str_starts_with((string) $item['route'], 'bio/')) {
                $stats['bios']++;
            } else {
                $stats['pages']++;
            }

            $stats['files'] += 2;
            continue;
        }

        $values = $tags[$nid] ?? [];

        writeField($dir, 'teaser.md', teaser($node, $body) . "\n");
        writeField($dir, 'node_id.md', $nid . "\n");
        removeField($dir, 'rank.md');
        writeField($dir, 'tags.md', implode(', ', $values) . "\n");
        writeField($dir, 'rubrics.html', rubricsHtml($values) . "\n");

        $stats['news']++;
        $stats['files'] += 6;
    }

    writeManifest(array_map(static fn (array $item): string => $item['route'], $map));

    return $stats;
}

function writeField(string $dir, string $name, string $content): void
{
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        fwrite(STDERR, "Не удалось создать каталог {$dir}\n");
        exit(1);
    }

    if (file_put_contents($dir . '/' . $name, $content) === false) {
        fwrite(STDERR, "Не удалось записать {$dir}/{$name}\n");
        exit(1);
    }
}

/**
 * Убирает поле прошлой версии импортёра. rank.md хранил nid до перехода на node_id.md.
 */
function removeField(string $dir, string $name): void
{
    $file = $dir . '/' . $name;

    if (is_file($file)) {
        unlink($file);
    }
}

/**
 * Тизер для ленты: поле `teaser` из базы, иначе первый абзац тела. Текст без картинок
 * и markdown-разметки: шаблон выводит его как абзац.
 *
 * @param array<string, mixed> $node
 */
function teaser(array $node, string $markdown): string
{
    $text = squash(plainText((string) $node['teaser']));

    if ($text === '') {
        foreach (preg_split('/\n{2,}/u', $markdown) ?: [] as $block) {
            $text = squash(plainText($block));

            if ($text !== '' && !str_starts_with($text, ':::') && !str_starts_with($text, '#')) {
                $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $text) ?? $text;
                break;
            }

            $text = '';
        }
    }

    return $text === '' ? '' : cut($text, 280);
}

// ── Точка входа ──────────────────────────────────────────────────────────────

// Разбор нужен и отладочным скриптам (var/peek.php): они определяют IMPORT_DRUPAL_LIB
// до require и получают функции без запуска режима.
if (defined('IMPORT_DRUPAL_LIB')) {
    return;
}

$dump  = parseInserts(readSource(SOURCES['sql']), ['node', 'term_data', 'term_hierarchy', 'term_node']);
$ctx   = [
    'nodes'   => nodesFromSql($dump),
    'dupe'    => nodesFromSql(parseInserts(readSource(SOURCES['sql2']), ['node'])),
    'xml'     => nodesFromXml(readSource(SOURCES['xml'])),
    'terms'   => termMap($dump),
    'dump'    => $dump,
    'options' => $options,
];

$report     = renderReport($ctx);
$reportPath = ROOT . '/' . $options['out'];
$reportDir  = dirname($reportPath);

if (!is_dir($reportDir)) {
    mkdir($reportDir, 0777, true);
}

file_put_contents($reportPath, $report);

echo $report;
echo "\nОтчёт записан: {$options['out']}\n";

if ($options['mode'] !== 'write') {
    exit(0);
}

$stats = writeContent($ctx);

echo "\n";
printf(
    "Записано: %d %s в `site/content/news/`, %d %s в `site/content/bio/`, %d %s в `site/content/info/`, файлов: %d.\n",
    $stats['news'],
    plural($stats['news'], ['материал', 'материала', 'материалов']),
    $stats['bios'],
    plural($stats['bios'], ['биография', 'биографии', 'биографий']),
    $stats['pages'],
    plural($stats['pages'], ['страница', 'страницы', 'страниц']),
    $stats['files'],
);
printf(
    "Заглушек вместо фотографий: %d, ссылок на вложения (`/files/`): %d (файлы кладутся в каталог записи).\n",
    $stats['notes'],
    $stats['attachments'],
);
printf(
    "Ссылок в отложенные материалы: %d.\n",
    $stats['unlinked'],
);

