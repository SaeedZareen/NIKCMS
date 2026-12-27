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
