import DataTable from 'datatables.net-dt';
import 'datatables.net-buttons-dt';
import 'datatables.net-colreorder-dt';
import 'datatables.net-responsive-dt';
import 'datatables.net-searchbuilder-dt';
import JSZip from 'jszip';
DataTable.Buttons.jszip(JSZip);
const enhance=()=>{
  const table=document.getElementById('catalog-table');
  if (!table || DataTable.isDataTable(table)) return;
  // DataTables 3 uses native Element.matches, not jQuery's :visible pseudo-class.
  const exportOptions={columns:(index,data,node)=>!node.classList.contains('no-export')&&dt.column(index).visible(),escapeExcelFormula:true,modifier:{search:'applied',order:'applied',page:'all'}};
  const dt=new DataTable(table,{
    autoWidth:false,responsive:true,colReorder:{columns:":not(.fixed-column)"},order:[],pageLength:10,
    lengthMenu:[10,25,50,100],
    layout:{
      topStart:{buttons:[
        {extend:'searchBuilder',text:'فیلتر پیشرفته',config:{columns:".filter-column"}},
        {extend:'copyHtml5',text:'کپی',exportOptions},
        {extend:'csvHtml5',text:'CSV',exportOptions},
        {extend:'excelHtml5',text:'Excel',exportOptions},
        {extend:'print',text:'چاپ',exportOptions},
        {extend:'colvis',text:'ستون ها',columns:'.optional-column'}
      ]},
      topEnd:'search',
      bottomStart:['pageLength','info'],bottomEnd:'paging'
    },
    columnDefs:[{targets:".no-export",orderable:false,searchable:false,responsivePriority:1}],
    language:{
      search:'جستجو:',lengthMenu:'_MENU_ ردیف',info:'نمایش _START_ تا _END_ از _TOTAL_ ردیف',
      infoEmpty:'بدون محصول',infoFiltered:'(از _MAX_ ردیف)',zeroRecords:'محصولی یافت نشد',emptyTable:'جدول خالی است',
      paginate:{first:'اول',last:'آخر',previous:'قبلی',next:'بعدی'},
      buttons:{colvis:'ستون ها',colvisRestore:'بازیابی ستون ها',copyTitle:'کپی جدول',copySuccess:{1:'یک ردیف کپی شد',_:'%d ردیف کپی شد'}},
      searchBuilder:{button:{0:'فیلتر پیشرفته',_:'فیلتر پیشرفته (%d)'},title:{0:'فیلتر پیشرفته',_:'فیلتر پیشرفته (%d)'},add:'افزودن شرط',clearAll:'پاک کردن',condition:'شرط',data:'ستون',logicAnd:'و',logicOr:'یا',value:'مقدار',deleteTitle:'حذف شرط',leftTitle:'کاهش سطح',rightTitle:'افزایش سطح',search:'جستجو',valueJoiner:'و',
        conditions:{
          string:{contains:'شامل',empty:'خالی',endsWith:'پایان با',equals:'برابر',not:'نابرابر',notContains:'شامل نیست',notEmpty:'غیرخالی',notEndsWith:'پایان نمی یابد',notStartsWith:'شروع نمی شود',startsWith:'شروع با'},
          number:{between:'بین',empty:'خالی',equals:'برابر',gt:'بزرگتر',gte:'بزرگتر یا مساوی',lt:'کوچکتر',lte:'کوچکتر یا مساوی',not:'نابرابر',notBetween:'خارج بازه',notEmpty:'غیرخالی'}
        }}
    }
  });
  const wrap=table.closest('.dt-container');
  function styleControls(){
    if(!wrap)return;
    for(const button of wrap.querySelectorAll('button')){
      button.classList.add('btn');button.dataset.variant='outline';
    }
    // Buttons adds a generated tick to the active column button. Give
    // it a stable accessible name and an explicit toggle state instead
    // of including the generated decoration in the label.
    for(const button of wrap.querySelectorAll('button.buttons-columnVisibility')){
      button.setAttribute('aria-label',button.textContent.trim());
      button.setAttribute('aria-pressed',String(button.classList.contains('dt-button-active')));
    }
    for(const input of wrap.querySelectorAll('input:not([type=checkbox])'))input.classList.add('input');
    for(const select of wrap.querySelectorAll('select'))select.classList.add('select');
    for(const button of table.querySelectorAll('tbody button.catalog-details')){
      button.setAttribute('aria-expanded',String(button.closest('tr').classList.contains('dtr-expanded')));
    }
    for(const field of wrap.querySelectorAll('select.dtsb-data,select.dtsb-condition,select.dtsb-value,input.dtsb-value')){
      const kind=field.classList.contains('dtsb-data')?'ستون':field.classList.contains('dtsb-condition')?'شرط':'مقدار';
      field.setAttribute('aria-label',kind);
    }
    for(const dialog of wrap.querySelectorAll('.dt-button-collection[role="dialog"]')){
      dialog.setAttribute('aria-label',dialog.querySelector('.dtsb-searchBuilder')?'فیلتر پیشرفته':'ستون ها');
    }
  }
  styleControls();
  dt.on('column-visibility.dt responsive-display.dt responsive-resize.dt draw.dt',()=>queueMicrotask(styleControls));
  new MutationObserver(styleControls).observe(wrap,{childList:true,subtree:true});
  // Responsive 4.1.1's locked build listens to orientationchange but
  // does not recalculate on every desktop viewport resize. Recalculate
  // through its public API on actual viewport/container width changes.
  let viewportWidth=document.documentElement.clientWidth,containerWidth=wrap?.clientWidth??0;
  let scheduled=0;
  const recalc=()=>{
    if(scheduled)return;
    scheduled=requestAnimationFrame(()=>{
      scheduled=0;
      const nextViewport=document.documentElement.clientWidth,nextContainer=wrap?.clientWidth??0;
      if(nextViewport===viewportWidth&&nextContainer===containerWidth)return;
      viewportWidth=nextViewport;containerWidth=nextContainer;
      dt.responsive.recalc();
      styleControls();
    });
  };
  window.addEventListener('resize',recalc,{passive:true});
  const resizeObserver=new ResizeObserver(recalc);
  if(wrap)resizeObserver.observe(wrap);
  table.dataset.tableReady='true';
  window.NikCatalogTable=dt;
};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',enhance,{once:true});else enhance();
