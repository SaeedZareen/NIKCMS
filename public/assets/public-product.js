// Native anchor fallback renders all source sections without JavaScript.
// Upgrade each local group into keyboard-operable tabs with immediate local activation.
for(const group of document.querySelectorAll('[data-product-tabs]')){
  const nav=group.querySelector('.product-tab-links');
  const links=[...nav.querySelectorAll('a')];
  const panels=links.map(a=>document.getElementById(a.hash.slice(1)));
  if(!links.length||panels.some(panel=>!panel))continue;
  nav.setAttribute('role','tablist');
  nav.setAttribute('aria-orientation','horizontal');
  const activate=(i,focus=false)=>{
    for(let n=0;n<links.length;n++){
      links[n].setAttribute('aria-selected',String(n===i));
      links[n].tabIndex=n===i?0:-1;
      panels[n].hidden=n!==i;
    }
    if(focus)links[i].focus();
  };
  links.forEach((link,i)=>{
    link.setAttribute('role','tab');
    link.setAttribute('aria-controls',panels[i].id);
    panels[i].setAttribute('role','tabpanel');
    panels[i].setAttribute('aria-labelledby',link.id);
    panels[i].tabIndex=0;
    link.addEventListener('click',event=>{event.preventDefault();activate(i,true);});
    link.addEventListener('keydown',event=>{
      const rtl=getComputedStyle(nav).direction==='rtl';
      let next=i;
      if(event.key==='ArrowRight')next=(i+(rtl?-1:1)+links.length)%links.length;
      else if(event.key==='ArrowLeft')next=(i+(rtl?1:-1)+links.length)%links.length;
      else if(event.key==='Home')next=0;
      else if(event.key==='End')next=links.length-1;
      else if(event.key===' '||event.key==='Enter'){event.preventDefault();activate(i,true);return;}
      else return;
      event.preventDefault();activate(next,true);
    });
  });
  const initial=panels.findIndex(p=>'#'+p.id===location.hash);
  activate(initial<0?0:initial);
  window.addEventListener('hashchange',()=>{const index=panels.findIndex(p=>'#'+p.id===location.hash);if(index>=0)activate(index);});
}
