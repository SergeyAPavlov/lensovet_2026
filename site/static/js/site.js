/* Мобильное меню: кнопка «Разделы» в шапке открывает левую колонку на узких экранах
   (site/static/js/site.js, подключён в шаблоне site/head). */
(function () {
  var toggle = document.querySelector('.nav-toggle');
  var sidebar = document.getElementById('sidebar');
  var backdrop = document.querySelector('.nav-backdrop');
  var closeBtn = document.querySelector('[data-nav-close]');

  if (!toggle || !sidebar) return;

  function setNav(open) {
    sidebar.classList.toggle('is-open', open);
    document.body.classList.toggle('nav-open', open);
    toggle.setAttribute('aria-expanded', String(open));
    if (backdrop) backdrop.hidden = !open;
  }

  toggle.addEventListener('click', function () {
    setNav(!sidebar.classList.contains('is-open'));
  });

  if (closeBtn) closeBtn.addEventListener('click', function () { setNav(false); });
  if (backdrop) backdrop.addEventListener('click', function () { setNav(false); });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') setNav(false);
  });
}());

/* Меню: пункт текущей страницы получает aria-current, а группа с ним раскрывается
   (<details class="nav-group">); на главной ссылка «Главная» получает класс is-active.
   Хвост page/N/ у страниц пагинации отбрасывается, чтобы подсвечивался раздел.
   Разметку меню собирает сайтовый блок menu (site/routes.yaml, шаблоны menu-*). */
(function () {
  var nav = document.querySelector('.site-nav');
  if (!nav) return;

  var path = location.pathname.replace(/page\/\d+\/$/, '');

  Array.prototype.forEach.call(nav.querySelectorAll('a[href]'), function (link) {
    if (link.pathname !== path) return;
    if (link.classList.contains('site-nav__home')) {
      link.classList.add('is-active');
    } else {
      link.setAttribute('aria-current', 'page');
    }
    var group = link.closest('.nav-group');
    if (group) group.open = true;
  });
}());
