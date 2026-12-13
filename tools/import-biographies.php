<?php

declare(strict_types=1);

/**
 * Разовая утилита: биографии депутатов из materials/2006 Ленсовет/Тексты/*.doc
 * в страницы site/content/info/<слаг>/ (title.md + body.md).
 *
 * Документы старые (.doc), поэтому текст сначала извлекается LibreOffice в
 * var/biography-txt/*.txt, а затем разбирается шапка «Округ — район — ФИО».
 * Утилита в сборке не участвует; запускается вручную, как import-drupal.php.
 *
 *   php tools/import-biographies.php --report
 *   php tools/import-biographies.php --write
 *
 * Параметры:
 *   --source=...   каталог с .doc (по умолчанию materials/2006 Ленсовет/Тексты)
 *   --out=...      каталог страниц (по умолчанию site/content/info)
 *   --cache=...    каталог извлечённого текста (по умолчанию var/biography-txt)
 *   --report=...   файл отчёта (по умолчанию var/biography-import-report.md)
 *   --csv=...      файл таблицы (по умолчанию var/biography-import-2006.csv)
 *   --force        заново извлечь текст из всех .doc
 */

$root = dirname(__DIR__);

// ── Параметры ────────────────────────────────────────────────────────────────

/** @param list<string> $argv @return array<string, string|bool> */
function parseOptions(array $argv, string $root): array
{
    $options = [
        'mode'   => 'report',
        'source' => $root . '/materials/2006 Ленсовет/Тексты',
        'out'    => $root . '/site/content/info',
        'cache'  => $root . '/var/biography-txt',
        'report' => $root . '/var/biography-import-report.md',
        'csv'    => $root . '/var/biography-import-2006.csv',
        'force'  => false,
    ];

    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--write') {
            $options['mode'] = 'write';
        } elseif ($arg === '--report') {
            $options['mode'] = 'report';
        } elseif ($arg === '--force') {
            $options['force'] = true;
        } elseif (str_starts_with($arg, '--source=')) {
            $options['source'] = substr($arg, 9);
        } elseif (str_starts_with($arg, '--out=')) {
            $options['out'] = substr($arg, 6);
        } elseif (str_starts_with($arg, '--cache=')) {
            $options['cache'] = substr($arg, 8);
        } elseif (str_starts_with($arg, '--report=')) {
            $options['report'] = substr($arg, 9);
        } elseif (str_starts_with($arg, '--csv=')) {
            $options['csv'] = substr($arg, 6);
        } else {
            fwrite(STDERR, "Неизвестный параметр: {$arg}\n");
            fwrite(STDERR, "Использование: php tools/import-biographies.php [--report|--write] [--force]\n");
            exit(2);
        }
    }

    return $options;
}

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

function relativePath(string $path, string $root): string
{
    $path = str_replace('\\', '/', $path);
    $root = rtrim(str_replace('\\', '/', $root), '/');

    return str_starts_with($path, $root . '/') ? substr($path, strlen($root) + 1) : $path;
}

// ── Извлечение текста из .doc ────────────────────────────────────────────────

/** @return list<string> */
function findDocs(string $source): array
{
    if (!is_dir($source)) {
        fail("Нет каталога с документами: {$source}");
    }

    $files = array_merge(glob($source . '/*.doc') ?: [], glob($source . '/*.DOC') ?: []);
    $files = array_values(array_unique($files));
    sort($files, SORT_NATURAL | SORT_FLAG_CASE);

    if ($files === []) {
        fail("В каталоге нет .doc: {$source}");
    }

    return $files;
}

function findSoffice(): string
{
    $candidates = [
        'C:/Program Files/LibreOffice/program/soffice.com',
        'C:/Program Files (x86)/LibreOffice/program/soffice.com',
    ];

    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            return $candidate;
        }
    }

    return 'soffice.com';
}

/**
 * @param  list<string> $command
 * @return array{code: int, stdout: string, stderr: string}
 */
function runProcess(array $command): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);

    if (!is_resource($process)) {
        fail('Не удалось запустить LibreOffice.');
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]) ?: '';
    $stderr = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);

    return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
}

