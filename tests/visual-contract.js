/* Rendered geometry gates for the Basecoat confidence checkpoint.
 * This is a measurement of the actual DOM, never a screenshot-only test.
 * Logical prose/navigation is explicitly outside the centered action rule. */
() => {
  const violations=[], counts={buttons:0,tabs:0,headers:0,values:0,cards:0};
  const max={x:0,y:0};
  const visible=e=>{
    if(!e||e.closest('[hidden],[aria-hidden="true"]'))return false;
    const r=e.getBoundingClientRect(),s=getComputedStyle(e);
    return r.width>0.5&&r.height>0.5&&s.visibility==='visible'&&s.display!=='none'&&s.opacity!=='0';
  };
  const rects=(root,icons=true)=>{
    const a=[];
    const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
    while(walker.nextNode()){
      const n=walker.currentNode,e=n.parentElement;
      if(!n.nodeValue.trim()||!visible(e)||e.closest('.sr-only,script,style,[role=menuitem]'))continue;
      const r=document.createRange();r.selectNodeContents(n);
      for(const q of r.getClientRects())if(q.width>0.5&&q.height>0.5)a.push(q);
    }
    if(icons)for(const e of root.querySelectorAll('svg,img,.avatar')){
      const r=e.getBoundingClientRect(),style=getComputedStyle(e);
      if(!visible(e.parentElement)||r.width<=0.5||r.height<=0.5||style.visibility!=='visible'||style.display==='none'||e.closest('.sr-only,[data-popover]'))continue;
      a.push(r);
    }
    // A native icon-only action must be measured even though its svg is
    // aria-hidden (aria-hidden is correct for a labelled control).
    if(icons&&root.matches('.btn, [role=tab]')&&!a.length){
      for(const e of root.querySelectorAll('svg,img')){
        const r=e.getBoundingClientRect();if(r.width&&r.height)a.push(r);
      }
    }
    if(!a.length)return null;
    return {left:Math.min(...a.map(r=>r.left)),right:Math.max(...a.map(r=>r.right)),top:Math.min(...a.map(r=>r.top)),bottom:Math.max(...a.map(r=>r.bottom))};
  };
  const label=e=>(e.getAttribute('aria-label')||e.innerText||e.id||e.className||e.tagName).toString().trim().slice(0,65);
  const assertCenter=(e,target,kind,opts={})=>{
    if(!visible(e)||!visible(target))return;
    let b=rects(e,opts.icons!==false);if(!b)return;
    if(e.matches('.btn,[role=tab]')&&opts.icons!==false){
      const spans=[...e.children].filter(c=>c.matches('span:not(.avatar)')&&visible(c)&&c.innerText.trim()&&!c.classList.contains('truncate'));
      const icons=[...e.children].filter(c=>c.matches('svg,img,.avatar')&&c.getBoundingClientRect().width>0&&getComputedStyle(c).display!=='none');
      if(spans.length&&icons.length){
        const groups=[...spans,...icons].map(x=>x.getBoundingClientRect());
        b={left:Math.min(...groups.map(x=>x.left)),right:Math.max(...groups.map(x=>x.right)),top:Math.min(...groups.map(x=>x.top)),bottom:Math.max(...groups.map(x=>x.bottom))};
        for(const span of spans){
          const ink=rects(span,false),box=span.getBoundingClientRect();
          if(ink&&Math.abs((ink.left+ink.right-box.left-box.right)/2)>3.5)violations.push(['label-ink',label(e),Math.round((ink.left+ink.right-box.left-box.right)/2*10)/10]);
        }
      }
    }
    if(e.matches('td')){
      const single=e.querySelector(':scope > .table-value-group, :scope > .badge, :scope > .button-group, :scope > .btn, :scope > form > .btn');
      if(single&&visible(single)){
        const box=single.getBoundingClientRect();
        b={left:box.left,right:box.right,top:box.top,bottom:box.bottom};
      }
    }
    const r=target.getBoundingClientRect(),dX=Math.abs((b.left+b.right-r.left-r.right)/2),dY=Math.abs((b.top+b.bottom-r.top-r.bottom)/2);
    counts[kind]++;
    max.x=Math.max(max.x,dX);max.y=Math.max(max.y,dY);
    // Font optical metrics differ slightly across Latin/Arabic fallback glyphs.
    // 3px horizontal and 4px vertical tolerances include subpixel rounding.
    if(dX>(opts.x??3.5)||dY>(opts.y??4.5))violations.push([kind,label(e),Math.round(dX*10)/10,Math.round(dY*10)/10,Math.round(r.width),Math.round(r.height)]);
  };
  for(const b of document.querySelectorAll('.btn:not(.site-mobile-link):not([data-layout-align=start])')){
    if(!visible(b))continue;
    const s=getComputedStyle(b);
    if(s.justifyContent!=='center'||s.alignItems!=='center'||s.textAlign!=='center')violations.push(['button-style',label(b),s.justifyContent,s.alignItems,s.textAlign]);
    assertCenter(b,b,'buttons');
  }
  for(const t of document.querySelectorAll('.tabs [role=tab]'))assertCenter(t,t,'tabs');
  for(const th of document.querySelectorAll('.dt-container table.table thead th')){
    if(!visible(th))continue;
    const title=th.querySelector('.dt-column-title')||th;
    if(getComputedStyle(th).textAlign!=='center'||getComputedStyle(th).verticalAlign!=='middle')violations.push(['header-style',label(th)]);
    // The sort icon is a trailing affordance, not part of the title position.
    assertCenter(title,th,'headers',{icons:false,x:3.5,y:5});
  }
  for(const td of document.querySelectorAll('.dt-container table.table tbody tr:not(.child)>td')){
    if(!visible(td))continue;
    const s=getComputedStyle(td);
    if(s.textAlign!=='center'||s.verticalAlign!=='middle')violations.push(['value-style',label(td),s.textAlign,s.verticalAlign]);
    // Responsive detail affordance is positioned separately; its value
    // must meet the same centre gate as every other value.
    assertCenter(td,td,'values',{x:4,y:5});
  }
  for(const e of document.querySelectorAll('.module-card .module-label'))assertCenter(e,e.closest('.module-card'),'cards',{icons:false,x:3.5,y:5});
  for(const e of document.querySelectorAll('.metric-copy,.language-copy,.datagrid>div')){
    assertCenter(e,e,'cards',{icons:false,x:3.5,y:6});
    const card=e.closest('.metric,.language-card');
    if(card&&visible(card)){
      const a=e.getBoundingClientRect(),b=card.getBoundingClientRect();
      if(Math.abs((a.left+a.right-b.left-b.right)/2)>3.5)violations.push(['card-copy',label(e)]);
    }
  }
  for(const row of document.querySelectorAll('.dt-layout-table')){
    if(visible(row)&&row.scrollWidth>row.clientWidth+3)violations.push(['table-overflow',row.closest('.dt-container')?.id,row.scrollWidth,row.clientWidth]);
  }
  for(const b of document.querySelectorAll('.dt-paging .dt-paging-button')){
    if(!visible(b))continue;
    const rect=b.getBoundingClientRect();
    if(rect.width<27.5||rect.height<27.5||Math.abs(rect.width-rect.height)>1)violations.push(['paging-target',label(b),rect.width,rect.height]);
  }
  for(const e of document.querySelectorAll('.nik-grid-actions,.locale-options,.entry-locales,.actions:not(.form-actions):not(.editor-form-footer)')){
    if(!visible(e))continue;
    const rows={};
    for(const c of e.children){if(!visible(c))continue;const r=c.getBoundingClientRect();const k=Math.round(r.top);(rows[k]??=[]).push(Math.round(r.height));}
    const sizes=Object.values(rows).map(r=>r.length);
    if(sizes.length>1&&sizes.at(-1)===1&&sizes.some(n=>n>1))violations.push(['orphan-row',e.className,sizes]);
    for(const row of Object.values(rows))if(Math.max(...row)-Math.min(...row)>2)violations.push(['unequal-row',e.className,row]);
  }
  // Each page-builder field row fills the available width; even when a
  // block has an odd number of fields it must not leave a half-width orphan.
  for(const grid of document.querySelectorAll('.builder-fields,.catalog-fields')){
    if(!visible(grid))continue;
    const rect=grid.getBoundingClientRect(), style=getComputedStyle(grid);
    const left=rect.left+parseFloat(style.paddingLeft||0),right=rect.right-parseFloat(style.paddingRight||0),rows={};
    for(const field of grid.children){
      if(!visible(field))continue;
      const r=field.getBoundingClientRect(),key=Math.round(r.top);
      (rows[key]??=[]).push(r);
    }
    for(const row of Object.values(rows)){
      if(Math.abs(Math.min(...row.map(r=>r.left))-left)>3||Math.abs(Math.max(...row.map(r=>r.right))-right)>3)violations.push(['builder-orphan',grid.closest('[data-block-type]')?.dataset.blockType,row.length]);
    }
  }
  return {counts,max,violations};
}
