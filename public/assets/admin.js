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
    }
  });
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
