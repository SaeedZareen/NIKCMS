"use strict";
window.CMS_T = (() => {
  let dict;
  return (key) => {
    try {
      dict ??= JSON.parse(document.getElementById("ui-dictionary").value);
      return dict[key] ?? key;
    } catch (e) {
      return key;
    }
  };
})();
// Publishing/restoring only acts on a stored revision; prohibit accidental stale actions.
document.addEventListener("DOMContentLoaded", () => {
  const form = document.querySelector("[data-draft-form]");
  if (!form) return;
  const controls = [...document.querySelectorAll("[data-requires-saved]")];
  const note = document.querySelector("[data-dirty-note]");
  let dirty = false;
  const update = () => {
    dirty = true;
    for (const b of controls) b.disabled = true;
    if (note) note.hidden = false;
  };
  if (form.dataset.invalid === "true") update();
  form.addEventListener("input", update);
  form.addEventListener("change", update);
  form.addEventListener("submit", () => {
    dirty = false;
  });
  window.addEventListener("beforeunload", (event) => {
    if (dirty) {
      event.preventDefault();
      event.returnValue = "";
    }
  });
});

// Let Bootstrap reveal the tab owning a required field before focusing it.
document.addEventListener(
  "invalid",
  (event) => {
    const field = event.target;
    const pane = field.closest?.(".tab-pane");
    if (!pane || pane.classList.contains("active")) return;
    const tab = document.querySelector(
      '[data-bs-target="#' + CSS.escape(pane.id) + '"]',
    );
    if (tab && window.bootstrap) {
      bootstrap.Tab.getOrCreateInstance(tab).show();
      requestAnimationFrame(() => field.focus());
    }
  },
  true,
);

// A configurable white-label navbar can contain longer translated labels or more
// items than the NIKSA preset. Measure the rendered controls; use the existing
// Bootstrap collapse, rather than wrapping the navigation to a second row.
document.addEventListener("DOMContentLoaded", () => {
  const nav = document.querySelector(".site-navbar");
  if (!nav) return;
  const wrap = nav.querySelector(".navbar-inner"),
    brand = nav.querySelector(".site-brand");
  const menu = nav.querySelector(".navbar-nav"),
    actions = nav.querySelector(".site-actions");
  if (!wrap || !brand || !menu || !actions) return;
  let last = -1;
  function adapt(force = false) {
    const width = wrap.clientWidth;
    if (!force && width === last) return;
    last = width;
    nav.classList.remove("is-compact");
    const frame = nav.closest(".site-frame");
    if (frame.clientWidth < 1200) return;
    const style = getComputedStyle(wrap);
    const available =
      width - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
    const need =
      brand.getBoundingClientRect().width +
      menu.scrollWidth +
      actions.scrollWidth +
      24 +
      16;
    if (need > available) nav.classList.add("is-compact");
  }
  adapt(true);
  if ("ResizeObserver" in window)
    new ResizeObserver(() => adapt()).observe(wrap);
  else window.addEventListener("resize", () => adapt());
  document.fonts?.ready.then(() => adapt(true));
});
