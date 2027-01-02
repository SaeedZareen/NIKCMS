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

// Optional bounded/resumable transport on HTTPS or localhost. The direct upload form
// remains usable without this enhancement. Only a complete verified file opens a preview.
const entryUploadForm=document.getElementById('entry-upload-form');
if(entryUploadForm instanceof HTMLFormElement&&window.isSecureContext&&crypto.subtle){
  const start=document.getElementById('entry-chunk-start');
  const pause=document.getElementById('entry-chunk-pause');
  const progress=document.getElementById('entry-chunk-progress');
  const meter=document.getElementById('entry-chunk-meter');
  const status=document.getElementById('entry-chunk-status');
  const input=entryUploadForm.querySelector('input[type=file]');
  const direct=entryUploadForm.querySelector('button[type=submit]');
  const max=Number(entryUploadForm.dataset.uploadLimit);
  let controller=null;
  const digest=async blob=>Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',await blob.arrayBuffer())), b=>b.toString(16).padStart(2,'0')).join('');
  async function post(url,fields,signal){
    const form=new FormData();form.set('_csrf',entryUploadForm.dataset.uploadToken);
    for(const [k,v] of Object.entries(fields))form.set(k,v);
    const response=await fetch(url,{method:'POST',body:form,credentials:'same-origin',signal,redirect:'error',headers:{Accept:'application/json'}});
    if(response.status===413)throw new Error('اندازه قطعه از سقف بارگذاری میزبان بیشتر است.');
    let result;try{result=await response.json();}catch{throw new Error('پاسخ انتقال معتبر نیست؛ دوباره وارد سامانه شوید.');}
    if(!response.ok)throw new Error(typeof result.error==='string'?result.error:'انتقال کامل نشد.');
    return result;
  }
  start.hidden=false;
  pause.addEventListener('click',()=>controller?.abort());
  start.addEventListener('click',async()=>{
    if(controller!==null)return;
    const file=input.files?.[0];progress.hidden=false;
    if(!file||file.size<1||file.size>max){status.textContent='فایل JSON معتبر و حداکثر 53 MiB انتخاب کنید.';return;}
    controller=new AbortController();const signal=controller.signal;
    start.disabled=true;direct.disabled=true;input.disabled=true;pause.hidden=false;meter.value=0;
    let completed=false;
    try{
      status.textContent='در حال بررسی شناسه فایل...';
      const whole=await digest(file);
      if(signal.aborted)throw new DOMException('Aborted','AbortError');
      const stage=await post(entryUploadForm.dataset.uploadStart,{size:String(file.size),digest:whole},signal);
      let offset=stage.offset;
      if(typeof stage.id!=='string'||stage.size!==file.size||!Number.isInteger(offset)||offset<0||offset>file.size||!Number.isInteger(stage.chunk_bytes)||stage.chunk_bytes<1)throw new Error('وضعیت انتقال نامعتبر است.');
      const update=()=>{meter.value=Math.floor(offset/file.size*100);status.textContent=`${meter.value} درصد فایل منتقل شد.`;};
      update();
      while(offset<file.size){
        const part=file.slice(offset,Math.min(file.size,offset+stage.chunk_bytes),'application/octet-stream');
        const next=await post(entryUploadForm.dataset.uploadChunk,{id:stage.id,offset:String(offset),digest:await digest(part),chunk:part},signal);
        if(next.id!==stage.id||next.size!==file.size||next.offset!==offset+part.size)throw new Error('موقعیت انتقال معتبر نیست؛ انتقال را دوباره ادامه دهید.');
        offset=next.offset;update();
      }
      pause.hidden=true;status.textContent='در حال بررسی هش و آماده سازی پیش نمایش؛ لطفا منتظر بمانید...';
      const result=await post(entryUploadForm.dataset.uploadFinish,{id:stage.id},signal);
      const destination=new URL(result.redirect,location.href);
      if(destination.origin!==location.origin||destination.searchParams.get('r')!=='/admin/products/import')throw new Error('مسیر پیش نمایش معتبر نیست.');
      completed=true;location.assign(destination.href);
    }catch(e){status.textContent=e.name==='AbortError'?'انتقال متوقف شد. همین فایل را دوباره انتخاب و انتقال قطعه ای را بزنید.':`${e.message} می توانید همان فایل را دوباره منتقل کنید.`;}
    finally{controller=null;if(!completed){start.disabled=false;direct.disabled=false;input.disabled=false;pause.hidden=true;}}
  });
}

