"""Generate reproducible cPanel packages; do not include private storage or test/dev files."""
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
import hashlib, re
ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "dist"
OUT.mkdir(exist_ok=True)
VERSION = (ROOT / 'VERSION').read_text().strip()
assert re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+', VERSION)
allowed = [ROOT / "index.php", ROOT / "README.md", ROOT / "VERSION"]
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
for folder in ("app", "assets", "docs"):
    allowed.extend(p for p in (ROOT / folder).rglob("*") if p.is_file())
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
            info = ZipInfo(rel, date_time=(2020,1,1,0,0,0))
            info.compress_type = ZIP_DEFLATED
            info.external_attr = (0o100644 << 16)
            archive.writestr(info, f.read_bytes())
    with ZipFile(path) as a:
        assert a.testzip() is None
        assert ("storage/index.php" in a.namelist()) == (not update)
        assert not any(n.startswith("storage/") for n in a.namelist()) if update else True
    digest=hashlib.sha256(path.read_bytes()).hexdigest()
    hashes.append(f"{digest}  {path.name}")
    print(digest,path.name)
(OUT / "SHA256SUMS").write_text("\n".join(hashes)+"\n")
