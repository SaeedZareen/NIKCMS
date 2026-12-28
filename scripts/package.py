"""Generate reproducible cPanel packages; do not include private storage or test/dev files."""
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
import hashlib, re
from datetime import datetime
ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "dist"
OUT.mkdir(exist_ok=True)
VERSION = (ROOT / 'VERSION').read_text().strip()
assert re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+', VERSION)
allowed = [ROOT / "index.php", ROOT / "README.md", ROOT / "VERSION", ROOT / "RELEASE-STAMP"]
stamp=datetime.fromisoformat((ROOT/'RELEASE-STAMP').read_text().strip().replace('Z','+00:00')).timetuple()[:6]
# Package is installation-ready, never distribute a partially built UI.
import json
bundle=ROOT/'assets/vendor/ui'
manifest=json.loads((bundle/'manifest.json').read_text())
assert len(manifest)>=25
assert "basecoat-mira.css" in manifest and "basecoat.min.js" in manifest and "lucide.svg" in manifest
assert not any("tabler" in n.lower() or "bootstrap" in n.lower() for n in manifest)
assert not any("tabler" in p.name.lower() or "bootstrap" in p.name.lower() for p in (ROOT/"assets").rglob("*") if p.is_file())
for n,metadata in manifest.items():
    assert hashlib.sha256((bundle/n).read_bytes()).hexdigest()==metadata['sha256'], n
release_file=ROOT/'app/asset-release.php'
release_match=re.search(r"return '([0-9]+\.[0-9]+\.[0-9]+-[a-f0-9]{16})';",release_file.read_text())
assert release_match and release_match.group(1).startswith(VERSION+'-')
release=release_match.group(1)
release_root=ROOT/'assets/releases'/release
assert release_root.is_dir()
# Verify every compiled and source byte is present in the release tree.
canonical_assets=ROOT/'assets'
sources=sorted(p for p in canonical_assets.rglob('*') if p.is_file() and (canonical_assets/'releases') not in p.parents)
digest=hashlib.sha256()
for p in sources:
    relative=p.relative_to(canonical_assets)
    digest.update(relative.as_posix().encode());digest.update(b'\0')
    digest.update(hashlib.sha256(p.read_bytes()).digest())
    assert (release_root/relative).read_bytes()==p.read_bytes(), relative
assert release==VERSION+'-'+digest.hexdigest()[:16]
for folder in ("app", "docs"):
    allowed.extend(p for p in (ROOT / folder).rglob("*") if p.is_file())
allowed.extend(p for p in release_root.rglob('*') if p.is_file())
hashes=[]
for update in (False, True):
    files = allowed.copy()
    if not update:
        files += [ROOT / ".htaccess", ROOT / "storage/.htaccess", ROOT / "storage/index.php"]
    path = OUT / f"NIKCMS-v{VERSION}-{'UPDATE' if update else 'cPanel'}.zip"
    with ZipFile(path, "w", ZIP_DEFLATED, compresslevel=9) as archive:
        for f in sorted(files):
            assert not f.is_symlink()
            rel = f.relative_to(ROOT).as_posix()
            assert rel not in {"app/setup-token.php","storage/config.php","storage/setup-key.php"}
            info = ZipInfo(rel, date_time=stamp)
            info.compress_type = ZIP_DEFLATED
            info.external_attr = (0o100644 << 16)
            archive.writestr(info, f.read_bytes())
    with ZipFile(path) as a:
        assert a.testzip() is None
        assert 'app/asset-release.php' in a.namelist()
        assert 'assets/releases/'+release+'/admin.css' in a.namelist() and 'assets/releases/'+release+'/tables.js' in a.namelist()
        assert not any(n.startswith('assets/') and not n.startswith('assets/releases/'+release+'/') for n in a.namelist())
        assert ("storage/index.php" in a.namelist()) == (not update)
        assert not any(n.startswith("storage/") for n in a.namelist()) if update else True
    digest=hashlib.sha256(path.read_bytes()).hexdigest()
    hashes.append(f"{digest}  {path.name}")
    print(digest,path.name)
(OUT / "SHA256SUMS").write_text("\n".join(hashes)+"\n")
