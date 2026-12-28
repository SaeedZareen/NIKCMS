"use strict";
document.addEventListener("DOMContentLoaded",()=>{
 const form=document.querySelector("#catalog-edit-form");if(!form)return;
 const t=k=>window.CMS_T?.(k)??k;
 let model;try{model=JSON.parse(document.querySelector("#catalog-model").value)}catch{return}
 const {groups,lists,values,media,related,readonly}=model;
 const readers=new Map();let sequence=0;
 const el=(tag,cls="",txt=null)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(txt!==null)n.textContent=txt;return n};
 const uid=()=>{const b=new Uint8Array(16);crypto.getRandomValues(b);b[6]=(b[6]&15)|64;b[8]=(b[8]&63)|128;const h=[...b].map(x=>x.toString(16).padStart(2,"0")).join("");return h.slice(0,8)+"-"+h.slice(8,12)+"-"+h.slice(12,16)+"-"+h.slice(16,20)+"-"+h.slice(20)};
 const control=(type,value,required=false)=>{
  const n=el(type==="textarea"?"textarea":"input",type==="textarea"?"textarea":"input");
  if(type!=="textarea")n.type=type;if(value!==null&&value!==undefined)n.value=String(value);
  n.required=required;n.disabled=readonly;n.id="catalog-control-"+(++sequence);
  if(type==="number")n.step="any";if(type==="color")n.value=/^#[0-9a-f]{6}$/i.test(n.value)?n.value:"#ffffff";
  return n;
 };
 const select=(options,value,required=false)=>{
  const n=el("select","select");n.id="catalog-control-"+(++sequence);n.required=required;n.disabled=readonly;
  n.append(new Option(t("انتخاب کنید"),""));
  for(const opt of options){const o=new Option(opt.label,opt.id);o.disabled=opt.active===false&&opt.id!==value;n.add(o)}
  if(value!==undefined&&value!==null&&!options.some(o=>o.id===value))n.add(new Option(String(value),String(value)));
  n.value=value??"";return n;
 };
 const labelled=(container,label,node,wide=false)=>{
  const wrap=el("div");if(wide)wrap.dataset.fieldWide="";
  const l=el("label","label",label);l.htmlFor=node.id;wrap.append(l,node);container.append(wrap);return wrap;
 };
 const button=(label,icon,variant="outline")=>{
  const n=el("button","btn");n.type="button";n.dataset.variant=variant;n.append(window.CMS_ICON(icon),el("span","",label));return n;
 };
 const rows=(host,initial,defaults,build)=>{
  const box=el("div","catalog-rows");host.append(box);const data=[];
  const append=(entry)=>{
   const row=el("div","catalog-row"),fields=el("div","catalog-row-fields"),read=build(fields,entry||{});
   row.append(fields);const record={row,read};data.push(record);
   if(!readonly){const del=button(t("حذف"),"trash-2");del.dataset.size="icon-sm";del.title=t("حذف");del.setAttribute("aria-label",t("حذف"));del.querySelector("span").className="sr-only";del.addEventListener("click",()=>{data.splice(data.indexOf(record),1);row.remove()});row.append(del)}
   else row.style.gridTemplateColumns="minmax(0,1fr)";
   box.append(row);
  };
  if(Array.isArray(initial))initial.forEach(append);
  if(!readonly){const add=button(t("افزودن ردیف"),"plus");add.classList.add("mt-2");add.addEventListener("click",()=>append(defaults()));host.append(add)}
  return ()=>data.map(r=>r.read());
 };
 const options=id=>(lists[id]||[]).map(o=>({id:o.id,label:o.label,active:o.active}));
 function assetEditor(host,original,kind){
  const entry=original&&typeof original==="object"?original:{};
  host.dataset.count="1";
  const type=select([{id:"media",label:t("کتابخانه رسانه")},{id:"url",label:t("لینک خارجی")}],entry.kind==="url"?"url":entry.kind==="media"?"media":"");
  const name=control("text",entry.name??"");name.maxLength=200;
  labelled(host,t("نوع فایل"),type);labelled(host,t("نام رسانه"),name);
  const known=media.filter(m=>m.kind===kind&&(!m.archived||m.id===entry.id)).map(m=>({id:m.id,label:m.label,active:!m.archived}));
  const pick=select(known,entry.kind==="media"?entry.id:"");
  const remote=control("url",entry.kind==="url"?entry.url:"");remote.maxLength=2048;
  const localGroup=labelled(host,t("انتخاب رسانه"),pick),urlGroup=labelled(host,t("لینک خارجی"),remote);
  const preview=el("div","catalog-asset-summary");host.append(preview);
  const sync=()=>{localGroup.hidden=type.value!=="media";urlGroup.hidden=type.value!=="url";name.required=!!type.value&&!readonly;pick.required=type.value==="media"&&!readonly;remote.required=type.value==="url"&&!readonly;
   preview.replaceChildren();if(type.value==="media"){
    const selected=media.find(m=>m.id===pick.value);
    if(selected&&kind==="image"){const img=el("img","catalog-field-preview");img.src=selected.url;img.alt=selected.label;preview.append(img)}
    if(selected){const a=el("a","btn",t("مشاهده رسانه"));a.href=selected.url;a.target="_blank";a.rel="noopener";a.dataset.variant="outline";preview.append(a)}
   }
  };
  type.addEventListener("change",sync);pick.addEventListener("change",()=>{if(!name.value)name.value=media.find(m=>m.id===pick.value)?.label??"";sync()});sync();
  return ()=>type.value==="media"?{kind:"media",id:pick.value,name:name.value}:type.value==="url"?{kind:"url",url:remote.value,name:name.value}:null;
 }
 function choiceList(host,f,initial,opts){
  const box=el("div","catalog-choices"),checked=new Set(Array.isArray(initial)?initial:[]);const nodes=[];
  for(const value of checked)if(!opts.some(o=>o.id===value))opts.push({id:value,label:value,active:false});
  for(const o of opts){const l=el("label"),c=el("input","input");c.type="checkbox";c.value=o.id;c.checked=checked.has(o.id);c.disabled=readonly||(o.active===false&&!c.checked);l.append(c,el("span","",o.label));box.append(l);nodes.push(c)}
  host.append(box);return ()=>nodes.filter(n=>n.checked).map(n=>n.value);
 }
 for(let i=0;i<groups.length;i++){
  const host=form.querySelector('[data-catalog-fields="'+i+'"]');if(!host)continue;
  for(const f of groups[i].fields){
   const initial=values[f.key]??null,wrap=el("div","catalog-field");wrap.dataset.catalogField=f.key;host.append(wrap);
   const full=["textarea","multi","packaging","images","colors","faq","file","related"].includes(f.type);
   if(full)wrap.classList.add("full");
   const title=f.label+(f.required?" *":"");
   if(["text","textarea","number","url","select"].includes(f.type)){
    const c=f.type==="select"?select(options(f.list),initial,f.required):control(f.type,initial,f.required);
    if(f.type==="text")c.maxLength=500;if(f.type==="textarea")c.maxLength=20000;if(f.type==="url")c.maxLength=2048;
    c.dataset.valueKey=f.key;const l=el("label","label",title);l.htmlFor=c.id;wrap.append(l,c);
    readers.set(f.key,()=>c.value===""?null:f.type==="number"?Number(c.value):c.value);continue;
   }
   wrap.append(el("h3","label",title));let read;
   if(f.type==="multi")read=choiceList(wrap,f,initial,options(f.list));
   else if(f.type==="related")read=choiceList(wrap,f,initial,related.map(r=>({id:r.id,label:r.label,active:!r.archived})));
   else if(f.type==="packaging")read=rows(wrap,initial,()=>({id:uid(),container_id:null,quantity:null,unit:null}),(h,r)=>{
    h.dataset.count="3";const c=select(options(f.list),r.container_id,true),q=control("number",r.quantity,true),u=select(["l","ml","kg","g"].map(id=>({id,label:id})),r.unit,true);
    q.min="0.001";q.max="1000000";q.step="0.001";labelled(h,t("نوع ظرف"),c);labelled(h,t("مقدار"),q);labelled(h,t("واحد"),u);
    return ()=>({id:r.id,container_id:c.value,quantity:Number(q.value),unit:u.value});
   });
   else if(f.type==="colors")read=rows(wrap,initial,()=>({name:"",code:"",hex:"#ffffff"}),(h,r)=>{
    h.dataset.count="3";const a=control("text",r.name,true),b=control("text",r.code),c=control("color",r.hex,true);a.maxLength=100;b.maxLength=80;
    labelled(h,t("نام فام"),a);labelled(h,t("کد"),b);labelled(h,"HEX",c);return ()=>({name:a.value,code:b.value,hex:c.value});
   });
   else if(f.type==="faq")read=rows(wrap,initial,()=>({question:"",answer:""}),(h,r)=>{
    h.dataset.count="1";const a=control("text",r.question,true),b=control("textarea",r.answer,true);a.maxLength=500;b.maxLength=10000;
    labelled(h,t("سوال"),a);labelled(h,t("پاسخ"),b);return ()=>({question:a.value,answer:b.value});
   });
   else if(f.type==="images")read=rows(wrap,initial,()=>({}), (h,r)=>assetEditor(h,r,"image"));
   else if(f.type==="file"){const h=el("div","catalog-row-fields");wrap.append(h);read=assetEditor(h,initial,"pdf")}
   if(read)readers.set(f.key,()=>{const v=read();return Array.isArray(v)?v.filter(x=>x!==null):v});
  }
  // Fill each row, even when a full-width field interrupts a pair.
  let pending=null;for(const child of host.children){
   if(child.classList.contains("full")){if(pending)pending.classList.add("full");pending=null}
   else if(pending)pending=null;else pending=child;
  }if(pending)pending.classList.add("full");
 }
 if(!readonly){form.addEventListener("submit",()=>{const payload={};for(const [k,read] of readers)payload[k]=read();document.querySelector("#catalog-values").value=JSON.stringify(payload)});document.querySelector("#catalog-save").disabled=false}
});
