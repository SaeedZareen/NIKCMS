"""Static project gates, without requiring the runtime database."""
from pathlib import Path
import json,re,subprocess
root=Path(__file__).resolve().parents[1]
langs={p.stem:json.loads(p.read_text()) for p in (root/'app/Lang').glob('*.json') if p.stem!='manifest'}
assert set(langs)=={'fa','en','ar','ru'}
keys=set(langs['fa'])
assert all(set(d)==keys for d in langs.values())
used=set()
for f in (root/'app').rglob('*.php'):
    used |= set(re.findall(r"(?<![A-Za-z_])t\('([^']+)'",f.read_text()))
assert all(k in keys or k.strip() in keys for k in used),sorted(k for k in used if k not in keys and k.strip() not in keys)
assert not (root/'app/setup-token.php').exists()
assert not (root/'storage/config.php').exists()
assert not (root/'storage/setup-key.php').exists()
for p in [root/'index.php', *(root/'app').rglob('*.php')]:
    subprocess.run(['php','-l',str(p)],check=True)
for p in (root/'assets').glob('*.js'):
    subprocess.run(['node','--check',str(p)],check=True)
print('PASS: PHP/JS syntax, translation parity, no installation secrets.')
# Basecoat is the sole design system. A previous version's framework, adapters
# or attribute conventions must not be reintroduced by later changes.
deps=json.loads((root/'package.json').read_text())['devDependencies']
assert deps.get('basecoat-css')=='1.5.2'
assert not any('tabler' in d.lower() or 'bootstrap' in d.lower() or d.endswith('-bs5') for d in deps)
for p in [*(root/'app/Views').glob('*.php'),*(root/'app/Ui').glob('*.php'),*(root/'assets').glob('*.js'),*(root/'assets').glob('*.css')]:
    raw=p.read_text()
    assert not re.search(r'data-bs-(?:toggle|target|dismiss|theme)|\btabler\.|\bbootstrap\.',raw,re.I),str(p)
print('PASS: Basecoat Mira is the exclusive UI framework; no former framework adapters or component attributes.')
