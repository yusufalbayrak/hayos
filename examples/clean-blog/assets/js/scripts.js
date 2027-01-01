/* Clean Blog - Start Bootstrap (MIT) / HayOS uyarlaması */
window.addEventListener('DOMContentLoaded', () => {
  const mainNav = document.getElementById('mainNav');
  if (mainNav) {
    let scrollPos = 0;
    const headerHeight = mainNav.clientHeight;
    window.addEventListener('scroll', () => {
      const currentTop = document.body.getBoundingClientRect().top * -1;
      if (currentTop < scrollPos) {
        if (currentTop > 0 && mainNav.classList.contains('is-fixed')) mainNav.classList.add('is-visible');
        else mainNav.classList.remove('is-visible', 'is-fixed');
      } else {
        mainNav.classList.remove('is-visible');
        if (currentTop > headerHeight && !mainNav.classList.contains('is-fixed')) mainNav.classList.add('is-fixed');
      }
      scrollPos = currentTop;
    }, { passive: true });
  }
  document.querySelectorAll('[data-menu-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
      const target = document.querySelector(button.getAttribute('data-bs-target') || '');
      if (!target) return;
      const open = target.classList.toggle('show');
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });
});
