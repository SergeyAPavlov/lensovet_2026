# Ленсовет

Сайт «Ленсовет» на статическом генераторе
[ForkGen](https://github.com/SergeyAPavlov/StaticForkJoinGenerator) 1.2.0: страницы собираются
из Markdown-контента и HTML-шаблонов в готовый каталог `build/`, без базы данных и PHP на
хостинге. Для GitHub Pages сайт публикуется снимком в `docs/` командой `composer publish`.

## Что нужно

- PHP >= 8.1 (проверено на 8.1 и 8.3);
- Composer 2;
- соседние рабочие копии зависимостей (см. `composer.json`, репозитории типа `path`):

  ```
  C:\Work\forkgen   — генератор, пакет sergeyapavlov/forkgen 1.2.0
  C:\Work\fj        — sergeyapavlov/php-fork-join, dev-master
  C:\Work\lensovet  — этот проект
  ```

  Генератор и php-fork-join подключены как path-репозитории, поэтому правки в них сразу
  видны сайту без переустановки. Когда пакеты опубликованы, замените `path` на `vcs`/Packagist
  в `composer.json`.

## Установка

```powershell
composer install
composer mockups      # шаблоны из регионов макетов: site/mockups/*.html -> site/templates/<макет>/
composer build        # сборка сайта в build/
```

## Команды

| Команда | Что делает |
|---|---|
| `composer build` | собрать сайт в `build/` и скопировать оверлей `site/publish/` (CNAME, `.nojekyll`, заглушки старых адресов) |
| `composer publish` | пересобрать чистый `docs/` и скопировать туда `site/publish/` — снимок для GitHub Pages |
| `composer refresh-legacy` | пересобрать заглушки старых адресов в `site/publish/` после правки `site/legacy.json`, `base_url` или `build/404.html` |
| `composer serve` | собрать и поднять dev-сервер на <http://localhost:8000> с пересборкой при изменениях |
| `composer mockups` | скомпилировать шаблоны блоков из регионов макета (спецификация, раздел 29) |
| `composer check` | сравнить `site/templates` с макетами, ничего не записывая (`--check`) |
| `composer check-paths` | проверить, что в `build/` только строчная латиница, цифры, `-`, `_`, `.` (или `composer check-paths -- docs` для `docs/`) |

Те же действия напрямую: `php vendor/bin/forkgen build --config=site/config.php`
(`--clean`, `--output-dir=...`, `--now=...`), `php vendor/bin/forkgen mockups --config=site/config.php --check`,
`php vendor/bin/forkgen serve --config=site/config.php --port=8000`,
`php tools/publish-docs.php`, `php tools/copy-publish.php build`, `php tools/check-paths.php [build|docs]`,
`php tools/build-legacy.php site/publish`.

`composer build` и `composer publish` запускают ForkGen через `tools/forkgen-quiet.php`:
в ForkGen 1.2.0 нет `--quiet`/`--verbose`, поэтому обёртка убирает из отчёта только
строки `skipped: … (unchanged)` инкрементальной сборки (и пустой заголовок `skipped:`),
оставляя сводку, ошибки, предупреждения и причины `no route`/`uses now`.

## Структура

```
site/
  config.php            конфигурация сборки (раздел 2 спецификации)
  routes.yaml           маршруты, коллекции, глобальные vars (раздел 4)
  legacy.json           карта старых адресов Drupal → новые страницы
  content/              контент: каталог = страница, файл = поле (раздел 3)
    title.md, body.md   главная
    about/              «О совете»
    news/               лента + записи news/<слаг>/ (66)
    obituaries/         некрологи /obituaries/<слаг>/ (16); список — /tags/nekrologi/
    bio/                биографии депутатов /bio/<слаг>/ (380) и индекс списка
    gallery/            фотогалереи /gallery/: день 4 апреля и три альбома
    info/               служебные страницы архива /info/<слаг>/ (3)
    chronicle/          книга «Хроника последнего Ленсовета»: индекс, главы, приложения
    tags/               индекс рубрик /tags/
    not-found/          содержимое build/404.html
    .import.json        манифест переноса архива: nid → маршрут (скрытый, генератор не читает;
                        у импортированных некрологов маршруты исторические — news/…, раздел 5.13)
  templates/            шаблоны блоков (раздел 7)
    article/            СГЕНЕРИРОВАНО из site/mockups/article.html: open, body
    listing/            СГЕНЕРИРОВАНО из site/mockups/listing.html: open, list,
                        list-empty, foot
    tags/               СГЕНЕРИРОВАНО из site/mockups/tags.html: open, item, foot
    term/               СГЕНЕРИРОВАНО из site/mockups/term.html: open
    home/               СГЕНЕРИРОВАНО из site/mockups/home.html: hero, news,
                        news-empty, explore, foot
    site/               СГЕНЕРИРОВАНО из site/mockups/site.html: каркас страницы
    bio/                ручные шаблоны биографий: page, list, letters, people-*
    gallery/            ручные шаблоны фотогалерей: день, альбом, карточка списка
    obituary/           ручные шаблоны некролога: open и body
    partials/           ручные партиалы: sprite (иконки), value-head (<head> рубрики),
                        bio-head (<head> биографии), bio-alphabet (панель букв)
    news-item.html      карточка записи (шаблон повторителя), page.html — страница
    home-news-item.html элемент компактного списка новостей на главной
  static/               статика; копируется в build/static/ и доступна как site.assets_url
    css/style.css       оформление всего сайта
    js/site.js          мобильное меню (кнопка «Разделы»)
    img/                герб (crest.png), знак-корабль (ship-mark.svg, ship.svg), фото шапки
  mockups/              макеты страниц для компилятора шаблонов
    site.html           каркас: регионы head, topbar, header, layout-open, nav,
                        panels, layout-close, footer
    home.html           главная: hero, news, news-empty, explore, foot
    article.html        материал: open, body
    listing.html        лента и разделы: open, list, list-empty, foot
    term.html           рубрика: open
    tags.html           индекс рубрик: open, item, foot
  publish/              оверлей публикации: CNAME, .nojekyll и заглушки старых адресов
specs/
  spec.md               спецификация ForkGen 1.2.0
  user-guide.md         руководство пользователя ForkGen 1.2.0
  project-spec.md       спецификация сайта и переноса архива
  url-renames.md        таблица старых и новых URL (редиректы 301)
  legacy-urls.md        адреса Drupal → страницы-заглушки и новые URL
docs/                   опубликованный снимок сайта для GitHub Pages (генерируется, коммитится)
tools/
  build-legacy.php      пересборка заглушек старых адресов в site/publish/ (или указанный каталог)
  copy-publish.php      копирование site/publish/ в build/ или docs/ с защитой от перезаписи
  publish-docs.php      публикация: forkgen build --output-dir=docs --clean + оверлей + check-paths
  check-paths.php       проверка имён путей в build/ или docs/
  forkgen-quiet.php     запуск forkgen с кратким отчётом (без строк skipped … (unchanged))
build/                  результат локальной сборки (в git не попадает)
var/                    кэш инкрементальной сборки (в git не попадает)
```

## Как это устроено

- Страница — каталог в `site/content`; `title.md` и `body.md` есть у каждой, запись ленты
  добавляет `teaser.md`, `tags.md`, `rubrics.html` и `node_id.md`. Ссылка на материал —
  `/news/<каталог>/`, на некролог — `/obituaries/<каталог>/`, на страницу архива —
  `/info/<каталог>/`, на биографию депутата — `/bio/<каталог>/`, на главу хроники —
  `/chronicle/<каталог>/`.
  Все каталоги, файлы и URL — только строчная латиница (раздел 3.1 проектной спеки).
- Маршрут `/` собирается из четырёх блоков: `home/hero` (открывает `<main>`), список
  новостей (`wrap: home/news`, `empty: home/news-empty`), `home/explore` и `home/foot`
  (закрывает `<main>`, подключает правую колонку и подвал). На главной десять свежих
  материалов выводятся компактным списком `home-news-item`; полная лента — `/news/`.
  Вёрстку блоков правят в `site/mockups/home.html`, а затем запускают `composer mockups`.
- Каркас документа (`doctype`, `<head>`, шапка, боковые колонки, подвал) — шаблоны `site/*`
  из `site/mockups/site.html`. Страница подключает их через `{{ include "site/head" }}`,
  `site/topbar`, `site/header`, `site/layout-open`, `site/nav`, `site/panels`,
  `site/layout-close`, `site/footer`. Регионы не вкладываются друг в друга (раздел 29.8):
  внутри `site/*` можно включать только партиалы, у которых нет собственных регионов.
- Материал (`/news/<слаг>/`) — блоки `article/open`, `article/body` и закрывающий
  `home/foot`: крошки, рубрики, текст в `.prose`. Поля материала: `title`, `node_id`
  (друпаловский nid — порядок ленты), `tags` (значения через запятую — из них строятся
  страницы рубрик), `rubrics.html` (те же рубрики ссылками — для шапки и карточки),
  `teaser` (тизер в ленте), `body`. Некрологи не входят в `/news/`: они лежат в
  `site/content/obituaries/`, собираются маршрутом `/obituaries/*` шаблонами
  `obituary/open` и `obituary/body`, а их список — та же рубрика `/tags/nekrologi/`.
- Две ссылки архива вели на файлы `/files/…`: `vdovin.pdf` и `ustavspb2.doc` скачаны с
  `lensovet.su`, лежат в каталогах своих записей в `site/content/news/`, ссылки в текстах
  относительные, а генератор копирует файлы в сборку как ассеты каталога.
- Служебная страница архива (`/info/<слаг>/`) — маршрут `/info/*` с шаблоном `page.html`:
  заголовок, крошки и текст в `.prose`. Так собраны три страницы: «О проекте», «Работа сайта
  восстановлена» и «Ленсовет XXI созыва».
- Биография депутата (`/bio/<слаг>/`) — блоки `bio/page-open` и `bio/page-body`: большой
  портрет в левой колонке (`image.html`), крошки, алфавит, текст. Список `/bio/` выводит
  все 380 карточек на одной странице; страницы букв `/bio/letters/<слаг>/` показывают те же
  карточки с малым портретом (`smallimage.html`) по 25 на страницу. Буквы строит коллекция
  `bios` по полю `letter` (`Ё` объединена с `Е`), порядок задаёт скрытое поле `sort_name`.
  Портреты лежат в каталоге самой биографии: `photo.jpg`, `photo-small.jpg`, у 14 анкет
  без снимка — `photo.svg` с инициалами.
- Хроника (`/chronicle/`) — индекс книги, `/chronicle/<глава>/` — отдельная страница главы
  или приложения; все они собраны шаблоном `page.html`, оглавление ведёт на главы, а внизу
  каждой главы есть ссылка назад. Источник — `materials/2006 Ленсовет/Хроника+.doc`.
- Фотогалереи (`/gallery/`) — три альбома юбилейного заседания 4 апреля 2005 года: Павла
  Цыпленкова (28 снимков), Сергея Рябова (47) и Сергея Павлова (215). На странице дня
  ссылки на альбомы, на странице альбома — только уменьшенные снимки, каждый ведёт на
  большой файл. Снимки скачаны с `http://lensovet.su/` и лежат рядом с `body.html` в
  `site/content/gallery/<альбом>/` вместе с полями `title`, `photos`, `sort_order`.
- Лента `/news/` — `listing/open`, повторитель по подкаталогам с `wrap: listing/list`
  и `listing/foot` с пагинацией (`paginate: { per_page: 25 }`). В ленте 66 материалов,
  поэтому страниц три: `/news/`, `page/2/` и `page/3/`; некрологи в неё не попадают.
- Рубрики — коллекция по значению поля (раздел 26): `collections.tags` читает `tags.md`
  записей новостей и некрологов (`source: "/**"`), страницы `/tags/<слаг>/` строит индекс
  коллекции (`term/open` + карточки + `listing/foot`), а `/tags/` — обычная страница по
  каталогу `content/tags`
  со списком виртуальных каталогов (`tags/open`, `tags/item`, `tags/foot`). Ссылки на
  рубрики в шапке материала и в карточке печатает поле `rubrics.html` (26.6).
- Пункты меню, у которых ещё нет материалов, объявлены в `collections.tags.values`:
  генератор строит для них пустые страницы `/tags/<слаг>/` со счётчиком 0, и они
  наполнятся сами, когда у записей появится соответствующий тег. Фотогалерея 4 апреля
  вынесена из рубрик в `/gallery/`, поэтому её значения в `values` больше нет. Форум не
  переносится: страницы `/tags/forum/` нет, поэтому ссылок на неё в меню и подвале нет.
- Статические страницы (`/about`, 404) и страницы архива (`/info/<слаг>/`) собирает
  `templates/page.html`; `<head>` страницы рубрики — партиал `partials/value-head`, потому
  что у виртуального каталога нет поля `title`, а есть `page.value`.
- Пагинация: `page.prev_url`/`page.next_url` на границах пустые, такие ссылки скрывает
  CSS (`a[href=""]`), а на единственной странице прячется весь `.pager`.
- Старые адреса Drupal (`/node/<nid>`, `/taxonomy/term/<tid>`, `/node/feed`, `/image`,
  `/forum`) получают 153 страницы-заглушки: «Страница переехала, см. по ссылке» и ссылка
  на актуальный материал. Их нельзя сделать обычными страницами `site/content`: генератор
  отклоняет каталоги `content/node/59` и `content/taxonomy/term/49` — имя должно начинаться
  с буквы. Готовые заглушки лежат в `site/publish/` и копируются в `build/` и `docs/`
  скриптом `tools/copy-publish.php` (без перезаписи чужих файлов). Пересобрать их после
  правки карты, `base_url` или `build/404.html` можно командой `composer refresh-legacy`:
  `tools/build-legacy.php` берёт каркас готового `build/404.html`, подставляет старый
  заголовок, canonical на новый адрес, `noindex` и пишет `site/publish/node/59/index.html`,
  `site/publish/taxonomy/term/49/index.html` и т. п. Карта — `site/legacy.json`, таблица —
  `specs/legacy-urls.md`; в `sitemap.xml` заглушки не входят.
- `base_url` в `site/routes.yaml` равен `https://lensovet.su`: от него зависят `page.url`
  в `<link rel="canonical">`, `build/sitemap.xml` и canonical заглушек. Домен также указан
  в `site/publish/CNAME`.

## Рабочий цикл

1. Контент: правьте Markdown в `site/content`, сборка — `composer build`.
2. Вёрстка: регион макета в `site/mockups/*.html` → `composer mockups` → `composer build`.
   `composer check` показывает расхождения между макетами и `site/templates` (код 1 при
   расхождениях, удобно для CI).
3. Просмотр: `composer serve` (пересборка при изменении файлов).
4. Публикация: `composer publish` — пересобирает чистый `docs/`, копирует туда `site/publish/`
   и проверяет имена путей. Снимок `docs/` коммитится в `master`; в GitHub Pages источник
   должен быть `master` / `/docs`.
5. Если меняли `site/legacy.json`, `base_url`, `build/404.html` или удаляли/переносили
   страницы, на которые ведут старые адреса: `composer refresh-legacy` → `composer build` →
   `composer publish`.

## Публикация на GitHub Pages

`composer publish` (скрипт `tools/publish-docs.php`) выполняет три шага:

1. `php vendor/bin/forkgen build --config=site/config.php --output-dir=docs --clean` —
   собирает актуальный сайт в чистый `docs/` (так `docs/` не смешивается со
   спецификациями — они лежат в `specs/`).
2. `php tools/copy-publish.php docs` — копирует оверлей `site/publish/`: `CNAME` с доменом
   `lensovet.su`, пустой `.nojekyll` (отключает обработку Jekyll) и 153 заглушки старых
   адресов. Скрипт не перезаписывает чужие файлы: если путь в цели занят не прежней копией
   оверлея, он выводит конфликты и останавливается; манифесты копий лежат в
   `var/publish-copies/` (в git не попадают).
3. `php tools/check-paths.php docs` — проверяет, что в `docs/` только строчная латиница,
   цифры, `-`, `_` и `.` (кроме технических `CNAME` и `.nojekyll` в корне).

Локальная сборка `composer build` копирует тот же оверлей в `build/` через
`tools/copy-publish.php build`.

## Чего пока нет

- Дат публикации: в базе старого сайта есть только `created`, и по нему порядок ленты
  совпадает с порядком nid, поэтому даты не переносятся, а порядок задаёт `node_id.md`.
  `date.md` остался у записей-примеров; шаблоны дату не печатают, в шапке материала —
  «Материал из архива».
- Части фотографий: 27 снимков новостей и некрологов скачаны с сайта `http://lensovet.su/` и лежат
  в каталогах записей (23 jpg, 3 png, 1 gif; `body.md` ссылается на них Markdown-картинками).
  Две заглушки `<div class="note"><p>Фотография отсутствует…</p></div>` остались — снимки
  Гладкова с `novayagazeta.spb.ru` и `img.rosbalt.ru` недоступны; единая точка поиска — текст
  `Фотография отсутствует`. У 14 из 380 биографий портрета нет — в каталоге стоит `photo.svg`
  с инициалами (раздел 5.11 проектной спеки). Фотогалереи 4 апреля 2005 года перенесены
  отдельно в `/gallery/` (раздел 5.12).
- Автоматических 301 с адресов Drupal нет: на `/node/59`, `/taxonomy/term/52`, `/node/feed`
  и других старых адресах стоят страницы-заглушки со ссылкой на новый материал (раздел
  «Как это устроено», `specs/legacy-urls.md`). Ссылки внутри перенесённых текстов уже
  переписаны на `/news/…`, `/obituaries/…`, `/info/…` и `/bio/…`; ссылки на отложенные
  материалы остались текстом без ссылки.
- Просмотры («16604 reads»), «Кто на сайте», «Популярное сегодня», RSS-лента и поиск по
  архиву — динамические возможности старого сайта; статическая сборка их не воспроизводит:
  ссылка на RSS убрана, поиска в оформлении нет, служебная полоса содержит только примечание
  о городе и периоде архива.
- Комментарии: на старом сайте они были за логином; здесь не реализованы.

## Перенос архива Drupal 6

Контент импортирован из выгрузки `materials/` утилитой `tools/import-drupal.php` — разово:
в сборке она не участвует, для сборки и проверок её команды не нужны. Повторный прогон имеет
смысл только если вернуться к `materials/` (каталога в git нет):

```
php tools/import-drupal.php --report     # отчёт var/import-report.md, только чтение
php tools/import-drupal.php --write      # тот же отчёт + контент в site/content
```

- Отчёт описывает источники, типы узлов, карту рубрик, картинки, ссылки, дефекты текста
  и итог переноса — читайте его перед `--write`.
- `--write` писал 77 материалов в `site/content/news/` и 11 страниц в `site/content/info/`.
  Позже 8 биографий перенесены в `site/content/bio/` (раздел 5.11 проектной спеки), в `info`
  остались 3 служебные страницы. Утилита это учитывает: биографии пишет в `bio/…`, служебные —
  в `info/…`, каталоги находит по манифесту `site/content/.import.json`. Но тела и заголовки она
  перезаписывает из выгрузки, поэтому правки после импорта (округа в заголовках, ссылки,
  восстановленные снимки) пропадут — на рабочей копии её не запускать. Позже 16 материалов
  с тегом «Некрологи» перенесены в `site/content/obituaries/`; утилита об этом разделе не
  знает и при повторном `--write` вернула бы их в `news/`.
- Биографии депутатов перенесены отдельно утилитой `tools/import-biographies.php` из
  `materials/2006 Ленсовет/Тексты` (по умолчанию пишет в `site/content/bio`), портреты —
  разовым `var/import-portraits.php` (в git не попадает). Обе утилиты архивные: готовый
  контент `site/content/bio` лежит в git.
- Каталоги, которые утилита не создавала, она не перезаписывает: чужой слаг получает
  суффикс `-<nid>`. Слаги латинские, длинные заголовки режутся по границе слова.
- Переносятся только `story` и `page`; `image` и `forum` и снятые с публикации материалы
  отложены. Фотогалереи 24/25/26 утилита не импортирует — они добавлены вручную в
  `site/content/gallery/` (раздел 5.12 проектной спеки).
- Ссылки на вложения `/files/…` переписываются в относительные: два файла (`vdovin.pdf`,
  `ustavspb2.doc`) скачаны с `lensovet.su` в каталоги записей и коммитятся вместе с контентом;
  сама утилита файлы не скачивает.

## Замечания

- Тексты в `site/content/news`, `site/content/obituaries`, `site/content/bio`,
  `site/content/info` и `site/content/chronicle` — архив 2003–2018 годов; записи
  `charter`, `first-meeting`, `jubilee-2010`, `nekrolog-aksakov`, `vdk-protocols`,
  `website` — прежние примеры оформления (`node_id.md` = 0, они в конце ленты;
  `nekrolog-aksakov` теперь лежит в `obituaries/`).
- Рубрики в шапке материала и в карточке — ссылки из поля `rubrics.html`: печатать значение
  поля ссылкой генератор пока не умеет (задание §30 спеки ForkGen, версия 1.3), поэтому
  разметка пока живёт в контенте. Пока поле есть, `tags.md` (значения для коллекции) и
  `rubrics.html` (ссылки) надо держать согласованными; после появления `{{ tags|links }}`
  поле удаляется без правок вёрстки. Слаги рубрик — транслит (`Хроника` → `/tags/hronika/`):
  это правило раздела 3.1 проектной спеки, проверяется `composer check-paths`.
- Переименования опубликованных URL фиксируются в `specs/url-renames.md`; старые адреса
  должны отвечать 301 на новые. Адреса Drupal (`/node/…`, `/taxonomy/term/…`) — отдельная
  таблица `specs/legacy-urls.md`: для них собираются заглушки, а не 301.
- Коммитятся `composer.lock`, `docs/` и `site/publish/`; `vendor/`, `build/`, `var/` — нет.
- `site/templates/<макет>/*.html` генерируются компилятором, но коммитятся: сборка не
  требует запускать `mockups`. Править их вручную бессмысленно — следующая компиляция
  перезапишет.
- В макетах стоят плейсхолдеры (`{{ title|text }}`, `{{ items }}`), поэтому файл макета в
  браузере показывает их как текст. Готовую страницу смотрите в `build/index.html` или через
  `composer serve`. Каркас в макетах страниц не дублируется — он подключается из `site.html`.
- Спецификации в `specs/` — копия документации генератора версии 1.2.0 в редакции коммита
  `61dec22` (и проектные документы сайта); при обновлении ForkGen обновите и её (источник:
  `../forkgen/docs`). `docs/` — опубликованный снимок сайта для GitHub Pages, его
  пересобирает `composer publish`.
