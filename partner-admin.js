// Shared by the partner pages. The colour theme and its toggle belong to admin-chrome.js, so this file
// no longer reads, writes or toggles it (two handlers on one button cancelled each other out).
document.addEventListener('DOMContentLoaded', () => {
  const menuShell = document.querySelector('[data-menu-shell]');
  const menuTrigger = document.querySelector('[data-menu-trigger]');
  const menuPanel = document.querySelector('[data-menu-panel]');

  const closeMenu = () => {
    if (!menuPanel || !menuTrigger) return;
    menuPanel.hidden = true;
    menuTrigger.setAttribute('aria-expanded', 'false');
  };

  const openMenu = () => {
    if (!menuPanel || !menuTrigger) return;
    menuPanel.hidden = false;
    menuTrigger.setAttribute('aria-expanded', 'true');
  };

  menuTrigger?.addEventListener('click', () => {
    if (menuPanel?.hidden === false) closeMenu();
    else openMenu();
  });

  document.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Node)) return;
    if (menuShell && !menuShell.contains(target)) closeMenu();
  });

  document.querySelectorAll('[data-dashboard-view-link]').forEach((link) => {
    link.addEventListener('click', () => {
      const view = link.getAttribute('data-dashboard-view-link') || 'home';
      try { window.localStorage.setItem('jg-dashboard-view', view); } catch (_error) { /* storage blocked */ }
    });
  });
});
