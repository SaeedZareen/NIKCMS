"use strict";
document.addEventListener("DOMContentLoaded",()=>{
 const root=document.getElementById("block-builder");if(!root)return;
 const json=root.querySelector("#blocks-json"),list=root.querySelector("#block-list"),empty=root.querySelector("#blocks-empty"),status=root.querySelector("#blocks-status");
 const can=root.dataset.canEdit==="1",select=root.querySelector("#block-type"),add=root.querySelector("#add-block");
 let schema,media,words,rows;
 try{
  schema=JSON.parse(root.querySelector("#blocks-schema").value);
  media=JSON.parse(root.querySelector("#blocks-media").value);
  words=JSON.parse(root.querySelector("#blocks-text").value);
  rows=JSON.parse(json.value);
  if(!Array.isArray(rows)||rows.some(b=>!schema[b.type]||!b.data||typeof b.id!=="string"))throw Error("invalid");
 }catch{
  status.hidden=false;status.textContent=words?.["بلوک ها بارگذاری نشدند."]||"Invalid block data";return;
 }
 const t=k=>words[k]||k;
 const el=(tag,cls="",txt="")=>{const node=document.createElement(tag);if(cls)node.className=cls;if(txt)node.textContent=txt;return node;};
 const notice=key=>{status.hidden=false;status.textContent=t(key);};
 const sync=(dirty=true)=>{json.value=JSON.stringify(rows);empty.hidden=rows.length>0;if(dirty)json.dispatchEvent(new Event("input",{bubbles:true}));};
 const iconButton=(icon,label,fn)=>{const b=el("button","btn");b.type="button";b.dataset.size="icon";b.dataset.variant="outline";b.title=t(label);b.setAttribute("aria-label",t(label));b.append(CMS_ICON(icon));b.addEventListener("click",fn);return b;};
 const move=(i,delta)=>{const j=i+delta;if(j<0||j>=rows.length)return;[rows[i],rows[j]]=[rows[j],rows[i]];render();sync();list.children[j]?.querySelector("[data-move]")?.focus();};
 const uuid=()=>crypto.randomUUID();
 const dialog=root.querySelector('#delete-block-dialog');let pendingDelete=null;
 if(can){dialog.addEventListener('close',()=>{pendingDelete=null;});root.querySelector('#confirm-delete-block').addEventListener('click',()=>{if(pendingDelete){rows=rows.filter(b=>b.id!==pendingDelete);render();sync();}dialog.close();add?.focus();});}
 function render(){
  list.replaceChildren();rows.forEach((row,i)=>{
   const def=schema[row.type],card=el("section","card builder-card");card.dataset.size="sm";card.dataset.blockId=row.id;card.dataset.blockType=row.type;
   const body=el("header","builder-card-head"),title=el("h3","builder-title");title.append(CMS_ICON(def.icon),document.createTextNode((i+1)+". "+def.label));body.append(title);
   if(can){const actions=el("div","builder-actions"),drag=el("span","block-drag");drag.title=t("جابجایی با کشیدن");drag.append(CMS_ICON("grip-vertical"));drag.setAttribute("aria-hidden","true");actions.append(drag);
     const up=iconButton("arrow-up","انتقال به بالا",()=>move(i,-1));up.dataset.move="up";up.disabled=i===0;
     const down=iconButton("arrow-down","انتقال به پایین",()=>move(i,1));down.disabled=i===rows.length-1;
     const copy=iconButton("copy","تکثیر بلوک",()=>{if(rows.length>=24){notice("حداکثر 24 بلوک مجاز است.");return;}rows.splice(i+1,0,{id:uuid(),type:row.type,data:{...row.data}});render();sync();});
     const del=iconButton("trash-2","حذف بلوک",()=>{pendingDelete=row.id;dialog.showModal();});
     actions.append(up,down,copy,del);body.append(actions);
   }
   card.append(body);const fields=el("div","card-content builder-fields");
   Object.entries(def.fields).forEach(([key,[label,kind,max,required]])=>{
    const wrap=el("div","builder-field"),id="block-"+row.id+"-"+key;
    if(["heading","text","caption"].includes(key)||(row.type==="document"&&key==="media"))wrap.classList.add("wide");
    const l=el("label","label",label+(required?" *":""));l.htmlFor=id;wrap.append(l);
    let input;
    if(kind==="image"||kind==="pdf"){
      input=el("select","select");const blank=el("option","",t("انتخاب رسانه"));blank.value="";input.append(blank);
      media.filter(m=>m.kind===kind&&(!m.archived||m.id===row.data[key])).forEach(m=>{const op=el("option","",m.label+(m.archived?" ("+t("بایگانی شده")+")":""));op.value=m.id;input.append(op);});
      if(row.data[key]&&!media.some(m=>m.id===row.data[key])){const op=el("option","",row.data[key]);op.value=row.data[key];input.append(op);}
      input.disabled=!can;
    }else{
      input=kind==="textarea"?el("textarea","textarea"):el("input","input");
      if(kind==="textarea")input.rows=3;else input.type="text";
      input.maxLength=max;input.readOnly=!can;input.dir=kind==="url"?"ltr":root.dataset.dir;input.lang=root.dataset.lang;
    }
    input.id=id;input.dataset.blockField=key;input.required=required;input.value=row.data[key]??"";
    input.addEventListener("input",()=>{row.data[key]=input.value;sync();});input.addEventListener("change",()=>{row.data[key]=input.value;sync();});
    wrap.append(input);
    if(kind==="image"){
     const preview=el("div","builder-image-preview");preview.hidden=true;
     function refreshPreview(){
      const selected=media.find(m=>m.id===input.value&&m.kind==="image");
      preview.replaceChildren();preview.hidden=!selected;
      if(selected){const image=el("img");image.src=selected.url;image.alt=t("تصویر انتخاب شده");image.loading="lazy";preview.append(image);}
     }
     input.addEventListener("change",refreshPreview);refreshPreview();wrap.append(preview);
    }
    fields.append(wrap);
   });
   card.append(fields);list.append(card);
  });empty.hidden=rows.length>0;
 }
 render();if(can){
   add?.addEventListener("click",()=>{const type=select.value;if(!schema[type]){select.focus();return;}if(rows.length>=24){notice("حداکثر 24 بلوک مجاز است.");return;}rows.push({id:uuid(),type,data:Object.fromEntries(Object.keys(schema[type].fields).map(k=>[k,""]))});render();sync();list.lastElementChild?.querySelector("input,textarea,select")?.focus();});
   root.querySelector("#refresh-media").addEventListener("click",async()=>{
     const button=root.querySelector("#refresh-media");button.disabled=true;
     try{
       const resp=await fetch(root.dataset.mediaUrl,{credentials:"same-origin",cache:"no-store"});
       if(!resp.ok)throw Error("media");
       const next=await resp.json();if(!Array.isArray(next))throw Error("media");
       media=next;render();notice("رسانه ها تازه شدند.");
     }catch{notice("بازخوانی رسانه ها ناموفق بود.");}
     finally{button.disabled=false;}
   });
   if(window.Sortable)new Sortable(list,{handle:".block-drag",animation:120,onEnd:()=>{const byId=new Map(rows.map(x=>[x.id,x]));rows=[...list.children].map(c=>byId.get(c.dataset.blockId));render();sync();}});
 }
});
