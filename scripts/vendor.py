"""Reproduce the complete local UI runtime from pinned npm dependencies.
Only build/CI uses npm. The cPanel package contains every referenced asset.
"""
import json, hashlib, re, shutil, subprocess
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
NM=ROOT/'node_modules'
DEST=ROOT/'assets/vendor/ui'
DEST.mkdir(parents=True,exist_ok=True)
manifest={}
def copy(pkg,src,dst):
    p=NM/pkg/src
    if not p.is_file():raise RuntimeError('Missing locked dependency asset: '+str(p.relative_to(ROOT)))
    q=DEST/dst;q.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,q)
    manifest[dst]={'package':pkg,'version':json.loads((NM/pkg/'package.json').read_text())['version'],'source':src,'sha256':hashlib.sha256(q.read_bytes()).hexdigest()}
    return q
for rtl in ('','rtl.'):
    copy('@tabler/core','dist/css/tabler.'+rtl+'min.css','tabler.'+rtl+'min.css')
copy('@tabler/core','dist/js/tabler.min.js','tabler.min.js')
icon_css=copy('@tabler/icons-webfont','dist/tabler-icons-outline.min.css','tabler-icons-outline.min.css')
for ref in sorted(set(re.findall(r'url\(["\']?(\./fonts/[^)"\'?]+)',icon_css.read_text()))):
    font=ref.removeprefix('./')
    copy('@tabler/icons-webfont','dist/'+font,font)
copy('@tabler/icons-webfont','LICENSE','licenses/tabler-icons.txt')
# Tabler npm distribution includes an MIT license header and official license URL.
tablerlicense=DEST/'licenses/tabler.txt'
tablerlicense.write_text("MIT License\nCopyright 2018-2026 The Tabler Authors and codecalm.net Paweł Kuna\n\nPermission is hereby granted, free of charge, to any person obtaining a copy of this software and associated documentation files (the \"Software\"), to deal in the Software without restriction, including without limitation the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the Software, and to permit persons to whom the Software is furnished to do so, subject to the following conditions:\n\nThe above copyright notice and this permission notice shall be included in all copies or substantial portions of the Software.\n\nTHE SOFTWARE IS PROVIDED \"AS IS\", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.\n\nhttps://github.com/tabler/tabler/blob/master/LICENSE\n")
copy('jquery','dist/jquery.min.js','jquery.min.js');copy('jquery','LICENSE.txt','licenses/jquery.txt')
copy('jszip','dist/jszip.min.js','jszip.min.js');copy('jszip','LICENSE.markdown','licenses/jszip.txt')
packages={
'datatables.net':['js/dataTables.min.js'],
'datatables.net-bs5':['js/dataTables.bootstrap5.min.js','css/dataTables.bootstrap5.min.css'],
'datatables.net-buttons':['js/dataTables.buttons.min.js','js/buttons.colVis.min.js','js/buttons.html5.min.js','js/buttons.print.min.js'],
'datatables.net-buttons-bs5':['js/buttons.bootstrap5.min.js','css/buttons.bootstrap5.min.css'],
'datatables.net-responsive':['js/dataTables.responsive.min.js'],
'datatables.net-responsive-bs5':['js/responsive.bootstrap5.min.js','css/responsive.bootstrap5.min.css'],
'datatables.net-searchbuilder':['js/dataTables.searchBuilder.min.js'],
'datatables.net-searchbuilder-bs5':['js/searchBuilder.bootstrap5.min.js','css/searchBuilder.bootstrap5.min.css'],
'datatables.net-colreorder':['js/dataTables.colReorder.min.js'],
'datatables.net-colreorder-bs5':['js/colReorder.bootstrap5.min.js','css/colReorder.bootstrap5.min.css'],
'datatables.net-datetime':['js/dataTables.dateTime.js'],
}
for pkg,files in packages.items():
    for src in files:copy(pkg,src,Path(src).name)
    lic=next((p for p in (NM/pkg).iterdir() if p.name.lower().startswith('license')),None)
    if lic:copy(pkg,lic.name,'licenses/'+pkg+'.txt')
# DateTime ships SCSS; compile locally using the pinned Sass dev tool.
source=NM/'datatables.net-datetime/css/dataTables.dateTime.scss'
destination=DEST/'dataTables.dateTime.css'
subprocess.run([str(NM/'.bin/sass'),'--no-source-map','--style=compressed',str(source),str(destination)],check=True)
manifest[destination.name]={'package':'datatables.net-datetime','version':json.loads((NM/'datatables.net-datetime/package.json').read_text())['version'],'source':'css/dataTables.dateTime.scss (Sass compiled)','sha256':hashlib.sha256(destination.read_bytes()).hexdigest()}
# Full local icon webfont subsets and all JS/CSS are copied.
# i18n from installed official DataTables plugins package if present.
plugins=NM/'datatables.net-plugins'/'i18n'
for lc in ('fa','ar','ru','en-GB'):
    p=plugins/(lc+'.json')
    if p.is_file():
        dest=copy('datatables.net-plugins','i18n/'+lc+'.json','i18n/'+lc+'.json')
        if lc=='fa':
            data=json.loads(dest.read_text())
            def normalize(x):
                if isinstance(x,str):return x.replace('\u200c',' ').replace('ه\u0654','ه').replace('ۀ','ه')
                if isinstance(x,list):return [normalize(v) for v in x]
                if isinstance(x,dict):return {k:normalize(v) for k,v in x.items()}
                return x
            dest.write_text(json.dumps(normalize(data),ensure_ascii=False,indent=2)+'\n')
            manifest['i18n/'+lc+'.json']['sha256']=hashlib.sha256(dest.read_bytes()).hexdigest()
            manifest['i18n/'+lc+'.json']['transformation']='Persian orthography normalized to project convention'
if plugins.is_dir():
    lic=next((p for p in (NM/'datatables.net-plugins').iterdir() if p.name.lower().startswith('license')),None)
    if lic:copy('datatables.net-plugins',lic.name,'licenses/datatables.net-plugins.txt')
(DEST/'manifest.json').write_text(json.dumps(manifest,indent=2,sort_keys=True)+'\n')
print(f'Vendored {len(manifest)} local UI assets ({sum((DEST/p).stat().st_size for p in manifest)/1024:.0f} KiB).')