// Native keyboard/touch buttons move whole sibling rows, including their children.
// Slot positions are submitted and validated server-side; no implicit DOM order trust.
function menuRows(list){return Array.from(list.children).filter(el=>el.matches('[data-menu-row]'));}
function refreshMenu(list){
  const rows=menuRows(list);
  rows.forEach((row,index)=>{
    const controls=Array.from(row.children).find(el=>el.hasAttribute('data-menu-controls'));
    const position=Array.from(row.children).find(el=>el.hasAttribute('data-menu-position'));
    if(!controls||!position)return;
    controls.hidden=false;
    position.value=String(index);
    controls.querySelector('[data-menu-row-number]').textContent='ردیف '+(index+1);
    row.querySelectorAll('[data-menu-index-label]').forEach(label=>{
      if(label.closest('[data-menu-row]')===row)label.textContent=label.dataset.menuIndexLabel+' '+(index+1);
    });
    for(const button of controls.querySelectorAll('button[data-menu-shift]')){
      const delta=Number(button.dataset.menuShift);
      button.disabled=index+delta<0||index+delta>=rows.length;
      button.setAttribute('aria-label',(delta<0?'بالاتر':'پایین تر')+' بردن ردیف '+(index+1)+' '+list.dataset.menuList);
    }
    if(list.dataset.menuList==='هدر'){
      const childList=row.querySelector('[data-menu-list]');
      if(childList){childList.dataset.menuList='زیرمنوی گروه '+(index+1);refreshMenu(childList);}
    }else if(list.dataset.menuList.startsWith('زیرمنوی گروه ')){
      const leafList=row.querySelector('[data-menu-list]');
      if(leafList){leafList.dataset.menuList='سطح سوم '+list.dataset.menuList+'، ردیف '+(index+1);refreshMenu(leafList);}
    }
    if(list.dataset.menuPrefix){
      const remove=row.querySelector('button[data-menu-remove]');
      if(remove){remove.hidden=false;remove.setAttribute('aria-label','حذف زیرپیوند ردیف '+(index+1));}
    }
  });
  if(list.dataset.menuPrefix){
    const add=list.parentElement.querySelector('button[data-menu-add-for]');
    if(add){add.hidden=false;add.disabled=rows.length>=5;}
  }
}
document.querySelectorAll('[data-menu-list]').forEach(refreshMenu);
document.addEventListener('click',event=>{
  const button=event.target instanceof Element?event.target.closest('button[data-menu-shift]'):null;
  if(!(button instanceof HTMLButtonElement)||button.disabled)return;
  const row=button.closest('[data-menu-row]'),list=row?.parentElement;
  if(!row||!list?.hasAttribute('data-menu-list'))return;
  const rows=menuRows(list),index=rows.indexOf(row),delta=Number(button.dataset.menuShift),next=index+delta;
  if(![-1,1].includes(delta)||next<0||next>=rows.length)return;
  if(delta<0)list.insertBefore(row,rows[next]);else list.insertBefore(rows[next],row);
  refreshMenu(list);
  const status=document.getElementById('menu-reorder-status');
  if(status){status.hidden=false;status.textContent='ترتیب '+list.dataset.menuList+' تغییر کرد: ردیف '+(index+1)+' به جایگاه '+(next+1)+' منتقل شد. پیش نویس را ذخیره کنید.';}
  if(!button.disabled)button.focus();
  else row.querySelector('button[data-menu-shift="'+(-delta)+'"]')?.focus();
});

