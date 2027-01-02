// The navigation remains fully available when JS is disabled.
for(const header of document.querySelectorAll('[data-site-header]')){
  const toggle=header.querySelector('[data-site-menu-toggle]');
  const menu=header.querySelector('[data-site-menu]');
  const contact=header.querySelector('[data-mobile-contact]');
  const mobile=matchMedia('(max-width:1020px)');
  const closeDetails=()=>{for(const d of header.querySelectorAll('details[open]'))d.open=false;};
  const setOpen=(open,focus=false)=>{
    if(!toggle||!menu)return;
    menu.hidden=!open;
    if(contact)contact.hidden=!open;
    toggle.setAttribute('aria-expanded',String(open));
    if(!open)closeDetails();
    if(focus)toggle.focus();
  };
  if(toggle&&menu){
    const resize=()=>{toggle.hidden=!mobile.matches;setOpen(!mobile.matches);};
    resize();mobile.addEventListener('change',resize);
    toggle.addEventListener('click',()=>setOpen(menu.hidden));
  }
  for(const detail of header.querySelectorAll('details')){
    detail.addEventListener('toggle',()=>{
      if(!detail.open)return;
      // Close siblings at this level, never the active group's ancestors.
      for(const sibling of detail.parentElement.children){
        if(sibling!==detail&&sibling.matches('details[open]'))sibling.open=false;
      }
      const popup=detail.querySelector(':scope > .site-submenu, :scope > .site-language-list');
      detail.classList.remove('site-menu-edge');
      if(popup&&!mobile.matches){
        const r=popup.getBoundingClientRect();
        if(r.left<8||r.right>innerWidth-8)detail.classList.add('site-menu-edge');
      }
    });
  }
  header.addEventListener('keydown',event=>{
    if(event.key!=='Escape')return;
    const detail=event.target.closest('details[open]');
    if(detail){detail.open=false;detail.querySelector(':scope > summary').focus();event.preventDefault();return;}
    if(mobile.matches&&menu&&!menu.hidden){setOpen(false,true);event.preventDefault();}
  });
  document.addEventListener('pointerdown',event=>{if(!header.contains(event.target))closeDetails();});
}

// Keyboard-focusable category links already work without JS. Enhance only
// when the real rail overflows; scroll the rail, never the surrounding page.
for(const section of document.querySelectorAll('[data-category-section]')){
  const rail=section.querySelector('.home-category-rail');
  const controls=section.querySelector('[data-category-actions]');
  const back=section.querySelector('[data-category-prev]'),next=section.querySelector('[data-category-next]');
  if(!rail||!controls||!back||!next)continue;
  const refresh=()=>{
    const max=Math.max(0,rail.scrollWidth-rail.clientWidth),pos=Math.abs(rail.scrollLeft);
    controls.hidden=max<2;back.disabled=pos<2;next.disabled=pos>=max-2;
  };
  const slide=forward=>{
    const rtl=getComputedStyle(rail).direction==='rtl';
    rail.scrollBy({left:(forward?1:-1)*(rtl?-1:1)*Math.max(120,rail.clientWidth*.8),behavior:'auto'});
    refresh();
  };
  back.addEventListener('click',()=>slide(false));next.addEventListener('click',()=>slide(true));
  rail.addEventListener('scroll',refresh,{passive:true});
  if('ResizeObserver' in window)new ResizeObserver(refresh).observe(rail);
  else window.addEventListener('resize',refresh);
  refresh();
}
