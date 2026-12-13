# Ленсовет

Сайт «Ленсовет» на статическом генераторе
[ForkGen](https://github.com/SergeyAPavlov/StaticForkJoinGenerator) 1.2.0: страницы собираются
из Markdown-контента и HTML-шаблонов в готовый каталог `build/`, без базы данных и PHP на
хостинге.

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
| `composer build` | собрать сайт в `build/` |
| `composer serve` | собрать и поднять dev-сервер на <http://localhost:8000> с пересборкой при изменениях |
| `composer mockups` | скомпилировать шаблоны блоков из регионов макета (спецификация, раздел 29) |
| `composer check` | сравнить `site/templates` с макетами, ничего не записывая (`--check`) |

Те же действия напрямую: `php vendor/bin/forkgen build --config=site/config.php`
(`--clean`, `--now=...`), `php vendor/bin/forkgen mockups --config=site/config.php --check`,
`php vendor/bin/forkgen serve --config=site/config.php --port=8000`.

## Структура

```
site/
  config.php            конфигурация сборки (раздел 2 спецификации)
  routes.yaml           маршруты, коллекции, глобальные vars (раздел 4)
  content/              контент: каталог = страница, файл = поле (раздел 3)
    title.md, body.md   главная
    about/              «О совете»
    news/               лента + записи news/<слаг>/
    info/               страницы архива /info/<слаг>/ (биографии депутатов)
    tags/               индекс рубрик /tags/
    not-found/          содержимое build/404.html
    .import.json        манифест переноса архива: nid → маршрут (скрытый, генератор не читает)
  templates/            шаблоны блоков (раздел 7)
    article/            СГЕНЕРИРОВАНО из site/mockups/article.html: open, body
    listing/            СГЕНЕРИРОВАНО из site/mockups/listing.html: open, list,
                        list-empty, foot
    tags/               СГЕНЕРИРОВАНО из site/mockups/tags.html: open, item, foot
    term/               СГЕНЕРИРОВАНО из site/mockups/term.html: open
    home/               СГЕНЕРИРОВАНО из site/mockups/home.html: hero, news,
                        news-empty, explore, foot
    site/               СГЕНЕРИРОВАНО из site/mockups/site.html: каркас страницы
    partials/           ручные партиалы: sprite (иконки), value-head (<head> рубрики)
    news-item.html      карточка записи (шаблон повторителя), page.html — страница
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
docs/
  spec.md               спецификация ForkGen 1.2.0
  user-guide.md         руководство пользователя ForkGen 1.2.0
  project-spec.md       спецификация сайта и переноса архива
build/                  результат сборки (в git не попадает)
var/                    кэш инкрементальной сборки (в git не попадает)
```

## Как это устроено

- Страница — каталог в `site/content`; `title.md` и `body.md` есть у каждой, запись ленты
  добавляет `teaser.md`, `tags.md`, `rubrics.html` и `rank.md`. Ссылка на материал —
  `/news/<каталог>/`, на страницу архива — `/info/<каталог>/`.
- Маршрут `/` собирается из четырёх блоков: `home/hero` (открывает `<main>`), список
  новостей (`wrap: home/news`, `empty: home/news-empty`), `home/explore` и `home/foot`
  (закрывает `<main>`, подключает правую колонку и подвал). Вёрстку этих блоков правят в
  `site/mockups/home.html`, а затем запускают `composer mockups`.
- Каркас документа (`doctype`, `<head>`, шапка, боковые колонки, подвал) — шаблоны `site/*`
  из `site/mockups/site.html`. Страница подключает их через `{{ include "site/head" }}`,
  `site/topbar`, `site/header`, `site/layout-open`, `site/nav`, `site/panels`,
  `site/layout-close`, `site/footer`. Регионы не вкладываются друг в друга (раздел 29.8):
  внутри `site/*` можно включать только партиалы, у которых нет собственных регионов.
- Материал (`/news/<слаг>/`) — блоки `article/open`, `article/body` и закрывающий
  `home/foot`: крошки, рубрики, текст в `.prose`. Поля материала: `title`, `rank` (порядок
  ленты: nid из старой базы), `tags` (значения через запятую — из них строятся страницы
  рубрик), `rubrics.html` (те же рубрики ссылками — для шапки и карточки), `teaser` (тизер
  в ленте), `body`.
- Две ссылки архива вели на файлы `/files/…`: `vdovin.pdf` и `ustavspb2.doc` скачаны с
  `lensovet.su`, лежат в каталогах своих записей в `site/content/news/`, ссылки в текстах
  относительные, а генератор копирует файлы в сборку как ассеты каталога.
- Страница архива (`/info/<слаг>/`) — маршрут `/info/*` с шаблоном `page.html`: заголовок,
  крошки и текст в `.prose`. Так перенесены биографии депутатов и служебные страницы.
- Лента `/news/` — `listing/open`, повторитель по подкаталогам с `wrap: listing/list`
  и `listing/foot` с пагинацией (`paginate: { per_page: 3 }`).
- Рубрики — коллекция по значению поля (раздел 26): `collections.tags` читает `tags.md`
  записей `/news/*`, страницы `/tags/<слаг>/` строит индекс коллекции (`term/open` +
  карточки + `listing/foot`), а `/tags/` — обычная страница по каталогу `content/tags`
  со списком виртуальных каталогов (`tags/open`, `tags/item`, `tags/foot`). Ссылки на
  рубрики в шапке материала и в карточке печатает поле `rubrics.html` (26.6).
- Статические страницы (`/about`, 404) и страницы архива (`/info/<слаг>/`) собирает
  `templates/page.html`; `<head>` страницы рубрики — партиал `partials/value-head`, потому
  что у виртуального каталога нет поля `title`, а есть `page.value`.
- Пагинация: `page.prev_url`/`page.next_url` на границах пустые, такие ссылки скрывает
  CSS (`a[href=""]`), а на единственной странице прячется весь `.pager`.
- `base_url` в `site/routes.yaml` — замените `https://lensovet.example` на настоящий домен:
  от него зависят `page.url` в `<link rel="canonical">` и `build/sitemap.xml`.

## Рабочий цикл

1. Контент: правьте Markdown в `site/content`, сборка — `composer build`.
2. Вёрстка: регион макета в `site/mockups/*.html` → `composer mockups` → `composer build`.
   `composer check` показывает расхождения между макетами и `site/templates` (код 1 при
   расхождениях, удобно для CI).
3. Просмотр: `composer serve` (пересборка при изменении файлов).
4. Публикация: содержимое `build/` целиком на статический хостинг.

## Чего пока нет

- Дат публикации: в базе старого сайта есть только `created`, и по нему порядок ленты
  совпадает с порядком nid, поэтому даты не переносятся, а порядок задаёт `rank.md`.
  `date.md` остался у записей-примеров; шаблоны дату не печатают, в шапке материала —
  «Материал из архива».
- Фотографий: снимки остались на сайте `http://lensovet.su/`, в выгрузке их нет. В телах
  вместо `<img>` стоит заглушка `<div class="note"><p>Фотография отсутствует…</p></div>`
  с путём файла; фотогалереи 24/25/26 не переносились вовсе. Единая точка поиска —
  текст `Фотография отсутствует`.
- Адресов старого сайта (`/node/59`, `/taxonomy/term/52`, `/node/feed`) нет: ссылки внутри
  перенесённых текстов переписаны на `/news/…` и `/info/…`, а ссылки на отложенные
  материалы остались текстом без ссылки. Редиректов с Drupal тоже нет.
- Просмотры («16604 reads»), «Кто на сайте», «Популярное сегодня», RSS-лента и поиск по
  архиву — динамические возможности старого сайта; статическая сборка их не воспроизводит:
  ссылка на RSS убрана, поиска в оформлении нет, служебная полоса содержит только примечание
  о городе и периоде архива.
- Комментарии: на старом сайте они были за логином; здесь не реализованы.
- Галереи: отдельного компонента нет; когда появятся файлы, снимки кладутся в каталог
  записи (`site/content/news/<слаг>/`) и вставляются Markdown-картинками в `body.md`.

## Перенос архива Drupal 6

Контент импортирован из выгрузки `materials/` утилитой `tools/import-drupal.php`
(она не участвует в сборке):

```
php tools/import-drupal.php --report     # отчёт var/import-report.md, только чтение
php tools/import-drupal.php --write      # тот же отчёт + контент в site/content
```

- Отчёт описывает источники, типы узлов, карту рубрик, картинки, ссылки, дефекты текста
  и итог переноса — читайте его перед `--write`.
- `--write` пишет 77 материалов в `site/content/news/` и 11 страниц в `site/content/info/`;
  повторный запуск обновляет те же каталоги: маршруты запоминает `site/content/.import.json`.
- Каталоги, которые утилита не создавала, она не перезаписывает: чужой слаг получает
  суффикс `-<nid>`. Слаги латинские, длинные заголовки режутся по границе слова.
- Переносятся только `story` и `page`; `image` и `forum`, снятые с публикации материалы
  и фотогалереи 24/25/26 отложены.
- Ссылки на вложения `/files/…` переписываются в относительные: два файла (`vdovin.pdf`,
  `ustavspb2.doc`) скачаны с `lensovet.su` в каталоги записей и коммитятся вместе с контентом;
  сама утилита файлы не скачивает.

## Замечания

- Тексты в `site/content/news` и `site/content/info` — архив 2003–2018 годов; записи
  `charter`, `first-meeting`, `jubilee-2010`, `nekrolog-aksakov`, `vdk-protocols`,
  `website` — прежние примеры оформления (`rank.md` = 0, они в конце ленты).
- Рубрики в шапке материала и в карточке — ссылки из поля `rubrics.html`: печатать значение
  поля ссылкой генератор пока не умеет (задание §30 спеки ForkGen, версия 1.3), поэтому
  разметка пока живёт в контенте. Пока поле есть, `tags.md` (значения для коллекции) и
  `rubrics.html` (ссылки) надо держать согласованными; после появления `{{ tags|links }}`
  поле удаляется без правок вёрстки.
- Коммитится `composer.lock`; `vendor/`, `build/`, `var/` — нет.
- `site/templates/<макет>/*.html` генерируются компилятором, но коммитятся: сборка не
  требует запускать `mockups`. Править их вручную бессмысленно — следующая компиляция
  перезапишет.
- В макетах стоят плейсхолдеры (`{{ title|text }}`, `{{ items }}`), поэтому файл макета в
  браузере показывает их как текст. Готовую страницу смотрите в `build/index.html` или через
  `composer serve`. Каркас в макетах страниц не дублируется — он подключается из `site.html`.
- Документация в `docs/` — копия документации генератора версии 1.2.0; при обновлении
  ForkGen обновите и её (источник: `../forkgen/docs`).
