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

// Use the official local Lucide sprite in dynamically created Basecoat controls.
window.CMS_ICON = (name,cls="icon") => {
  const aliases={"trash":"trash-2","device-floppy":"save","dots":"ellipsis","file-type-csv":"file-text","grid-dots":"grid-3x3","alert-circle":"circle-alert"};
  const n=aliases[name]||name;
  const svg=document.createElementNS("http://www.w3.org/2000/svg","svg");
  for(const [k,v] of Object.entries({class:cls,width:"16",height:"16",viewBox:"0 0 24 24",fill:"none",stroke:"currentColor","stroke-width":"1.75","stroke-linecap":"round","stroke-linejoin":"round","aria-hidden":"true","focusable":"false"}))svg.setAttribute(k,v);
  const use=document.createElementNS("http://www.w3.org/2000/svg","use");
  use.setAttribute("href",document.body.dataset.basecoatIcons+"#"+(/^[a-z0-9-]+$/.test(n)?n:"circle-help"));
  svg.append(use);return svg;
};
// Basecoat supplies the Sidebar controller; dialogs and sheets use native HTML.
document.addEventListener("click", e=>{
  const side=e.target.closest("[data-sidebar-toggle]");
  if(side){document.getElementById(side.dataset.sidebarToggle)?.toggle?.();return;}
  const trigger=e.target.closest("[data-dialog-open]");
  if(trigger){
    const dialog=document.getElementById(trigger.dataset.dialogOpen);
    if(dialog instanceof HTMLDialogElement&&!dialog.open){
      dialog.dispatchEvent(new CustomEvent("nik:dialog-open",{detail:{trigger}}));
      dialog.showModal();
    }
    return;
  }
  const close=e.target.closest("[data-dialog-close]");
  if(close){close.closest("dialog")?.close();}
});
document.addEventListener("invalid",event=>{
  const field=event.target,pane=field.closest?.("[role=tabpanel]");
  if(!pane||!pane.hidden)return;
  const tab=document.querySelector('[role=tab][aria-controls="'+CSS.escape(pane.id)+'"]');
  const root=tab?.closest(".tabs");
  if(tab&&root?.select){root.select(tab);requestAnimationFrame(()=>field.focus());}
},true);
// Keep Basecoat keyboard navigation consistent with the stacked layout tabs.
document.addEventListener("DOMContentLoaded",()=>{
  const lists=[...document.querySelectorAll(".layout-tabs[role=tablist]")];
  if(!lists.length)return;
  const mq=window.matchMedia("(max-width:767px)");
  const sync=()=>lists.forEach(el=>el.setAttribute("aria-orientation",mq.matches?"vertical":"horizontal"));
  sync();mq.addEventListener?.("change",sync);
});
// Full-width navigation adapts to actual translated labels. The mobile menu
// stays a genuine Basecoat native sheet, never a wrapped desktop menu.
document.addEventListener("DOMContentLoaded",()=>{
  const nav=document.querySelector(".site-navbar");
  if(!nav)return;
  const wrap=nav.querySelector(".navbar-inner"),brand=nav.querySelector(".site-brand");
  const menu=nav.querySelector(".site-desktop-nav>ul"),actions=nav.querySelector(".site-actions");
  if(!wrap||!brand||!menu||!actions)return;
  function adapt(){
    const frame=nav.closest(".site-frame");
    if(frame.clientWidth<1200){nav.classList.add("is-compact");return;}
    const css=getComputedStyle(wrap),available=wrap.clientWidth-parseFloat(css.paddingLeft)-parseFloat(css.paddingRight);
    nav.classList.add("is-measuring");
    const needed=brand.getBoundingClientRect().width+menu.getBoundingClientRect().width+actions.scrollWidth+32;
    nav.classList.remove("is-measuring");
    nav.classList.toggle("is-compact",needed>available);
  }
  adapt();
  if("ResizeObserver" in window){const observer=new ResizeObserver(adapt);observer.observe(wrap);observer.observe(nav.closest(".site-frame"));}
  window.addEventListener("resize",adapt);
  document.fonts?.ready.then(adapt);
});
