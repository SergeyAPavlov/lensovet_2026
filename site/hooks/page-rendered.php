<?php

declare(strict_types=1);

use ForkGen\Hook\PageResult;
use ForkGen\Log\Logger;

// Хук "page_rendered" (specs/spec.md, раздел 36.5): группа левого меню «Новости» приходит
// в готовый HTML уже раскрытой (<details class="nav-group" open>) на всех страницах.
//
// Разметку группы рисует шаблон site/templates/menu-group.html, а метку пункта даёт поле
// site/content/_menu/novosti/menu.md («Новости»). Хук ищет ровно эту пару: <details
// class="nav-group">, а сразу за ней <summary>Новости</summary>, и добавляет атрибут open.
// Если разметка или метка изменились, хук ничего не меняет и сборка не падает — остальные
// группы, как и раньше, раскрывает site/static/js/site.js (атрибут open ему не мешает).
// Замена одна и только по паре тегов, поэтому слово «Новости» в текстах статей и вторая
// группа с такой меткой не задеваются.

return static function (PageResult $page, Logger $logger): void {
    $page->html = (string) preg_replace(
        '~<details class="nav-group">(\s*<summary>Новости</summary>)~u',
        '<details class="nav-group" open>$1',
        $page->html,
        1,
    );
};
