import {mkdir, cp, readFile, writeFile, readdir} from 'node:fs/promises';
import {createHash} from 'node:crypto';
import path from 'node:path';
const root='public/assets/vendor';
const themes=['vega','nova','maia','lyra','mira','luma','sera','rhea'];
await mkdir(root,{recursive:true});
for(const theme of themes) await cp(`node_modules/basecoat-css/dist/basecoat-${theme}.cdn.min.css`,`${root}/${theme}.css`);
await cp('node_modules/basecoat-css/dist/js/all.min.js',root+'/basecoat.js');
for(const [pkg,name] of [['@fontsource/vazirmatn','vazirmatn'],['@fontsource/noto-sans','noto-sans']]){
  const dir=root+'/'+name; await mkdir(dir+'/files',{recursive:true});
  await cp('node_modules/'+pkg+'/400.css',dir+'/400.css');
  for(const f of await readdir('node_modules/'+pkg+'/files')) if(f.endsWith('-400-normal.woff2')||f.endsWith('-400-normal.woff'))await cp('node_modules/'+pkg+'/files/'+f,dir+'/files/'+f);
  await cp('node_modules/'+pkg+'/LICENSE',dir+'/LICENSE');
}
await mkdir(root+'/icons',{recursive:true});
for(const icon of ['layout-dashboard','palette','log-out','menu','shield-check','box','check-circle','settings','globe','file-text','arrow-up-right']) await cp('node_modules/lucide-static/icons/'+icon+'.svg',root+'/icons/'+icon+'.svg');
await cp('node_modules/basecoat-css/LICENSE.md',root+'/BASECOAT-LICENSE.md');
await cp('node_modules/lucide-static/LICENSE',root+'/LUCIDE-LICENSE');
const files=[];
async function traverse(d){for(const x of (await readdir(d,{withFileTypes:true})).sort((a,b)=>a.name.localeCompare(b.name))){const f=path.join(d,x.name);if(x.isDirectory())await traverse(f);else files.push({path:f.replace('public/',''),sha256:createHash('sha256').update(await readFile(f)).digest('hex')});}}
await traverse(root);
for(const f of ['public/assets/admin.css','public/assets/admin.js'])files.push({path:f.replace('public/',''),sha256:createHash('sha256').update(await readFile(f)).digest('hex')});
const hash=createHash('sha256').update(JSON.stringify(files)).digest('hex').slice(0,20);
await writeFile('public/assets/build.json',JSON.stringify({hash,files},null,2)+'\n');
console.log('Local asset manifest',hash,files.length);
