/* DataTables 2 with the official Bootstrap 5 integration. All dependencies
   are from the locally generated, version-locked UI asset directory. */
"use strict";
(() => {
  const script = document.currentScript;
  const localRoot = new URL("vendor/ui/", script.src);
  const t = (key) => window.CMS_T ? window.CMS_T(key) : key;
  const locale = document.documentElement.lang || "fa";
  const dtLocale = {fa:"fa", ar:"ar", ru:"ru", en:"en-GB"}[locale] || "en-GB";
  const icons = {
    filter:"filter", columns:"columns-3", export:"download", reset:"refresh",
    copy:"copy", csv:"file-type-csv", excel:"file-spreadsheet", print:"printer"
  };
  const buttonLabel = (icon, label) => {
    const node = document.createElement("span");
    node.textContent = t(label);
    return '<i class="ti ti-' + icons[icon] + '" aria-hidden="true"></i> <span>' + node.innerHTML + '</span>';
  };
  const grids = new Map();

  function tableStateKey(table) {
    return "nikcms:grid:" + document.documentElement.dataset.coreVersion + ":" + table.id + ":" + locale;
  }
  function initTable(table) {
    if (DataTable.isDataTable(table)) return;
    const exportOpts = {
      columns: ":visible:not(.dt-action)", escapeExcelFormula:true,
      modifier:{search:"applied", order:"applied", page:"all"},
      format:{body:(data,row,column,node)=>{
        let value=node?.dataset.export ?? DataTable.Buttons.stripData(data,{stripHtml:true,stripNewlines:true,decodeEntities:true,trim:true,escapeExcelFormula:true});
        // Neutralize text formula prefixes, including plus/minus, without
        // converting genuine numeric cell values to strings.
        if(typeof value==="string" && /^[\s]*[=+@-]/.test(value) && !/^[+-]?(?:\d+\.?\d*|\.\d+)$/.test(value.trim()))value="'"+value;
        return value;
      }}
    };
    // Buttons' print plugin concatenates HTML, unlike CSV/XLSX. Escaping
    // every printed value and the customizable document title is mandatory.
    const htmlText=value=>{const el=document.createElement("span");el.textContent=String(value??"");return el.innerHTML;};
    const printExportOpts={...exportOpts,decodeEntities:false,format:{
      header:data=>htmlText(DataTable.Buttons.stripData(data,{stripHtml:true,decodeEntities:true,trim:true})),
      footer:data=>htmlText(DataTable.Buttons.stripData(data,{stripHtml:true,decodeEntities:true,trim:true})),
      body:(data,row,column,node)=>htmlText(exportOpts.format.body(data,row,column,node))
    }};
    let api;
    api = new DataTable(table, {
      language: { url: new URL("i18n/" + dtLocale + ".json", localRoot).href,searchBuilder:{button:{"0":buttonLabel("filter","فیلتر پیشرفته"),"_":buttonLabel("filter","فیلتر پیشرفته")+" (%d)"}} },
      pageLength:10,
      lengthMenu:[10,25,50,100],
      order:[],
      responsive:{details:{type:"inline"}},
      colReorder:{columns:":not(.dt-action):not(.dt-key)"},
      stateSave:true,
      stateDuration:-1,
      stateSaveCallback:(settings,data) => {
        // Only non-sensitive layout preferences persist, never search text/conditions or row content.
        const safe={time:data.time,length:data.length,start:0,order:data.order,columns:data.columns?.map(c=>({name:c.name,visible:c.visible,search:{search:""}})),colReorder:data.colReorder};
        try { sessionStorage.setItem(tableStateKey(table), JSON.stringify(safe)); } catch (_) {}
      },
      stateLoadCallback:() => {
        try { return JSON.parse(sessionStorage.getItem(tableStateKey(table)) || "null"); } catch (_) { return null; }
      },
      columnDefs:[{targets:".dt-action",orderable:false,searchable:false,responsivePriority:1},{targets:".dt-key",responsivePriority:1},{targets:".dt-secondary",responsivePriority:10001},{targets:".dt-status",responsivePriority:3},{targets:".dt-account",responsivePriority:4},{targets:".dt-role",responsivePriority:5},{targets:".dt-audit-detail-col",responsivePriority:2}],
      searchBuilder:{columns:":not(.dt-action)"},
      layout:{
        top2Start:"search",
        top2End:{buttons:[
          {className:"nik-grid-filter",text:buttonLabel("filter","فیلتر پیشرفته"),attr:{"aria-expanded":"false","aria-controls":table.id+"-filters"},action:(e,dt,node)=>{
            const filters=document.getElementById(table.id+"-filters");
            if(filters)window.tabler.Collapse.getOrCreateInstance(filters,{toggle:false}).toggle();
          }},
          {extend:"colvis",text:buttonLabel("columns","ستون ها"),columns:":not(.dt-action):not(.dt-key)"},
          {extend:"collection",text:buttonLabel("export","خروجی جدول"),autoClose:true,buttons:[
            {extend:"copyHtml5",text:buttonLabel("copy","کپی"),exportOptions:exportOpts},
            {extend:"csvHtml5",text:buttonLabel("csv","CSV"),bom:true,filename:table.id,exportOptions:exportOpts},
            {extend:"excelHtml5",text:buttonLabel("excel","Excel"),filename:table.id,exportOptions:exportOpts},
            {extend:"print",text:buttonLabel("print","چاپ جدول"),title:()=>htmlText(document.title),exportOptions:printExportOpts,customize:(win)=>{win.document.title=document.title;win.document.documentElement.dir=document.documentElement.dir;win.document.documentElement.lang=locale;}}
          ]},
          {text:buttonLabel("reset","بازنشانی جدول"),action:(e,dt)=>{
            dt.search("").columns().search("");
            dt.searchBuilder?.rebuild();
            dt.colReorder?.reset();
            dt.columns().visible(true,false);
            dt.order([]).page.len(10).draw();
            dt.responsive?.recalc();
            dt.state.clear();
            const panel=document.getElementById(table.id+"-filters");
            if(panel?.classList.contains("show"))window.tabler.Collapse.getOrCreateInstance(panel,{toggle:false}).hide();
          }}
        ]},
        top1:{searchBuilder:{columns:":not(.dt-action)"}},
        topStart:null,topEnd:null,
        bottomStart:["pageLength","info"],bottomEnd:"paging"
      },
      initComplete:function(){
        const dt=this.api();
        const wrapper=dt.table().container();
        wrapper.querySelector(".dt-buttons")?.closest(".row")?.classList.add("nik-grid-toolbar");
        wrapper.querySelector(".dt-search input")?.setAttribute("aria-label",t("جستجو در جدول"));
        wrapper.querySelector(".dt-search input")?.setAttribute("placeholder",t("جستجو در جدول"));
        const builder=wrapper.querySelector(".dtsb-searchBuilder");
        // Bootstrap 5 adapter emits .row, not the default .dt-layout-row.
        const filters=builder?.closest(".row");
        if(filters){
          filters.id=table.id+"-filters";
          filters.classList.add("collapse","nik-table-filters");
          const toggle=wrapper.querySelector(".nik-grid-filter");
          filters.addEventListener("shown.bs.collapse",()=>toggle?.setAttribute("aria-expanded","true"));
          filters.addEventListener("hidden.bs.collapse",()=>toggle?.setAttribute("aria-expanded","false"));
        }
        wrapper.querySelectorAll(".dt-buttons button").forEach(b=>b.classList.add("btn-sm"));
        dt.columns.adjust().responsive.recalc();
      }
    });
    grids.set(table,api);
  }

  document.addEventListener("DOMContentLoaded",() => {
    if(!window.DataTable || !window.JSZip) return; // semantic HTML fallback, no fabricated grid
    DataTable.Buttons.jszip(window.JSZip);
    // DataTables' documented Bootstrap button defaults: use the same Tabler outlined controls as the rest of the application.
    DataTable.Buttons.defaults.dom.button.className = "btn btn-outline-secondary btn-sm";
    DataTable.Buttons.defaults.dom.container.className = "dt-buttons btn-list";
    // The SearchBuilder Bootstrap adapter exposes its component classes.
    Object.assign(DataTable.SearchBuilder.classes,{clearAll:"btn btn-outline-secondary btn-sm dtsb-clearAll"});
    Object.assign(DataTable.Group.classes,{add:"btn btn-outline-primary btn-sm dtsb-add",clearGroup:"btn btn-icon btn-outline-danger btn-sm dtsb-clearGroup",logic:"btn btn-outline-secondary btn-sm dtsb-logic",search:"btn btn-primary btn-sm dtsb-search"});
    Object.assign(DataTable.Criteria.classes,{delete:"btn btn-icon btn-outline-danger btn-sm dtsb-delete",left:"btn btn-icon btn-outline-secondary btn-sm dtsb-left",right:"btn btn-icon btn-outline-secondary btn-sm dtsb-right"});
    document.querySelectorAll("table[data-nik-grid]").forEach(initTable);
    // DataTables initialized in a hidden native tab needs to measure when shown.
    document.addEventListener("shown.bs.tab",() => grids.forEach(api => api.columns.adjust().responsive.recalc()));
    const detailModal=document.getElementById("audit-detail-modal");
    detailModal?.addEventListener("show.bs.modal",e=>{
      const raw=e.relatedTarget?.dataset.detail??"";
      let output=raw;
      try{output=JSON.stringify(JSON.parse(raw),null,2)}catch(_){}
      document.getElementById("audit-detail-output").textContent=output;
    });
    const accountModal=document.getElementById("accountModal");
    accountModal?.addEventListener("show.bs.modal",e=>{
      const trigger=e.relatedTarget;
      if(!trigger?.dataset.userId)return;
      const form=accountModal.querySelector("form");
      form.elements.id.value=trigger.dataset.userId;
      form.elements.role.value=trigger.dataset.userRole;
      form.elements.active.value=trigger.dataset.userActive;
      form.elements.password.value="";
      document.getElementById("account-modal-name").textContent=trigger.dataset.userName;
    });
  });
})();
