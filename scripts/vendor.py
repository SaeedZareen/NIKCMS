"""Pinned offline Basecoat Mira runtime, icons, and nonvisual data engines."""
import json, hashlib, shutil, subprocess
from pathlib import Path
from xml.etree import ElementTree as ET
ROOT=Path(__file__).resolve().parents[1]
NM=ROOT/'node_modules'
DEST=ROOT/'assets/vendor/ui'
RELEASES=ROOT/'assets/releases'
if RELEASES.exists():shutil.rmtree(RELEASES)
if DEST.exists():shutil.rmtree(DEST)
DEST.mkdir(parents=True)
manifest={}
def add(pkg,source,dst):
    q=DEST/dst
    manifest[dst]={'package':pkg,'version':json.loads((NM/pkg/'package.json').read_text())['version'],'source':source,'sha256':hashlib.sha256(q.read_bytes()).hexdigest()}
def copy(pkg,source,dst):
    p=NM/pkg/source
    if not p.is_file():raise RuntimeError('Missing locked dependency asset: '+str(p.relative_to(ROOT)))
    q=DEST/dst;q.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,q);add(pkg,source,dst);return q
def license(pkg,name=None):
    lic=next((p for p in (NM/pkg).iterdir() if p.name.lower().startswith('license')),None)
    if lic:copy(pkg,lic.name,'licenses/'+(name or pkg.replace('/','-'))+'.txt')
# One official style pack, compiled with Tailwind utilities found in the PHP/JS sources.
subprocess.run([str(NM/'.bin/tailwindcss'),'-i',str(ROOT/'scripts/ui/basecoat.css'),'-o',str(DEST/'basecoat-mira.css'),'--minify'],cwd=ROOT,check=True)
add('basecoat-css','Mira + locked Tailwind CLI, scanned app/assets', 'basecoat-mira.css')
copy('basecoat-css','dist/js/all.min.js','basecoat.min.js')
license('basecoat-css');license('tailwindcss')
copy('lucide-static','sprite.svg','lucide.svg');license('lucide-static')
# Keep the entire official icon library local, but serve a much smaller sprite
# for icons used by the current UI. This avoids transferring hundreds of KiB
# repeatedly in browser environments with caching disabled.
required=set('layout-dashboard image images file-text panels-top-left palette languages settings users list-checks server circle-user globe circle-check menu external-link user chevron-down log-out file-search user-round-plus shield-check search save grid-3x3 circle-alert info map-pin phone mail ellipsis square-pen eye user-round-pen grip-vertical folder-open chevron-up chevron-left chevron-right trash trash-2 plus x arrow-right arrow-up arrow-down maximize panel-top panel-bottom panel-right app-window copy download columns-3 filter file-spreadsheet printer refresh-cw chevrons-up-down link circle-help play check'.split())
ns='{http://www.w3.org/2000/svg}'
ET.register_namespace('',ns[1:-1])
root=ET.parse(DEST/'lucide.svg').getroot()
defs=root.find(ns+'defs')
available={e.attrib.get('id') for e in defs}
assert required<=available, sorted(required-available)
# Official Lucide aliases use internal SVG references. Keep their transitive
# targets too; otherwise help/alert/filter icons render as empty boxes.
symbols={e.attrib.get('id'):e for e in defs}
pending=list(required)
while pending:
    for use in symbols[pending.pop()].iter(ns+'use'):
        href=use.get('href') or use.get('{http://www.w3.org/1999/xlink}href','')
        if href.startswith('#'):
            target=href[1:]
            assert target in symbols, f'Missing Lucide alias target: {target}'
            if target not in required:
                required.add(target)
                pending.append(target)
for child in list(defs):
    if child.attrib.get('id') not in required:defs.remove(child)
ET.ElementTree(root).write(DEST/'lucide-core.svg',encoding='utf-8',xml_declaration=True)
add('lucide-static','subset of official sprite for core UI','lucide-core.svg')
for icon in ('instagram','linkedin','whatsapp','aparat'):
    copy('simple-icons','icons/'+icon+'.svg','brands/'+icon+'.svg')
license('simple-icons')
copy('jquery','dist/jquery.min.js','jquery.min.js');license('jquery')
copy('jszip','dist/jszip.min.js','jszip.min.js');license('jszip')
# DataTables is the data engine only. No UI-framework adapter or alternative
# component CSS is loaded. Basecoat supplies the inputs, controls and tables.
packages={
 'datatables.net':['js/dataTables.min.js'],
 'datatables.net-buttons':['js/dataTables.buttons.min.js','js/buttons.colVis.min.js','js/buttons.html5.min.js','js/buttons.print.min.js'],
 'datatables.net-responsive':['js/dataTables.responsive.min.js'],
 'datatables.net-searchbuilder':['js/dataTables.searchBuilder.min.js'],
 'datatables.net-colreorder':['js/dataTables.colReorder.min.js'],
 'datatables.net-datetime':['js/dataTables.dateTime.js'],
}
for pkg,files in packages.items():
    for src in files:copy(pkg,src,Path(src).name)
    license(pkg)
# DateTime requires a small functional calendar stylesheet; not a design system.
source=NM/'datatables.net-datetime/css/dataTables.dateTime.scss'
subprocess.run([str(NM/'.bin/sass'),'--no-source-map','--style=compressed',str(source),str(DEST/'dataTables.dateTime.css')],check=True)
add('datatables.net-datetime','compiled DateTime functional calendar CSS','dataTables.dateTime.css')
for lc in ('fa','ar','ru','en-GB'):
    p=copy('datatables.net-plugins','i18n/'+lc+'.json','i18n/'+lc+'.json')
    if lc=='fa':
        d=json.loads(p.read_text())
        def norm(x):
            if isinstance(x,str):return x.replace('\u200c',' ').replace('ه\u0654','ه').replace('ۀ','ه')
            if isinstance(x,list):return [norm(v) for v in x]
            if isinstance(x,dict):return {k:norm(v) for k,v in x.items()}
            return x
        p.write_text(json.dumps(norm(d),ensure_ascii=False,indent=2)+'\n')
        add('datatables.net-plugins','normalized Persian locale','i18n/fa.json')
license('datatables.net-plugins')
(DEST/'manifest.json').write_text(json.dumps(manifest,indent=2,sort_keys=True)+'\n')
print(f'Vendored {len(manifest)} local assets ({sum((DEST/p).stat().st_size for p in manifest)/1024:.0f} KiB).')

# Content-addressed physical directory: even host caches which ignore query
# strings cannot mix an earlier CSS/JS build with today's PHP templates.
assets=ROOT/'assets'
runtime=sorted(p for p in assets.rglob('*') if p.is_file() and RELEASES not in p.parents)
digest=hashlib.sha256()
for p in runtime:
    digest.update(p.relative_to(assets).as_posix().encode());digest.update(b'\0')
    digest.update(hashlib.sha256(p.read_bytes()).digest())
version=(ROOT/'VERSION').read_text().strip()
release=version+'-'+digest.hexdigest()[:16]
release_root=RELEASES/release
for p in runtime:
    q=release_root/p.relative_to(assets);q.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,q)
(ROOT/'app/asset-release.php').write_text("<?php if(!defined('CORE_BOOT')){http_response_code(404);exit;} return '"+release+"';\n")
print('Physical runtime release:',release)