// Optional third level: clone one source-owned option template only on demand.
// Existing leaves are standard HTML fields, so no empty leaf selects are rendered.
document.addEventListener('click',event=>{
  const add=event.target instanceof Element?event.target.closest('button[data-menu-add-for]'):null;
  const remove=event.target instanceof Element?event.target.closest('button[data-menu-remove]'):null;
  const status=document.getElementById('menu-reorder-status');
  if(add instanceof HTMLButtonElement&&!add.disabled){
    const list=document.getElementById(add.dataset.menuAddFor);
    const template=document.getElementById('menu-leaf-template');
    if(!list?.dataset.menuPrefix||!(template instanceof HTMLTemplateElement)||menuRows(list).length>=5)return;
    const occupied=new Set(menuRows(list).map(row=>Number(row.dataset.menuSlot)));
    const slot=[0,1,2,3,4].find(value=>!occupied.has(value));
    if(slot===undefined)return;
    const row=template.content.firstElementChild?.cloneNode(true);
    if(!(row instanceof HTMLElement))return;
    row.dataset.menuSlot=String(slot);
    const prefix=list.dataset.menuPrefix+'['+slot+']';
    const id=list.dataset.menuLeafId;
    const position=row.querySelector('[data-menu-position]');
    const label=row.querySelector('[data-leaf-label]');
    const target=row.querySelector('[data-leaf-target]');
    position.name=prefix+'[position]';position.value=String(menuRows(list).length);
    label.name=prefix+'[label]';label.id=id+'-label-'+slot;
    target.name=prefix+'[target]';target.id=id+'-target-'+slot;
    row.querySelector('label[data-menu-index-label="عنوان"]').htmlFor=label.id;
    row.querySelector('label[data-menu-index-label="مقصد"]').htmlFor=target.id;
    list.append(row);refreshMenu(list);label.focus();
    if(status){status.hidden=false;status.textContent='زیرپیوند جدید به پیش نویس افزوده شد.';}
  }else if(remove instanceof HTMLButtonElement){
    const row=remove.closest('[data-menu-row]'),list=row?.parentElement;
    if(!row||!list?.dataset.menuPrefix)return;
    row.remove();refreshMenu(list);
    list.parentElement.querySelector('button[data-menu-add-for]')?.focus();
    if(status){status.hidden=false;status.textContent='زیرپیوند از فرم پیش نویس حذف شد؛ برای ثبت تغییر ذخیره کنید.';}
  }
});

// Bounded product destination lookup for all visible and lazy menu fields.
// Changing the candidate list must never erase an existing user selection.
const menuTargetSearch=document.getElementById('menu-target-search');
if(menuTargetSearch instanceof HTMLElement){
  const input=document.getElementById('menu-product-query');
  const button=document.getElementById('menu-product-search');
  const status=document.getElementById('menu-product-status');
  const template=document.getElementById('menu-leaf-template');
  menuTargetSearch.hidden=false;
  const groups=()=>[
    ...document.querySelectorAll('#layout-tabs [data-menu-product-options]'),
    ...(template instanceof HTMLTemplateElement?template.content.querySelectorAll('[data-menu-product-options]'):[])
  ];
  function updateGroup(group,rows){
    const select=group.parentElement;
    if(!(select instanceof HTMLSelectElement))return;
    const previous=select.value;
    const saved=previous.startsWith('product:')?Array.from(group.querySelectorAll('option')).find(o=>o.value===previous):null;
    const previousLabel=saved?.textContent??'';
    const options=[];
    for(const row of rows){
      const value='product:'+row.id,label=row.name_fa+(row.source_code?' · '+row.source_code:'');
      options.push(new Option(label,value));
    }
    if(saved&&!options.some(option=>option.value===previous))options.push(new Option(previousLabel,previous));
    group.replaceChildren(...options);
    select.value=previous;
  }
  let pending=false;
  async function searchTargets(){
    if(pending)return;
    pending=true;button.disabled=true;input.disabled=true;status.textContent='در حال جستجو...';
    try{
      const url=new URL(menuTargetSearch.dataset.searchUrl,location.href);
      if(url.origin!==location.origin)throw new Error('Invalid origin');
      url.searchParams.set('q',input.value.trim());
      const response=await fetch(url,{credentials:'same-origin',redirect:'error',headers:{Accept:'application/json'}});
      if(!response.ok)throw new Error('Search failed');
      const result=await response.json();
      if(!Array.isArray(result.rows)||result.rows.length>30||typeof result.more!=='boolean'||
        result.rows.some(row=>typeof row.id!=='string'||!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(row.id)||typeof row.name_fa!=='string'||(row.source_code!==null&&typeof row.source_code!=='string')))throw new Error('Invalid search response');
      for(const group of groups())updateGroup(group,result.rows);
      status.textContent=result.rows.length===0?'محصولی یافت نشد. مقصدهای انتخاب شده محفوظ هستند.':
        result.rows.length+' محصول در گزینه ها'+(result.more?'؛ جستجو را دقیق تر کنید':'')+'. مقصدهای انتخاب شده محفوظ هستند.';
    }catch{status.textContent='جستجو انجام نشد. گزینه ها و مقصدهای قبلی محفوظ هستند.';}
    finally{pending=false;button.disabled=false;input.disabled=false;}
  }
  button.addEventListener('click',searchTargets);
  input.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();searchTargets();}});
}
