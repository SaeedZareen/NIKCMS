from pathlib import Path
import shutil, zipfile
base=Path(__file__).resolve().parent
out=base/'out'
out.mkdir(exist_ok=True)
for version in (1,2):
    stage=out/f'stage{version}'
    if stage.exists():shutil.rmtree(stage)
    shutil.copytree(base/'public',stage)
    shutil.copytree(base/'vendor',stage/'vendor')
    shutil.copy2(base/'composer.lock',stage/'composer.lock')
    (stage/'VERSION').write_text(str(version)+'\n')
    (stage/'storage').mkdir()
    (stage/'storage'/'fixture.txt').write_text('private lab fixture\n')
    path=out/f'lab-v{version}.zip'
    with zipfile.ZipFile(path,'w',zipfile.ZIP_DEFLATED) as z:
        for f in sorted(stage.rglob('*')):
            if f.is_file():z.write(f,f.relative_to(stage))
    print(path, path.stat().st_size)
