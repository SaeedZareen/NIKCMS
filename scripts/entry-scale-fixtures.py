"""Generate synthetic Entry 2.0 fixtures for CI, never use actual product data."""
from copy import deepcopy
import json
from pathlib import Path
import sys
import uuid

ROOT = Path(__file__).resolve().parents[1]
LIMIT = 8 * 1024 * 1024
DATE = '2026-12-29T00:00:00Z'
SEED = json.loads((ROOT / 'docs/catalog-seed.json').read_text(encoding='utf-8'))
NAMESPACE = uuid.UUID('be123100-1302-4000-8000-000000000000')

def encode(data):
    return json.dumps(data, ensure_ascii=False, separators=(',', ':')).encode('utf-8')

def fixture(count, text_length):
    data = deepcopy(SEED)
    data['revision'] = 1
    data['products'] = []
    for idx in range(count):
        packing = []
        for j, (container, quantity, unit) in enumerate((('container_can',1,'l'),('container_can',4,'l'),('container_bucket',10,'kg'),('container_gallon',20,'l'))):
            packing.append({'id': str(uuid.uuid5(NAMESPACE, f'pack-{idx}-{j}')), 'container_id': container, 'quantity': quantity, 'unit': unit})
        data['products'].append({'id': str(uuid.uuid5(NAMESPACE,f'product-{idx}')), 'status':'approved', 'version':1, 'created_at':DATE, 'updated_at':DATE,
          'values':{'name_fa':f'محصول آزمایشی مقیاس {idx:04d}', 'code':f'SCALE-{idx:04d}', 'slug':f'scale-fixture-{idx:04d}', 'category':'category_2', 'short_description':'x' * text_length, 'packaging':packing}})
    return data

def main():
    dst = Path(sys.argv[1]); dst.mkdir(parents=True, exist_ok=True)
    small = encode(fixture(10,120))
    count_limit = encode(fixture(1000,120))
    boundary = fixture(1000,6500)
    # Choose a near-uniform payload size, then distribute the remaining bytes across the records.
    slack = LIMIT - len(encode(boundary))
    assert slack >= 0
    q, extra = divmod(slack, len(boundary['products']))
    for idx,p in enumerate(boundary['products']):
        p['values']['short_description'] += 'x' * (q + (idx < extra))
    max_file = encode(boundary)
    assert len(max_file) == LIMIT
    late_invalid = fixture(1000,120); late_invalid['products'][-1]['values']['packaging'][-1]['quantity']=0
    duplicate = fixture(1000,120); duplicate['products'][-1]['id']=duplicate['products'][0]['id']
    scenarios = {
        'small':small, 'count-limit':count_limit, 'byte-limit':max_file,
        'over-count':encode(fixture(1001,120)), 'over-bytes':max_file+b' ',
        'late-invalid':encode(late_invalid), 'duplicate-id':encode(duplicate), 'malformed':b'{not json',
    }
    for name, blob in scenarios.items():
        (dst / (name+'.json')).write_bytes(blob)
    assert len(scenarios['over-bytes']) == LIMIT+1
    assert len(scenarios['over-count']) < LIMIT
    print('Synthetic fixture bytes: ' + json.dumps({k:len(v) for k,v in scenarios.items()},sort_keys=True))

if __name__ == '__main__':
    main()
