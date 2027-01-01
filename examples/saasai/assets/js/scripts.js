/* HayOS mobil menu + tema temel script (GSAP gerektirmez) */
(function () {
  function openMenu() {
    var btn = document.getElementById('collapse-btn');
    var items = document.getElementById('collapsed-header-items');
    if (!btn || !items) return;
    var open = false;
    btn.addEventListener('click', function () {
      open = !open;
      if (open) {
        items.classList.add('opacity-100');
        items.style.width = '60vw';
        btn.classList.remove('bi-list');
        btn.classList.add('bi-x');
      } else {
        items.classList.remove('opacity-100');
        items.style.width = '0vw';
        btn.classList.remove('bi-x');
        btn.classList.add('bi-list');
      }
    });
  }
  document.addEventListener('DOMContentLoaded', openMenu);
})();