/** @param list<string> $docs @return list<string> */
function extractTexts(array $docs, string $cacheDir, bool $force): array
{
    if (!is_dir($cacheDir) && !mkdir($cacheDir, 0777, true) && !is_dir($cacheDir)) {
        fail("Не удалось создать каталог: {$cacheDir}");
    }

    $pending = [];

    foreach ($docs as $doc) {
        $txt = $cacheDir . '/' . pathinfo($doc, PATHINFO_FILENAME) . '.txt';

        if ($force || !is_file($txt) || filemtime($txt) < filemtime($doc)) {
            $pending[] = $doc;
        }
    }

    if ($pending === []) {
        return [];
    }

    $soffice = findSoffice();
    $profile = 'file:///' . str_replace('\\', '/', $cacheDir) . '-lo-profile';

    foreach (array_chunk($pending, 40) as $batch) {
        $command = [
            $soffice,
            '--headless',
            '-env:UserInstallation=' . $profile,
            '--convert-to',
            'txt:Text (encoded):UTF8',
            '--outdir',
            $cacheDir,
            ...$batch,
        ];

        $result = runProcess($command);

        if ($result['code'] !== 0) {
            fail(
                "LibreOffice завершился с кодом {$result['code']}.\n"
                . trim($result['stdout'] . "\n" . $result['stderr']),
            );
        }
    }

    foreach ($pending as $doc) {
        $txt = $cacheDir . '/' . pathinfo($doc, PATHINFO_FILENAME) . '.txt';

        if (!is_file($txt)) {
            fail('LibreOffice не создал текст: ' . $txt);
        }
    }

    return $pending;
}

// ── Разбор биографии ─────────────────────────────────────────────────────────

function readText(string $path): string
{
    $text = file_get_contents($path);

    if ($text === false) {
        fail("Не удалось прочитать: {$path}");
    }

    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', ' ', $text) ?? $text;

    return $text;
}

/** @return list<string> */
function textLines(string $text): array
{
    $lines = [];

    foreach (explode("\n", $text) as $line) {
        $line = str_replace("\xC2\xA0", ' ', $line);
        $line = preg_replace('/[\s\x{00A0}]+/u', ' ', $line) ?? $line;
        $line = trim($line);

        if ($line !== '') {
            $lines[] = $line;
        }
    }

    return $lines;
}

function looksLikeFio(string $line): bool
{
    return preg_match('/^[А-ЯЁ][а-яёА-ЯЁ\-]+(?:\s+[А-ЯЁ][а-яёА-ЯЁ\-]+){1,5}$/u', $line) === 1;
}

/** @param list<string> $tokens */
function displayFio(array $tokens): string
{
    if (count($tokens) < 2) {
        return implode(' ', $tokens);
    }

    $surname = mb_strtoupper((string) array_pop($tokens), 'UTF-8');
    $given   = (string) array_shift($tokens);
    $patr    = implode(' ', $tokens);

    return trim($surname . ' ' . $given . ' ' . $patr);
}

function makeTitle(string $fio, int $okrug, string $rayon): string
{
    $tokens = preg_split('/\s+/u', $fio) ?: [];

    return displayFio($tokens) . '. Округ № ' . $okrug . ' (' . $rayon . ')';
}

