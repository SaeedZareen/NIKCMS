"use strict";
document.addEventListener("DOMContentLoaded",()=>{
 const file=document.querySelector("#catalog-upload"),box=document.querySelector("#catalog-split"),button=document.querySelector("#catalog-split-button"),result=document.querySelector("#catalog-split-result"),submit=document.querySelector("#catalog-preview-submit");
 if(!file||!box||!button||!result||!submit)return;
 const t=k=>window.CMS_T?.(k)??k,max=Number(file.dataset.maxBytes),encoder=new TextEncoder();let urls=[],generation=0;
 function clear(){for(const url of urls)URL.revokeObjectURL(url);urls=[];result.replaceChildren()}
 function refresh(){generation++;clear();const big=(file.files[0]?.size??0)>max;box.hidden=!big;submit.disabled=big;button.disabled=false}
 file.addEventListener("change",refresh);refresh();
 button.addEventListener("click",async()=>{
  const selected=file.files[0],job=++generation;clear();button.disabled=true;
  const fail=(key)=>{if(generation===job)result.textContent=t(key)};
  try{
   if(!selected||selected.size>128*1024*1024||max<1024)throw Error("فایل JSON معتبر انتخاب کنید.");
   const doc=JSON.parse(await selected.text());if(generation!==job)return;
   if(doc?.schema_version!=="2.0"||!Array.isArray(doc.products)||!Array.isArray(doc.fields)||!Array.isArray(doc.groups)||!doc.lists||typeof doc.lists!=="object")throw Error("اطلاعات کاتالوگ نامعتبر است.");
   const {products,...configuration}=doc,prefix=JSON.stringify(configuration).slice(0,-1)+',"products":[',suffix="]}";
   const overhead=encoder.encode(prefix+suffix).length;let rows=[],size=overhead,parts=[],ids=new Set();
   for(const p of products){
    if(!p||typeof p.id!=="string"||ids.has(p.id))throw Error("اطلاعات کاتالوگ نامعتبر است.");ids.add(p.id);
    const row=JSON.stringify(p),n=encoder.encode(row).length;
    if(n+overhead>max)throw Error("حجم یک محصول بیشتر از ظرفیت مجاز است. تنظیمات بارگذاری PHP را بررسی کنید.");
    if(rows.length&&((size+n+1>max)||rows.length>=1500)){parts.push(prefix+rows.join(",")+suffix);rows=[];size=overhead;}
    size+=n+(rows.length?1:0);rows.push(row);
   }
   if(rows.length||!parts.length)parts.push(prefix+rows.join(",")+suffix);
   for(let i=0;i<parts.length;i++){
    const blob=new Blob([parts[i]],{type:"application/json"});if(blob.size>max)throw Error("حجم فایل JSON بیشتر از ظرفیت مجاز است.");
    const url=URL.createObjectURL(blob);urls.push(url);
    const a=document.createElement("a");a.className="btn";a.dataset.variant="outline";a.href=url;a.download="niksa-catalog-part-"+String(i+1).padStart(3,"0")+".json";a.textContent=a.download+" ("+(blob.size/1048576).toFixed(2)+" MB)";result.append(a);
   }
  }catch(e){clear();fail(typeof e.message==="string"&&["فایل JSON معتبر انتخاب کنید.","اطلاعات کاتالوگ نامعتبر است.","حجم یک محصول بیشتر از ظرفیت مجاز است. تنظیمات بارگذاری PHP را بررسی کنید.","حجم فایل JSON بیشتر از ظرفیت مجاز است."].includes(e.message)?e.message:"اطلاعات کاتالوگ نامعتبر است.")}
  finally{if(generation===job)button.disabled=false}
 });
 window.addEventListener("pagehide",clear);
});
