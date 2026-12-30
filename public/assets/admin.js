// Wire the real Basecoat sidebar's public toggle() method to a CSP-safe trigger.
// Basecoat retains focus, keyboard, media-query and accessibility state ownership.
document.addEventListener('click', event => {
  const trigger = event.target instanceof Element ? event.target.closest('button[data-sidebar-toggle]') : null;
  if (!trigger) return;
  const sidebar = document.getElementById(trigger.dataset.sidebarToggle);
  if (sidebar && typeof sidebar.toggle === 'function') sidebar.toggle();
});
document.documentElement.dataset.runtime = 'ready';
// Some WebKit resize paths lag the component's range media query change event.
// On breakpoint crossing, use its own open/close API; never duplicate focus handling.
const mobileQuery = window.matchMedia('(max-width: 767px)');
let previousMobile = mobileQuery.matches;
function syncSidebarBreakpoint() {
  const mobile = mobileQuery.matches;
  if (mobile === previousMobile) return;
  previousMobile = mobile;
  const sidebar = document.querySelector('.sidebar');
  if (!sidebar) return;
  if (mobile && typeof sidebar.close === 'function') sidebar.close();
  if (!mobile && typeof sidebar.open === 'function') sidebar.open();
}
mobileQuery.addEventListener('change', syncSidebarBreakpoint);
window.addEventListener('resize', syncSidebarBreakpoint);
document.addEventListener('basecoat:initialized', event => {
  const sidebar = event.target;
  if (sidebar instanceof Element && sidebar.matches('.sidebar') && mobileQuery.matches && typeof sidebar.close === 'function') sidebar.close();
}, true);

// Native form validity remains active across tabs: reveal the owning panel on error.
document.addEventListener('invalid', event => {
  const panel=event.target instanceof Element?event.target.closest('.site-tabs [role="tabpanel"]'):null;
  if(panel && panel.hidden){
    const tab=document.getElementById(panel.getAttribute('aria-labelledby'));
    if(tab instanceof HTMLButtonElement)tab.click();
  }
},true);