function escapeHtml(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function isRoleParagraph(string $text): bool
{
    return preg_match(
        '/^(Член|Секретарь|Председатель|Заместитель|Сопредседатель|Сопредседателем|В Ленсовете|Член Президиума|Член Малого Совета)\b/u',
        $text,
    ) === 1 && mb_strlen($text, 'UTF-8') < 1500;
}

function isFactParagraph(string $text): bool
{
    return preg_match(
        '/^(Родился|Родилась|Действительный|Действительная|Окончил|Окончила|В \d{4} году|С \d{4} года)/u',
        $text,
    ) === 1;
}

/** @param list<string> $paragraphs */
function makeBody(array $paragraphs): string
{
    $html = [];

    foreach ($paragraphs as $i => $paragraph) {
        $text = escapeHtml($paragraph);
        $role = isRoleParagraph($paragraph);
        $intro = $i === 0 || ($i === 1 && ($role || isFactParagraph($paragraph)));

        if ($intro && $role) {
            $html[] = '<p><em><strong>' . $text . '</strong></em></p>';
        } elseif ($intro) {
            $html[] = '<p><em>' . $text . '</em></p>';
        } else {
            $html[] = '<p>' . $text . '</p>';
        }
    }

    return implode("\n\n", $html) . "\n";
}

/**
 * @return array{
 *     source: string,
 *     okrug: int,
 *     rayon: string,
 *     fio: string,
 *     title: string,
 *     body: string,
 *     paragraphs: int,
 *     chars: int,
 *     header_order: string,
 *     okrug_line: string,
 *     rayon_line: string
 * }
 */
function parseBiography(string $text, string $source): array
{
    $lines = textLines($text);
    $okrug = null;
    $rayon = null;
    $fio   = null;
    $order = [];
    $okrugLine = '';
    $rayonLine = '';

    for ($i = 0; $i < min(4, count($lines)); $i++) {
        $line = $lines[$i];

        if ($okrug === null && preg_match('/^Округ\s*(?:№\s*)?(\d+)$/u', $line, $m) === 1) {
            $okrug     = (int) $m[1];
            $okrugLine = $line;
            $order[]   = 'okrug';
            continue;
        }

        if ($rayon === null && preg_match('/^\(?(.+?район)\)?$/u', $line, $m) === 1) {
            $rayon     = trim($m[1]);
            $rayonLine = $line;
            $order[]   = 'rayon';
            continue;
        }

        if ($fio === null && looksLikeFio($line)) {
            $fio     = $line;
            $order[] = 'fio';
            continue;
        }

        break;
    }

    if ($okrug === null || $rayon === null || $fio === null) {
        throw new RuntimeException('не разобрана шапка');
    }

    $headerCount = count($order);
    $paragraphs  = array_slice($lines, $headerCount);

    if ($paragraphs === []) {
        throw new RuntimeException('пустое тело биографии');
    }

    $title = makeTitle($fio, $okrug, $rayon);

    return [
        'source'        => $source,
        'okrug'         => $okrug,
        'rayon'         => $rayon,
        'fio'           => displayFio(preg_split('/\s+/u', $fio) ?: []),
        'title'         => $title,
        'body'          => makeBody($paragraphs),
        'paragraphs'    => count($paragraphs),
        'chars'         => mb_strlen(implode(' ', $paragraphs), 'UTF-8'),
        'header_order'  => implode(',', $order),
        'okrug_line'    => $okrugLine,
        'rayon_line'    => $rayonLine,
    ];
}

// ── Слаги и существующие страницы ────────────────────────────────────────────

function translit(string $title, bool $cut = true): string
{
    $map = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'j', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shh', 'ъ' => '',
        'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'ju', 'я' => 'ja',
    ];

    $slug = mb_strtolower($title, 'UTF-8');
    $slug = strtr($slug, $map);
    $slug = preg_replace('/[^a-z0-9]+/u', '-', $slug) ?? '';
    $slug = trim($slug, '-');

    if ($slug === '') {
        return 'material';
    }

    if (preg_match('/^\d/', $slug) === 1) {
        $slug = 'm-' . $slug;
    }

    if ($cut && strlen($slug) > 60) {
        $slug = substr($slug, 0, 60);
        $cutPos = strrpos($slug, '-');

        if ($cutPos !== false && $cutPos >= 20) {
            $slug = substr($slug, 0, $cutPos);
        }
    }

    return $slug;
}

function normalizeFio(string $fio): string
{
    $fio = mb_strtolower($fio, 'UTF-8');
    $fio = str_replace('ё', 'е', $fio);
    $fio = preg_replace('/[^\p{L}\s\-]+/u', ' ', $fio) ?? $fio;
    $fio = preg_replace('/\s+/u', ' ', $fio) ?? $fio;

    return trim($fio);
}

function fioFromTitle(string $title): string
{
    $title = str_replace(["\r\n", "\r", "\n"], ' ', $title);
    $title = preg_replace('/\s*\.\s*Округ\s*№\s*\d+.*$/u', '', $title) ?? $title;
    $title = preg_replace('/\s+/u', ' ', $title) ?? $title;

    return trim($title, " \t.");
}

/** @return array<string, array{dir: string, title: string, fio: string}> */
function existingPages(string $outDir): array
{
    if (!is_dir($outDir)) {
        return [];
    }

    $map = [];

    foreach (scandir($outDir) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }

        $dir = $outDir . '/' . $name;
        $titleFile = $dir . '/title.md';

        if (!is_dir($dir) || !is_file($titleFile)) {
            continue;
        }

        $title = trim((string) file_get_contents($titleFile));
        $fio   = fioFromTitle($title);
        $norm  = normalizeFio($fio);

        if ($norm !== '') {
            $map[$norm] = ['dir' => $name, 'title' => $title, 'fio' => $fio];
        }
    }

    return $map;
}

function writePage(string $outDir, string $slug, string $title, string $body): void
{
    $dir = $outDir . '/' . $slug;

    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        fail("Не удалось создать каталог: {$dir}");
    }

    if (file_put_contents($dir . '/title.md', $title . "\n") === false) {
        fail("Не удалось записать: {$dir}/title.md");
    }

    if (file_put_contents($dir . '/body.md', $body) === false) {
        fail("Не удалось записать: {$dir}/body.md");
    }
}

