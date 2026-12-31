"""Synthetic 53 MiB Entry artifact, 1000 records; not a real media fixture."""
from pathlib import Path
from runpy import run_path
import sys
p=run_path(str(Path(__file__).with_name('entry-scale-fixtures.py')))
data=p['fixture'](1000,54000)
encode=p['encode']
size=53*1024*1024
slack=size-len(encode(data))
assert slack>=0
q,r=divmod(slack,len(data['products']))
for i,row in enumerate(data['products']):
    row['values']['short_description']+='x'*(q+(i<r))
blob=encode(data)
assert len(blob)==size
Path(sys.argv[1]).write_bytes(blob)
print('Synthetic stream bytes:',len(blob))
