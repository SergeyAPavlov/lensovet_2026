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