// ── Отчёт и таблица ──────────────────────────────────────────────────────────

/** @param list<array<string, mixed>> $records */
function writeCsvFile(string $path, array $records): void
{
    $dir = dirname($path);

    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        fail("Не удалось создать каталог: {$dir}");
    }

    $fp = fopen($path, 'wb');

    if ($fp === false) {
        fail("Не удалось открыть: {$path}");
    }

    fwrite($fp, "\xEF\xBB\xBF");
    fputcsv(
        $fp,
        ['source', 'title', 'slug', 'okrug', 'rayon', 'paragraphs', 'chars', 'status', 'note'],
        ';',
        '"',
        '\\',
    );

    foreach ($records as $record) {
        fputcsv(
            $fp,
            [
                $record['source'],
                $record['title'],
                $record['slug'],
                (string) $record['okrug'],
                $record['rayon'],
                (string) $record['paragraphs'],
                (string) $record['chars'],
                $record['status'],
                $record['note'],
            ],
            ';',
            '"',
            '\\',
        );
    }

    fclose($fp);
}

/** @param list<array<string, mixed>> $records @param list<string> $errors */
function renderReport(
    array $options,
    string $root,
    array $records,
    array $errors,
    int $docsCount,
    int $extractedCount,
): string {
    $lines = [];
    $lines[] = '# Конвертация биографий: 2006, Ленсовет';
    $lines[] = '';
    $lines[] = 'Дата: ' . date('Y-m-d') . '.';
    $lines[] = '';
    $lines[] = '- Источник: `' . relativePath((string) $options['source'], $root) . '`';
    $lines[] = '- Страницы: `' . relativePath((string) $options['out'], $root) . '/<слаг>/`';
    $lines[] = '- Извлечённый текст: `' . relativePath((string) $options['cache'], $root) . '/`';
    $lines[] = '- Полная таблица: `' . relativePath((string) $options['csv'], $root) . '`';
    $lines[] = '';

    $statuses = array_count_values(array_map(
        static fn(array $record): string => (string) $record['status'],
        $records,
    ));

    $written   = $statuses['written'] ?? 0;
    $new       = $statuses['new'] ?? 0;
    $newTotal  = $new + $written;
    $exists    = $statuses['existing'] ?? 0;
    $collide    = $statuses['collision'] ?? 0;
    $pageCount  = count(glob((string) $options['out'] . '/*', GLOB_ONLYDIR) ?: []);
    $cacheCount = count(glob((string) $options['cache'] . '/*.txt') ?: []);

    $lines[] = '## Итог';
    $lines[] = '';
    $lines[] = '- Документов `.doc`: **' . $docsCount . '**.';
    $lines[] = '- Разобрано: **' . count($records) . '**, ошибок: **' . count($errors) . '**.';
    $lines[] = '- Новых страниц: **' . $newTotal . '**; записано в этом прогоне: **' . $written . '**.';
    $lines[] = '- Уже было Markdown-страниц: **' . $exists . '** (не перезаписывались).';
    $lines[] = '- Конфликтов имён каталогов: **' . $collide . '**.';
    $lines[] = '- Текст в кэше: **' . $cacheCount . '** файлов; в этом прогоне извлечено: **'
        . $extractedCount . '**.';
    $lines[] = '- Всего каталогов в `' . relativePath((string) $options['out'], $root) . '`: **' . $pageCount . '**.';
    $lines[] = '';

    $lines[] = '## Формат страницы';
    $lines[] = '';
    $lines[] = '- `title.md` — «ФАМИЛИЯ Имя Отчество. Округ № N (Район)».';
    $lines[] = '- `body.md` — абзацы в HTML-обёртке `<p>`; анкетные абзацы в начале выделены';
    $lines[] = '  курсивом, абзац с ролью в комиссиях — курсивом с полужирным.';
    $lines[] = '- Фотографии в биографии не вставлялись: это отдельный шаг.';
    $lines[] = '- Слаги — транслит по правилам `import-drupal.php`, не длиннее 60 символов.';
    $lines[] = '';

    $lines[] = '## Уже существовали';
    $lines[] = '';

    $existingRecords = array_values(array_filter(
        $records,
        static fn(array $record): bool => $record['status'] === 'existing',
    ));

    if ($existingRecords === []) {
        $lines[] = 'Нет.';
    } else {
        $lines[] = '| Каталог | Заголовок | Источник |';
        $lines[] = '|---|---|---|';

        foreach ($existingRecords as $record) {
            $lines[] = '| `' . $record['existing_slug'] . '` | ' . $record['existing_title']
                . ' | `' . $record['source'] . '` |';
        }

        $titleDiff = array_values(array_filter(
            $existingRecords,
            static fn(array $record): bool => trim((string) $record['existing_title']) !== trim((string) $record['title']),
        ));

        if ($titleDiff !== []) {
            $lines[] = '';
            $lines[] = '### Расхождения заголовков';
            $lines[] = '';
            $lines[] = 'Заголовки существующих страниц не менялись; при следующем шаге их стоит привести';
            $lines[] = 'к виду «ФАМИЛИЯ Имя Отчество. Округ № N (Район)».';
            $lines[] = '';
            $lines[] = '| Каталог | В источнике | Сейчас |';
            $lines[] = '|---|---|---|';

            foreach ($titleDiff as $record) {
                $lines[] = '| `' . $record['existing_slug'] . '` | ' . $record['title']
                    . ' | ' . $record['existing_title'] . ' |';
            }
        }
    }

    $lines[] = '';
    $lines[] = '## Особые случаи';
    $lines[] = '';

    $variants = array_values(array_filter(
        $records,
        static fn(array $record): bool => $record['header_order'] !== 'okrug,rayon,fio'
            || preg_match('/^Округ № \d+$/u', (string) $record['okrug_line']) !== 1
            || preg_match('/^\(.*\)$/u', (string) $record['rayon_line']) !== 1,
    ));

    if ($variants !== []) {
        $lines[] = '### Нестандартная шапка';
        $lines[] = '';
        foreach ($variants as $record) {
            $lines[] = '- `' . $record['source'] . '` — порядок `' . $record['header_order']
                . '`, строка округа `' . $record['okrug_line'] . '`, строка района `'
                . $record['rayon_line'] . '`.';
        }
        $lines[] = '';
    }

    $districts = [];
    foreach ($records as $record) {
        $districts[(int) $record['okrug']][] = $record;
    }
    $duplicateDistricts = array_filter($districts, static fn(array $group): bool => count($group) > 1);

    if ($duplicateDistricts !== []) {
        $lines[] = '### Один округ у нескольких биографий';
        $lines[] = '';
        foreach ($duplicateDistricts as $okrug => $group) {
            $names = array_map(
                static fn(array $record): string => '`' . $record['source'] . '` (' . $record['fio'] . ')',
                $group,
            );
            $lines[] = '- Округ № ' . $okrug . ': ' . implode(', ', $names) . '.';
        }
        $lines[] = '';
        $lines[] = 'Это может быть дефект исходных документов; страницы созданы для обеих биографий,';
        $lines[] = 'номер округа не исправлялся.';
        $lines[] = '';
    }

    $short = array_values(array_filter(
        $records,
        static fn(array $record): bool => (int) $record['chars'] < 1000,
    ));

    if ($short !== []) {
        $lines[] = '### Короткие биографии (меньше 1000 символов)';
        $lines[] = '';
        foreach ($short as $record) {
            $lines[] = '- `' . $record['source'] . '` — ' . $record['chars'] . ' символов, '
                . $record['paragraphs'] . ' абзацев.';
        }
        $lines[] = '';
    }

    $long = array_values(array_filter(
        $records,
        static fn(array $record): bool => (int) $record['chars'] > 25000,
    ));

    if ($long !== []) {
        $lines[] = '### Длинные биографии (больше 25 000 символов)';
        $lines[] = '';
        foreach ($long as $record) {
            $lines[] = '- `' . $record['source'] . '` — ' . $record['chars'] . ' символов.';
        }
        $lines[] = '';
    }

    $cut = array_values(array_filter(
        $records,
        static fn(array $record): bool => (string) $record['slug_full'] !== (string) $record['slug'],
    ));

    if ($cut !== []) {
        $lines[] = '### Слаги, обрезанные до 60 символов';
        $lines[] = '';
        $lines[] = 'Исходный слаг длиннее 60 символов; обрезка по последнему дефису, как в';
        $lines[] = '`import-drupal.php`. Номер округа в таких слагах сохранён.';
        $lines[] = '';
        foreach ($cut as $record) {
            $lines[] = '- `' . $record['source'] . '`: `' . $record['slug_full'] . '` → `'
                . $record['slug'] . '`';
        }
        $lines[] = '';
    }

    $lines[] = '## По первой букве фамилии';
    $lines[] = '';
    $letters = [];
    foreach ($records as $record) {
        $letter = mb_strtoupper(mb_substr((string) $record['fio'], 0, 1, 'UTF-8'), 'UTF-8');
        $letters[$letter] = ($letters[$letter] ?? 0) + 1;
    }
    ksort($letters, SORT_STRING);
    $lines[] = '| Буква | Биографий |';
    $lines[] = '|---|---:|';
    foreach ($letters as $letter => $count) {
        $lines[] = '| ' . $letter . ' | ' . $count . ' |';
    }
    $lines[] = '';

    $lines[] = '## Ошибки';
    $lines[] = '';

    if ($errors === []) {
        $lines[] = 'Нет.';
    } else {
        foreach ($errors as $error) {
            $lines[] = '- ' . $error;
        }
    }

    $lines[] = '';
    $lines[] = '## Что не сделано';
    $lines[] = '';
    $lines[] = '- Не добавлены фотографии в тела биографий.';
    $lines[] = '- Не создан алфавитный раздел, страницы по буквам и превью.';
    $lines[] = '- Существующие ' . $exists . ' страниц не перезаписывались: их стоит сверить отдельно.';
    $lines[] = '';

    return implode("\n", $lines);
}

