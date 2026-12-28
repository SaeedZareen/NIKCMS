/* DataTables is the local data engine. All visible controls use Basecoat Mira:
   native dropdown-menu, button, input, select and table primitives. */
"use strict";
(()=>{
 const localRoot=new URL("vendor/ui/",document.currentScript.src);
 const t=k=>window.CMS_T?.(k)??k;
 const locale=document.documentElement.lang||"fa",dtLocale={fa:"fa",ar:"ar",ru:"ru",en:"en-GB"}[locale]||"en-GB";
 const grids=new Map();
 let refreshFrame=0;
 function refreshVisibleGrids(){
  if(refreshFrame)return;
  refreshFrame=requestAnimationFrame(()=>{
   refreshFrame=0;
   for(const [table,dt] of grids){
    if(table.getBoundingClientRect().width>0&&dt.table().container().querySelector(".nik-grid-toolbar"))dt.columns.adjust().responsive.recalc();
   }
  });
 }
 // Respond to shell/sidebar width changes as well as native window resizing.
 const observedWidths=new WeakMap();
 const gridResize=typeof ResizeObserver==="function"?new ResizeObserver(entries=>{
  if(entries.some(entry=>{
   const w=Math.round(entry.contentRect.width),old=observedWidths.get(entry.target);
   observedWidths.set(entry.target,w);return old!==w;
  }))refreshVisibleGrids();
 }):null;
 window.addEventListener("resize",refreshVisibleGrids);

 const make=(tag,cls="",txt="")=>{const el=document.createElement(tag);if(cls)el.className=cls;if(txt)el.textContent=txt;return el;};
 function button(icon,label,variant="outline"){
  const b=make("button","btn");b.type="button";b.dataset.variant=variant;b.dataset.size="sm";
  if(icon)b.append(window.CMS_ICON(icon));b.append(make("span","",t(label)));return b;
 }
 function menu(id,icon,label){
  const root=make("div","dropdown-menu grid-menu");
  const trigger=button(icon,label);trigger.id=id+"-trigger";trigger.setAttribute("aria-haspopup","menu");
  trigger.setAttribute("aria-controls",id);trigger.setAttribute("aria-expanded","false");
  trigger.append(window.CMS_ICON("chevron-down","size-3"));
  const pop=make("div","grid-menu-popover");pop.dataset.popover="";pop.dataset.align="end";pop.setAttribute("aria-hidden","true");
  const items=make("div");items.id=id;items.setAttribute("role","menu");items.setAttribute("aria-labelledby",trigger.id);
  pop.append(items);root.append(trigger,pop);return {root,trigger,items};
 }
 function menuItem(menu,icon,label,fn,name){
  const b=make("button","grid-menu-item");b.type="button";b.setAttribute("role","menuitem");
  if(name)b.dataset.exportAction=name;
  if(icon)b.append(window.CMS_ICON(icon));b.append(make("span","",t(label)));b.addEventListener("click",fn);menu.items.append(b);return b;
 }
 const safeKey=table=>"nikcms:grid:"+document.documentElement.dataset.coreVersion+":"+table.id+":"+locale;
 function styleGenerated(wrapper){
  wrapper.querySelectorAll(".dt-search input").forEach(i=>{i.classList.add("input");i.setAttribute("aria-label",t("جستجو در جدول"));i.placeholder=t("جستجو در جدول");});
  wrapper.querySelectorAll(".dt-length select").forEach(i=>i.classList.add("select"));
  wrapper.querySelectorAll(".dt-paging-button").forEach(b=>{b.classList.add("btn");b.dataset.size="sm";b.dataset.variant=b.classList.contains("current")?"secondary":"ghost";});
  wrapper.querySelectorAll(".dtsb-searchBuilder select").forEach(el=>{
    el.classList.add("select");
    if(!el.hasAttribute("aria-label"))el.setAttribute("aria-label",t(el.classList.contains("dtsb-data")?"ستون ها":"فیلتر پیشرفته"));
  });
  wrapper.querySelectorAll(".dtsb-searchBuilder input:not([type=hidden])").forEach(el=>{el.classList.add("input");if(!el.hasAttribute("aria-label"))el.setAttribute("aria-label",t("فیلتر پیشرفته"));});
  wrapper.querySelectorAll(".dtsb-searchBuilder button").forEach(el=>{el.classList.add("btn");el.dataset.size="sm";el.dataset.variant="outline";});
  wrapper.querySelectorAll("th:not(.dt-action):not(.dt-orderable-none) .dt-column-order").forEach(el=>{
    const sort=el.closest("th")?.getAttribute("aria-sort");
    const icon=sort==="ascending"?"chevron-up":sort==="descending"?"chevron-down":"chevrons-up-down";
    if(el.dataset.sortIcon!==icon){el.dataset.sortIcon=icon;el.querySelector("svg")?.remove();el.append(window.CMS_ICON(icon,"sort-icon"));}
  });
 }
 function initTable(table){
  if(DataTable.isDataTable(table))return;
  const exportOpts={
   columns:":visible:not(.dt-action)",escapeExcelFormula:true,modifier:{search:"applied",order:"applied",page:"all"},
   format:{body:(data,row,column,node)=>{
    let v=node?.dataset.export??DataTable.Buttons.stripData(data,{stripHtml:true,stripNewlines:true,decodeEntities:true,trim:true,escapeExcelFormula:true});
    if(typeof v==="string"&&/^[\s]*[=+@-]/.test(v)&&!/^[+-]?(?:\d+\.?\d*|\.\d+)$/.test(v.trim()))v="'"+v;
    return v;
   }}
  };
  const htmlText=v=>{const s=make("span","",String(v??""));return s.innerHTML;};
  const printOpts={...exportOpts,decodeEntities:false,format:{
   header:d=>htmlText(DataTable.Buttons.stripData(d,{stripHtml:true,decodeEntities:true,trim:true})),
   footer:d=>htmlText(DataTable.Buttons.stripData(d,{stripHtml:true,decodeEntities:true,trim:true})),
   body:(d,r,c,n)=>htmlText(exportOpts.format.body(d,r,c,n))
  }};
  const api=new DataTable(table,{
   language:{url:new URL("i18n/"+dtLocale+".json",localRoot).href},
   pageLength:10,lengthMenu:[10,25,50,100],order:[],
   responsive:{details:{type:"inline"},breakpoints:[{name:"desktop",width:Infinity},{name:"tablet",width:1199},{name:"mobile",width:767}]},
   colReorder:{columns:":not(.dt-action):not(.dt-key)"},
   stateSave:true,stateDuration:-1,
   stateSaveCallback:(settings,data)=>{
    const safe={time:data.time,length:data.length,start:0,order:data.order,columns:data.columns?.map(c=>({name:c.name,visible:c.visible,search:{search:""}})),colReorder:data.colReorder};
    try{sessionStorage.setItem(safeKey(table),JSON.stringify(safe));}catch(_){}
   },
   stateLoadCallback:()=>{try{return JSON.parse(sessionStorage.getItem(safeKey(table))||"null");}catch(_){return null;}},
   columnDefs:[{targets:".dt-action",orderable:false,searchable:false,responsivePriority:1},{targets:".dt-key",responsivePriority:1},{targets:".dt-secondary",responsivePriority:10001},{targets:".dt-status",responsivePriority:3},{targets:".dt-account",responsivePriority:4},{targets:".dt-role",responsivePriority:5},{targets:".dt-audit-detail-col",orderable:false,responsivePriority:2}],
   searchBuilder:{columns:":not(.dt-action)"},
   layout:{top2Start:"search",top2End:null,top1:{searchBuilder:{columns:":not(.dt-action)"}},topStart:null,topEnd:null,bottomStart:["pageLength","info"],bottomEnd:{paging:{buttons:3}}},
   initComplete:function(){
    const dt=this.api(),wrapper=dt.table().container();
    // Buttons is used only as the export engine; its alternative UI remains detached.
    new DataTable.Buttons(dt,{buttons:[
     {extend:"copyHtml5",name:"copy",exportOptions:exportOpts},
     {extend:"csvHtml5",name:"csv",bom:true,filename:table.id,exportOptions:exportOpts},
     {extend:"excelHtml5",name:"excel",filename:table.id,exportOptions:exportOpts},
     {extend:"print",name:"print",title:()=>htmlText(document.title),exportOptions:printOpts,customize:win=>{win.document.title=document.title;win.document.documentElement.dir=document.documentElement.dir;win.document.documentElement.lang=locale;}}
    ]});
    const search=wrapper.querySelector(".dt-search");
    const toolbar=make("div","nik-grid-toolbar");
    const actions=make("div","nik-grid-actions");
    const filter=button("filter","فیلتر پیشرفته");filter.classList.add("nik-grid-filter");filter.setAttribute("aria-expanded","false");filter.setAttribute("aria-controls",table.id+"-filters");
    const builder=wrapper.querySelector(".dtsb-searchBuilder");
    const panel=builder?.closest(".dt-layout-row");
    if(panel){
     panel.id=table.id+"-filters";panel.hidden=true;panel.classList.add("nik-table-filters");
     filter.addEventListener("click",()=>{panel.hidden=!panel.hidden;filter.setAttribute("aria-expanded",String(!panel.hidden));});
    }else filter.disabled=true;
    const columns=menu(table.id+"-columns","columns-3","ستون ها");
    const checks=[];
    dt.columns(":not(.dt-action):not(.dt-key)").every(function(){
     const header=this.header();
     const b=make("button","grid-menu-item");b.type="button";b.setAttribute("role","menuitemcheckbox");
     const mark=make("span");mark.dataset.indicator="";mark.setAttribute("aria-hidden","true");mark.append(window.CMS_ICON("check"));
     const title=dt.column(header).title();b.append(mark,make("span","",DataTable.Buttons.stripData(title,{stripHtml:true,decodeEntities:true,trim:true})));
     function sync(){b.setAttribute("aria-checked",String(dt.column(header).visible()));}
     b.addEventListener("click",()=>{const c=dt.column(header);c.visible(!c.visible(),false);dt.columns.adjust().responsive.recalc();dt.draw(false);sync();});
     sync();checks.push(sync);columns.items.append(b);
    });
    dt.on("column-visibility column-reorder",()=>checks.forEach(fn=>fn()));
    const exp=menu(table.id+"-export","download","خروجی جدول");
    for(const [name,icon,label] of [["copy","copy","کپی"],["csv","file-text","CSV"],["excel","file-spreadsheet","Excel"],["print","printer","چاپ جدول"]]){
     menuItem(exp,icon,label,()=>dt.button(name+":name").trigger(),name);
    }
    const reset=button("refresh-cw","بازنشانی جدول");
    reset.addEventListener("click",()=>{
     dt.search("").columns().search("");dt.searchBuilder?.rebuild();dt.colReorder?.reset();dt.columns().visible(true,false);
     dt.order([]).page.len(10).draw();dt.responsive?.recalc();dt.state.clear();checks.forEach(fn=>fn());
     if(panel){panel.hidden=true;filter.setAttribute("aria-expanded","false");}
    });
    actions.append(filter,columns.root,exp.root,reset);
    if(search){const old=search.closest(".dt-layout-row");toolbar.append(search,actions);old?.replaceWith(toolbar);}
    else{toolbar.append(actions);wrapper.prepend(toolbar);}
    styleGenerated(wrapper);
    const observer=new MutationObserver(()=>styleGenerated(wrapper));
    observer.observe(wrapper,{childList:true,subtree:true});
    // Basecoat runtime detects inserted dropdowns; call official initializer too.
    window.basecoat?.initAll?.();
    dt.columns.adjust().responsive.recalc();
    gridResize?.observe(wrapper);
    dt.on("draw",()=>styleGenerated(wrapper));
   }
  });
  grids.set(table,api);
 }
 document.addEventListener("DOMContentLoaded",()=>{
  if(!window.DataTable||!window.JSZip)return;
  DataTable.Buttons.jszip(window.JSZip);
  document.querySelectorAll("table[data-nik-grid]").forEach(initTable);
  // Real Basecoat tabs set aria-selected; refresh the engine when a panel appears.
  new MutationObserver(records=>{if(records.some(r=>r.target.getAttribute?.("role")==="tab"))refreshVisibleGrids();}).observe(document.body,{attributes:true,attributeFilter:["aria-selected"],subtree:true});
  document.getElementById("audit-detail-modal")?.addEventListener("nik:dialog-open",e=>{
   const raw=e.detail.trigger?.dataset.detail??"";let out=raw;try{out=JSON.stringify(JSON.parse(raw),null,2);}catch(_){}
   document.getElementById("audit-detail-output").textContent=out;
  });
  document.getElementById("accountModal")?.addEventListener("nik:dialog-open",e=>{
   const trigger=e.detail.trigger;if(!trigger?.dataset.userId)return;
   const form=document.querySelector("#accountModal form");form.elements.id.value=trigger.dataset.userId;form.elements.role.value=trigger.dataset.userRole;form.elements.active.value=trigger.dataset.userActive;form.elements.password.value="";
   document.getElementById("account-modal-name").textContent=trigger.dataset.userName;
  });
 });
})();
