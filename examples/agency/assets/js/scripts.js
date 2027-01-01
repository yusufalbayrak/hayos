/* Agency - Start Bootstrap (MIT) / HayOS uyarlaması */
window.addEventListener('DOMContentLoaded', () => {
  const nav = document.getElementById('mainNav');
  if (nav) {
    const shrink = () => {
      if (window.scrollY === 0) nav.classList.remove('navbar-shrink');
      else nav.classList.add('navbar-shrink');
    };
    shrink();
    document.addEventListener('scroll', shrink, { passive: true });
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