function writeFile(string $path, string $content): void
{
    $dir = dirname($path);

    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        fail("Не удалось создать каталог: {$dir}");
    }

    if (file_put_contents($path, $content) === false) {
        fail("Не удалось записать: {$path}");
    }
}

// ── Запуск ───────────────────────────────────────────────────────────────────

$options = parseOptions($argv, $root);
$docs    = findDocs((string) $options['source']);
$extracted = extractTexts($docs, (string) $options['cache'], (bool) $options['force']);
$existing  = existingPages((string) $options['out']);

$records = [];
$errors  = [];

foreach ($docs as $doc) {
    $source = basename($doc);
    $txt    = (string) $options['cache'] . '/' . pathinfo($doc, PATHINFO_FILENAME) . '.txt';

    try {
        $record = parseBiography(readText($txt), $source);
    } catch (Throwable $e) {
        $errors[] = '`' . $source . '`: ' . $e->getMessage();
        continue;
    }

    $record['slug']      = translit($record['title']);
    $record['slug_full'] = translit($record['title'], false);
    $record['status']    = 'new';
    $record['note']      = '';
    $record['existing_slug']  = '';
    $record['existing_title'] = '';

    $norm = normalizeFio($record['fio']);

    if (isset($existing[$norm])) {
        $record['status']         = 'existing';
        $record['existing_slug']  = $existing[$norm]['dir'];
        $record['existing_title'] = $existing[$norm]['title'];
        $record['note']           = 'совпадает с ' . $existing[$norm]['dir'];
    } elseif (is_dir((string) $options['out'] . '/' . $record['slug'])) {
        $record['status'] = 'collision';
        $record['note']   = 'каталог уже существует, ФИО не совпало';
    }

    $records[] = $record;
}

