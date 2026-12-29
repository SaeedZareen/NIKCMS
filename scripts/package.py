"""Deterministic, fresh-install-only alpha package; no production state."""
from pathlib import Path
import hashlib, json, zipfile, stat

root=Path(__file__).resolve().parents[1]
dist=root/'dist'
dist.mkdir(exist_ok=True)
manifest=json.loads((root/'public/assets/build.json').read_text())
for item in manifest['files']:
    file=root/'public'/item['path']
    assert file.is_file() and hashlib.sha256(file.read_bytes()).hexdigest()==item['sha256'], item['path']
assert (root/'vendor/autoload.php').is_file(), 'composer install --no-dev required'
installed=json.loads((root/'vendor/composer/installed.json').read_text())
assert not installed.get('dev', True), 'No development dependencies in package'
locked=json.loads((root/'composer.lock').read_text())
assert {(p['name'],p['version']) for p in installed['packages']} == {(p['name'],p['version']) for p in locked['packages']}
version=(root/'VERSION').read_text().strip()
name=f'NIKCMS-Next-{version}-FRESH-TEST.zip'
files={}
for dirname in ['src','templates','public','vendor']:
    for path in (root/dirname).rglob('*'):
        assert not path.is_symlink(), f'Symlink rejected: {path}'
        if path.is_file() and '.git' not in path.relative_to(root).parts:
            files[path.relative_to(root).as_posix()]=path.read_bytes()
for path in ['VERSION','composer.json','composer.lock','README.md','docs/INSTALL-FA.md']:
    files[path]=(root/path).read_bytes()
# Private directory defense-in-depth for mistaken parent document root.
for path in ['storage/.htaccess','src/.htaccess','templates/.htaccess','vendor/.htaccess','docs/.htaccess']:
    files[path]=b'Require all denied\n'
files['storage/.gitkeep']=b''
files['.htaccess']=b'Options -Indexes\n<FilesMatch "^(composer\\.json|composer\\.lock|VERSION|README\\.md)$">\nRequire all denied\n</FilesMatch>\n'
assert not any(p.startswith('storage/') and p not in ['storage/.gitkeep','storage/.htaccess'] for p in files)
assert not any(p.startswith(('node_modules/','tests/','.github/','test-results/','dist/')) for p in files)
integrity={path:hashlib.sha256(data).hexdigest() for path,data in sorted(files.items())}
files['PACKAGE-MANIFEST.json']=json.dumps({'version':version,'type':'fresh-test-only','files':integrity},indent=2).encode()+b'\n'
def build(target):
    with zipfile.ZipFile(target,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
        for path,data in sorted(files.items()):
            info=zipfile.ZipInfo(path,date_time=(2020,1,1,0,0,0))
            info.create_system=3
            info.external_attr=(stat.S_IFREG|0o644)<<16
            z.writestr(info,data,compress_type=zipfile.ZIP_DEFLATED,compresslevel=9)
package=dist/name
build(package)
first=hashlib.sha256(package.read_bytes()).hexdigest()
build(package)
assert hashlib.sha256(package.read_bytes()).hexdigest()==first
(dist/'SHA256SUMS').write_text(f'{first}  {name}\n')
print(f'{name}: {len(files)} files; {package.stat().st_size} bytes; SHA256 {first}')
