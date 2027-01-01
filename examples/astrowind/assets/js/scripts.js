/* AstroWind (MIT) / HayOS uyarlamasi: tema + mobil menu */
(function () {
  function applyTheme(theme) {
    var root = document.documentElement;
    if (theme === 'dark') root.classList.add('dark');
    else root.classList.remove('dark');
  }
  function storedTheme() {
    try {
      if (localStorage.getItem('theme') === 'dark') return 'dark';
      if (localStorage.getItem('theme') === 'light') return 'light';
    } catch (e) {}
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  applyTheme(storedTheme());
  document.addEventListener('DOMContentLoaded', function () {
    applyTheme(storedTheme());
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var dark = !document.documentElement.classList.contains('dark');
        applyTheme(dark ? 'dark' : 'light');
        try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) {}
      });
    });
    document.querySelectorAll('[data-menu-toggle]').forEach(function (btn) {
      var nav = document.querySelector('[data-mobile-nav]');
      if (!nav) return;
      btn.addEventListener('click', function () {
        var open = nav.hasAttribute('hidden');
        if (open) nav.removeAttribute('hidden'); else nav.setAttribute('hidden', '');
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    });
  });
})();