if ($options['mode'] === 'write') {
    foreach ($records as &$record) {
        if ($record['status'] !== 'new') {
            continue;
        }

        writePage(
            (string) $options['out'],
            (string) $record['slug'],
            (string) $record['title'],
            (string) $record['body'],
        );

        $record['status'] = 'written';
        $record['note']   = 'записана';
    }
    unset($record);
}

writeCsvFile((string) $options['csv'], $records);
writeFile(
    (string) $options['report'],
    renderReport($options, $root, $records, $errors, count($docs), count($extracted)),
);

$written  = count(array_filter($records, static fn(array $r): bool => $r['status'] === 'written'));
$new      = count(array_filter($records, static fn(array $r): bool => $r['status'] === 'new'));
$newTotal = $new + $written;
$exists   = count(array_filter($records, static fn(array $r): bool => $r['status'] === 'existing'));
$collide  = count(array_filter($records, static fn(array $r): bool => $r['status'] === 'collision'));

printf(
    "Документов: %d; новых: %d; записано: %d; уже было: %d; конфликтов: %d; ошибок: %d.\n",
    count($docs),
    $newTotal,
    $written,
    $exists,
    $collide,
    count($errors),
);
printf("Отчёт: %s\n", relativePath((string) $options['report'], $root));
printf("Таблица: %s\n", relativePath((string) $options['csv'], $root));

if ($errors !== []) {
    exit(1);
}
