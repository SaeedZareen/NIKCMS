// Wire the real Basecoat sidebar's public toggle() method to a CSP-safe trigger.
// Basecoat retains focus, keyboard, media-query and accessibility state ownership.
document.addEventListener('click', event => {
  const trigger = event.target instanceof Element ? event.target.closest('button[data-sidebar-toggle]') : null;
  if (!trigger) return;
  const sidebar = document.getElementById(trigger.dataset.sidebarToggle);
  if (sidebar && typeof sidebar.toggle === 'function') sidebar.toggle();
});
document.documentElement.dataset.runtime = 'ready';
