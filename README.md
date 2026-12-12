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
composer mockups      # шаблоны главной из макета: site/mockups/home.html -> site/templates/home/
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
    not-found/          содержимое build/404.html
  templates/            шаблоны блоков (раздел 7)
    home/               СГЕНЕРИРОВАНО из site/mockups/home.html, руками не править
    partials/           общие куски: head, nav, foot, pager
  static/               статика; копируется в build/static/ и доступна как site.assets_url
  mockups/              макеты страниц для компилятора шаблонов
docs/
  spec.md               спецификация ForkGen 1.2.0
  user-guide.md         руководство пользователя ForkGen 1.2.0
build/                  результат сборки (в git не попадает)
var/                    кэш инкрементальной сборки (в git не попадает)
```

## Как это устроено

- Страница — каталог в `site/content`; `title.md`, `date.md`, `body.md` — её поля.
  Ссылка на запись — `/news/<каталог>/`.
- Маршрут `/` собирается из трёх блоков: `home/hero`, список новостей (`wrap: home/news`,
  `empty: home/news-empty`) и `home/foot`. Первые три шаблона — из макета, поэтому вёрстку
  главной правят в `site/mockups/home.html`, а затем запускают `composer mockups`.
- Блоки конкатенируются без разделителей, каркас документа (`<html>`, `<head>`, `<body>`)
  собирают партиалы `partials/site-head` и `partials/site-foot`.
- Лента `/news` использует пагинацию (`paginate: { per_page: 5 }`); у отсутствующей
  страницы `page.prev_url`/`page.next_url` пустые, такие ссылки скрывает CSS.
- `base_url` в `site/routes.yaml` — замените `https://lensovet.example` на настоящий домен:
  от него зависят `page.url` в `<link rel="canonical">` и `build/sitemap.xml`.

## Рабочий цикл

1. Контент: правьте Markdown в `site/content`, сборка — `composer build`.
2. Вёрстка страниц: шаблоны в `site/templates` (кроме `templates/home`).
3. Вёрстка главной: макет `site/mockups/home.html` → `composer mockups` → `composer build`.
   `composer check` показывает расхождения между макетом и `site/templates/home` (код 1 при
   расхождениях, удобно для CI).
4. Просмотр: `composer serve` (пересборка при изменении файлов).
5. Публикация: содержимое `build/` целиком на статический хостинг.

## Замечания

- Тексты и даты в `site/content` — заготовка: замените их на реальные материалы совета.
- Коммитится `composer.lock`; `vendor/`, `build/`, `var/` — нет.
- `site/templates/home/*.html` генерируются компилятором, но коммитятся: сборка не требует
  запускать `mockups`. Править их вручную бессмысленно — следующая компиляция перезапишет.
- Документация в `docs/` — копия документации генератора версии 1.2.0; при обновлении
  ForkGen обновите и её (источник: `../forkgen/docs`).
